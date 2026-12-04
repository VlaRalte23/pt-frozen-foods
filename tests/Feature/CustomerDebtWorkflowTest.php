<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerDebtWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_send_current_balance_reminder(): void
    {
        config(['services.whatsapp.token' => 'test-token', 'services.whatsapp.phone_number_id' => '123', 'services.whatsapp.reminder_template' => 'balance_reminder']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'message-id']]], 200)]);
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market', 'phone' => '9876543210', 'whatsapp_reminder_opt_in' => true]);
        $sale = $this->createCreditSale($customer, $manager);
        CustomerPayment::query()->create(['customer_id' => $customer->id, 'sale_id' => $sale->id, 'user_id' => $manager->id, 'amount' => 250, 'payment_method' => 'cash']);

        $this->actingAs($manager)->post(route('customers.whatsapp-reminder', $customer))
            ->assertRedirect(route('customers.show', $customer))->assertSessionHas('success');

        Http::assertSent(fn ($request) => $request['to'] === '919876543210'
            && $request['template']['name'] === 'balance_reminder'
            && $request['template']['components'][0]['parameters'][1]['text'] === '₹750');
    }

    public function test_reminder_requires_consent_and_an_outstanding_balance(): void
    {
        Http::fake();
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market', 'phone' => '9876543210']);
        $sale = $this->createCreditSale($customer, $manager);
        $this->actingAs($manager)->post(route('customers.whatsapp-reminder', $customer))->assertSessionHas('reminder_error');
        $customer->update(['whatsapp_reminder_opt_in' => true]);
        CustomerPayment::query()->create(['customer_id' => $customer->id, 'sale_id' => $sale->id, 'user_id' => $manager->id, 'amount' => 1000, 'payment_method' => 'cash']);
        $this->post(route('customers.whatsapp-reminder', $customer))->assertSessionHas('reminder_error');
        Http::assertNothingSent();
    }

    public function test_manager_can_add_and_search_regular_customers(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));

        $this->postJson(route('customers.store'), [
            'name' => '  North Market  ',
            'phone' => '08123456789',
            'address' => 'Jakarta',
        ])
            ->assertCreated()
            ->assertJsonPath('customer.name', 'North Market')
            ->assertJsonPath('customer.phone', '08123456789')
            ->assertJsonPath('customer.credit_balance', 0);

        $this->getJson(route('customers.search', ['q' => 'North']))
            ->assertOk()
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'North Market')
            ->assertJsonPath('customers.0.credit_balance', 0);

        $this->assertDatabaseHas('customers', [
            'name' => 'North Market',
            'phone' => '08123456789',
        ]);
    }

    public function test_credit_checkout_requires_a_regular_customer(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $salesManager = SalesManager::query()->create(['name' => 'Checkout Manager']);
        $product = Product::query()->create([
            'barcode' => '899100000090',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 1,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'sales_manager_id' => $salesManager->id,
            'payment_method' => 'credit',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_id');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_credit_checkout_records_the_full_customer_balance(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $salesManager = SalesManager::query()->create(['name' => 'Checkout Manager']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'phone' => '08123456789',
        ]);
        $product = Product::query()->create([
            'barcode' => '899100000091',
            'name' => 'Frozen Dumplings',
            'price' => 18000,
            'unit_cost' => 12000,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'sales_manager_id' => $salesManager->id,
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
        ])
            ->assertOk()
            ->assertJsonPath('payment_method', 'credit')
            ->assertJsonPath('customer_name', 'North Market')
            ->assertJsonPath('balance_due', 18000)
            ->assertJsonPath('cash_received', 0)
            ->assertJsonPath('change_due', 0);

        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
            'total' => 18000,
            'cash_received' => 0,
            'change_due' => 0,
        ]);
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_regular_customer_can_leave_cash_received_blank_and_owes_the_sale_total(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $product = Product::query()->create([
            'barcode' => '899100000401',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), ['customer_id' => $customer->id])
            ->assertOk()
            ->assertJsonPath('payment_method', 'credit')
            ->assertJsonPath('cash_received', 0)
            ->assertJsonPath('balance_due', 1000);

        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
            'total' => 1000,
            'cash_received' => 0,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('₹1,000');
    }

    public function test_partial_cash_checkout_leaves_the_remainder_as_customer_debt(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $product = Product::query()->create([
            'barcode' => '899100000402',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'customer_id' => $customer->id,
            'cash_received' => 400,
        ])
            ->assertOk()
            ->assertJsonPath('payment_method', 'credit')
            ->assertJsonPath('cash_received', 400)
            ->assertJsonPath('balance_due', 600);

        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
            'total' => 1000,
            'cash_received' => 400,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('₹600');

        $this->post(route('customers.payments.store', $customer), [
            'sale_id' => Sale::query()->where('customer_id', $customer->id)->firstOrFail()->id,
            'amount' => 600,
            'payment_method' => 'cash',
        ])->assertRedirect(route('customers.show', $customer));

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('BALANCE DUE')
            ->assertSee('₹0');
    }

    public function test_customer_overpayment_is_added_to_their_credit_balance_instead_of_change(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $product = Product::query()->create([
            'barcode' => '899100000403',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'customer_id' => $customer->id,
            'cash_received' => 1400,
        ])
            ->assertOk()
            ->assertJsonPath('payment_method', 'cash')
            ->assertJsonPath('change_due', 0)
            ->assertJsonPath('customer_credit_added', 400)
            ->assertJsonPath('customer_credit_balance', 400);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'credit_balance' => 400,
        ]);
        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'customer_credit_added' => 400,
            'change_due' => 0,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('CUSTOMER CREDIT')
            ->assertSee('₹400');
        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('STORE CREDIT')
            ->assertSee('₹400');
    }

    public function test_customer_overpayment_pays_existing_debt_before_becoming_store_credit(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $debtSale = $this->createCreditSale($customer, $seller);
        $debtSale->update(['total' => 200]);
        $product = Product::query()->create([
            'barcode' => '899100000406',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'customer_id' => $customer->id,
            'cash_received' => 1400,
        ])
            ->assertOk()
            ->assertJsonPath('customer_debt_paid', 200)
            ->assertJsonPath('customer_credit_added', 200)
            ->assertJsonPath('customer_credit_balance', 200);

        $this->assertDatabaseHas('customer_payments', [
            'customer_id' => $customer->id,
            'sale_id' => $debtSale->id,
            'user_id' => $seller->id,
            'amount' => 200,
            'payment_method' => 'cash',
        ]);
        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'customer_debt_paid' => 200,
            'customer_credit_added' => 200,
        ]);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'credit_balance' => 200,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('BALANCE DUE')
            ->assertSee('₹0')
            ->assertSee('CUSTOMER CREDIT')
            ->assertSee('₹200');

        $newSale = Sale::query()
            ->where('customer_id', $customer->id)
            ->where('customer_debt_paid', 200)
            ->firstOrFail();
        $this->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Previous debt paid ₹200');
        $this->get(route('sales.invoice', $newSale))
            ->assertOk()
            ->assertSee('Previous debt paid')
            ->assertSee('₹200');
    }

    public function test_existing_customer_credit_is_applied_to_the_next_sale_before_new_debt(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'credit_balance' => 300,
        ]);
        $product = Product::query()->create([
            'barcode' => '899100000404',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), [
            'customer_id' => $customer->id,
            'cash_received' => 200,
        ])
            ->assertOk()
            ->assertJsonPath('payment_method', 'credit')
            ->assertJsonPath('customer_credit_applied', 300)
            ->assertJsonPath('customer_credit_balance', 0)
            ->assertJsonPath('balance_due', 500);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'credit_balance' => 0,
        ]);
        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'customer_credit_applied' => 300,
            'cash_received' => 200,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('₹500');
    }

    public function test_existing_customer_credit_can_cover_a_sale_without_cash_received(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'credit_balance' => 1000,
        ]);
        $product = Product::query()->create([
            'barcode' => '899100000405',
            'name' => 'Frozen Fish',
            'price' => 1000,
            'unit_cost' => 700,
            'stock' => 2,
        ]);
        $this->actingAs($seller);
        $this->postJson(route('cart.items.add'), ['barcode' => $product->barcode])->assertOk();

        $this->postJson(route('sales.store'), ['customer_id' => $customer->id])
            ->assertOk()
            ->assertJsonPath('payment_method', 'credit')
            ->assertJsonPath('customer_credit_applied', 1000)
            ->assertJsonPath('customer_credit_balance', 0)
            ->assertJsonPath('balance_due', 0);

        $this->assertDatabaseHas('sales', [
            'customer_id' => $customer->id,
            'customer_credit_applied' => 1000,
            'cash_received' => 0,
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('BALANCE DUE')
            ->assertSee('CUSTOMER CREDIT')
            ->assertSee('₹0');
    }

    public function test_manager_can_record_partial_and_full_debt_payments(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $sale = $this->createCreditSale($customer, $manager);
        $this->actingAs($manager);

        $this->post(route('customers.payments.store', $customer), [
            'sale_id' => $sale->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ])->assertRedirect(route('customers.show', $customer));

        $this->assertDatabaseHas('customer_payments', [
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $manager->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ]);

        $this->post(route('customers.payments.store', $customer), [
            'sale_id' => $sale->id,
            'amount' => 700,
            'payment_method' => 'gpay',
        ])->assertRedirect(route('customers.show', $customer));

        $this->assertDatabaseCount('customer_payments', 2);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('BALANCE DUE')
            ->assertSee('₹0')
            ->assertSee('Payment history');
    }

    public function test_customer_and_sales_lists_show_remaining_credit_balances(): void
    {
        $this->travelTo('2026-11-09 15:13:59+05:30');
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $sale = $this->createCreditSale($customer, $manager);
        SaleItem::query()->create([
            'sale_id' => $sale->id,
            'product_id' => Product::query()->create([
                'barcode' => '899100000099',
                'name' => 'Frozen Dumplings',
                'price' => 1000,
                'unit_cost' => 700,
                'stock' => 3,
            ])->id,
            'product_name' => 'Frozen Dumplings',
            'barcode' => '899100000099',
            'quantity' => 2,
            'unit_price' => 500,
            'unit_cost' => 350,
            'line_total' => 1000,
        ]);
        CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $manager->id,
            'amount' => 250,
            'payment_method' => 'cash',
        ]);
        $this->actingAs($manager);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('North Market')
            ->assertSee('RECENT PURCHASES')
            ->assertSee('09 Nov 2026, 03:13 pm')
            ->assertSee('1.</strong> 09 Nov 2026, 03:13 pm', false)
            ->assertDontSee('IST')
            ->assertSee('Frozen Dumplings × 2')
            ->assertSee('₹1,000')
            ->assertSee('₹250')
            ->assertSee('₹750');

        $this->get(route('sales.index'))
            ->assertOk()
            ->assertSee('North Market')
            ->assertSee('Credit')
            ->assertSee('Due ₹750');
    }

    public function test_customer_recent_purchases_show_four_newest_sales_and_link_to_full_history(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $salesManager = SalesManager::query()->create(['name' => 'Recent Purchases Manager']);
        $customerWithMoreSales = Customer::query()->create(['name' => 'North Market']);
        $customerWithFourSales = Customer::query()->create(['name' => 'South Market']);
        $recentSaleIds = [];
        $fourSaleIds = [];
        $createSale = function (Customer $customer) use ($manager, $salesManager): Sale {
            return Sale::query()->create([
                'user_id' => $manager->id,
                'sales_manager_id' => $salesManager->id,
                'sales_manager_name' => $salesManager->name,
                'sold_by_name' => $manager->name,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'payment_method' => 'credit',
                'total' => 1000,
                'cash_received' => 0,
                'change_due' => 0,
            ]);
        };

        foreach (range(1, 5) as $day) {
            $this->travelTo(sprintf('2026-12-%02d 09:00:00', $day));
            $recentSaleIds[] = $createSale($customerWithMoreSales)->id;
        }

        foreach (range(6, 9) as $day) {
            $this->travelTo(sprintf('2026-12-%02d 09:00:00', $day));
            $fourSaleIds[] = $createSale($customerWithFourSales)->id;
        }

        $this->travelBack();
        $this->actingAs($manager);

        $response = $this->get(route('customers.index'));

        $response->assertOk()
            ->assertViewHas('customers', function ($customers) use ($customerWithMoreSales, $customerWithFourSales, $recentSaleIds, $fourSaleIds): bool {
                $recentCustomer = $customers->getCollection()->firstWhere('id', $customerWithMoreSales->id);
                $fourSaleCustomer = $customers->getCollection()->firstWhere('id', $customerWithFourSales->id);

                return $recentCustomer?->sales->pluck('id')->all() === array_slice(array_reverse($recentSaleIds), 0, 4)
                    && $fourSaleCustomer?->sales->pluck('id')->all() === array_reverse($fourSaleIds);
            })
            ->assertSee('Show more')
            ->assertSee(route('customers.show', $customerWithMoreSales).'#customer-sales-history')
            ->assertDontSee(route('customers.show', $customerWithFourSales).'#customer-sales-history');
    }

    public function test_customer_and_sales_lists_are_sorted_by_most_recent_sale_datetime(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $salesManager = SalesManager::query()->create(['name' => 'Sort Manager']);
        $olderCustomer = Customer::query()->create(['name' => 'Older Market']);
        $recentCustomer = Customer::query()->create(['name' => 'Recent Market']);
        $customerWithoutSales = Customer::query()->create(['name' => 'No Sales Market']);

        $this->travelTo('2026-12-01 09:00:00');
        $olderSale = Sale::query()->create([
            'user_id' => $manager->id,
            'sales_manager_id' => $salesManager->id,
            'sales_manager_name' => $salesManager->name,
            'customer_id' => $olderCustomer->id,
            'payment_method' => 'credit',
            'total' => 1000,
            'cash_received' => 0,
            'change_due' => 0,
        ]);
        $this->travelTo('2026-12-02 15:30:00');
        $recentSale = Sale::query()->create([
            'user_id' => $manager->id,
            'sales_manager_id' => $salesManager->id,
            'sales_manager_name' => $salesManager->name,
            'customer_id' => $recentCustomer->id,
            'payment_method' => 'credit',
            'total' => 1200,
            'cash_received' => 0,
            'change_due' => 0,
        ]);
        $this->travelBack();
        $this->actingAs($manager);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertViewHas('customers', fn ($customers): bool => $customers->getCollection()->pluck('id')->all() === [
                $recentCustomer->id,
                $olderCustomer->id,
                $customerWithoutSales->id,
            ]);

        $this->get(route('sales.index'))
            ->assertOk()
            ->assertViewHas('sales', fn ($sales): bool => $sales->getCollection()->pluck('id')->all() === [
                $recentSale->id,
                $olderSale->id,
            ]);
    }

    public function test_owner_can_edit_customer_details_without_changing_historical_sale_snapshots(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'phone' => '08111111111',
            'address' => 'Old address',
        ]);
        $sale = $this->createCreditSale($customer, User::factory()->create(['role' => 'manager']));
        $this->actingAs($owner);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee(route('customers.edit', $customer));

        $this->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Edit customer')
            ->assertSee('North Market');

        $this->put(route('customers.update', $customer), [
            'name' => '  North Market Store ',
            'phone' => ' 08122222222 ',
            'address' => ' New address ',
        ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('success', 'Customer details updated. Confirm WhatsApp consent again for the new number before sending receipts.');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'North Market Store',
            'phone' => '08122222222',
            'address' => 'New address',
        ]);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_name' => 'North Market',
            'customer_phone' => '08111111111',
            'customer_address' => 'Old address',
        ]);
    }

    public function test_owner_can_edit_a_repayment_and_customer_balance_updates(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $sale = $this->createCreditSale($customer, User::factory()->create(['role' => 'manager']));
        $payment = CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ]);
        CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 200,
            'payment_method' => 'gpay',
        ]);
        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee(route('customers.payments.update', [$customer, $payment]))
            ->assertSee('Edit customer');

        $this->put(route('customers.payments.update', [$customer, $payment]), [
            'amount' => 400,
            'payment_method' => 'bank_transfer',
        ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('success', 'Debt repayment updated.');

        $this->assertDatabaseHas('customer_payments', [
            'id' => $payment->id,
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 400,
            'payment_method' => 'bank_transfer',
        ]);
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('BALANCE DUE')
            ->assertSee('₹400');
    }

    public function test_repayment_edit_cannot_exceed_the_remaining_sale_balance(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $sale = $this->createCreditSale($customer, User::factory()->create(['role' => 'manager']));
        $payment = CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 400,
            'payment_method' => 'cash',
        ]);
        CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 300,
            'payment_method' => 'gpay',
        ]);
        $this->actingAs($owner);

        $this->from(route('customers.show', $customer))
            ->put(route('customers.payments.update', [$customer, $payment]), [
                'amount' => 701,
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHasErrors([
                'amount' => 'Payment cannot be more than the remaining balance of ₹700.',
            ]);

        $this->assertDatabaseHas('customer_payments', [
            'id' => $payment->id,
            'amount' => 400,
            'payment_method' => 'cash',
        ]);
    }

    public function test_repayment_cannot_be_edited_through_another_customer_account(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $otherCustomer = Customer::query()->create(['name' => 'South Market']);
        $sale = $this->createCreditSale($customer, User::factory()->create(['role' => 'manager']));
        $payment = CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $owner->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ]);
        $this->actingAs($owner);

        $this->put(route('customers.payments.update', [$otherCustomer, $payment]), [
            'amount' => 500,
            'payment_method' => 'gpay',
        ])->assertNotFound();

        $this->assertDatabaseHas('customer_payments', [
            'id' => $payment->id,
            'customer_id' => $customer->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ]);
    }

    public function test_customer_update_rejects_an_empty_name_without_changing_details(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'phone' => '08111111111',
        ]);

        $this->actingAs($owner)
            ->from(route('customers.edit', $customer))
            ->put(route('customers.update', $customer), [
                'name' => '',
                'phone' => '08122222222',
            ])
            ->assertRedirect(route('customers.edit', $customer))
            ->assertSessionHasErrors([
                'name' => 'The name field is required.',
            ]);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'North Market',
            'phone' => '08111111111',
        ]);
    }

    public function test_sales_managers_can_edit_customer_details_and_debt_repayments(): void
    {
        $manager = User::factory()->create(['role' => 'sales_manager']);
        $customer = Customer::query()->create([
            'name' => 'North Market',
            'phone' => '08111111111',
        ]);
        $sale = $this->createCreditSale($customer, $manager);
        $payment = CustomerPayment::query()->create([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'user_id' => $manager->id,
            'amount' => 300,
            'payment_method' => 'cash',
        ]);
        $this->actingAs($manager);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee(route('customers.edit', $customer));
        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee(route('customers.edit', $customer))
            ->assertSee(route('customers.payments.update', [$customer, $payment]));
        $this->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Edit customer');
        $this->put(route('customers.update', $customer), [
            'name' => 'North Market Store',
            'phone' => '08111111111',
        ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('success', 'Customer details updated.');
        $this->put(route('customers.payments.update', [$customer, $payment]), [
            'amount' => 500,
            'payment_method' => 'gpay',
        ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('success', 'Debt repayment updated.');

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'North Market Store']);
        $this->assertDatabaseHas('customer_payments', [
            'id' => $payment->id,
            'amount' => 500,
            'payment_method' => 'gpay',
        ]);
    }

    public function test_debt_payment_rejects_amounts_above_the_remaining_balance(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $sale = $this->createCreditSale($customer, $manager);
        $this->actingAs($manager);

        $this->from(route('customers.show', $customer))
            ->post(route('customers.payments.store', $customer), [
                'sale_id' => $sale->id,
                'amount' => 1001,
                'payment_method' => 'cash',
            ])
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('customer_payments', 0);
    }

    public function test_debt_payment_cannot_be_applied_to_another_customers_sale(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = Customer::query()->create(['name' => 'North Market']);
        $otherCustomer = Customer::query()->create(['name' => 'South Market']);
        $sale = $this->createCreditSale($customer, $manager);
        $this->actingAs($manager);

        $this->from(route('customers.show', $otherCustomer))
            ->post(route('customers.payments.store', $otherCustomer), [
                'sale_id' => $sale->id,
                'amount' => 100,
                'payment_method' => 'cash',
            ])
            ->assertRedirect(route('customers.show', $otherCustomer))
            ->assertSessionHasErrors('sale_id');

        $this->assertDatabaseCount('customer_payments', 0);
    }

    public function test_customer_records_redirect_unauthenticated_users_to_login(): void
    {
        $customer = Customer::query()->create(['name' => 'North Market']);

        $this->get(route('customers.index'))->assertRedirect(route('login'));
        $this->get(route('customers.show', $customer))->assertRedirect(route('login'));
        $this->getJson(route('customers.search', ['q' => 'North']))->assertUnauthorized();
        $this->postJson(route('customers.store'), ['name' => 'New customer'])->assertUnauthorized();
    }

    public function test_existing_named_sales_are_backfilled_to_regular_customers(): void
    {
        $seller = User::factory()->create(['role' => 'manager']);
        $salesManager = SalesManager::query()->create(['name' => 'Checkout Manager']);
        $sale = Sale::query()->create([
            'user_id' => $seller->id,
            'sales_manager_id' => $salesManager->id,
            'sales_manager_name' => $salesManager->name,
            'sold_by_name' => $seller->name,
            'customer_name' => 'Legacy Shop',
            'customer_phone' => '08123456789',
            'customer_address' => 'Jakarta',
            'payment_method' => 'cash',
            'total' => 1000,
            'cash_received' => 1000,
            'change_due' => 0,
        ]);
        $migration = require database_path('migrations/2026_11_09_090325_create_customers_and_customer_payments_tables.php');
        $migration->down();

        $migration->up();

        $customer = Customer::query()->where('name', 'Legacy Shop')->firstOrFail();
        $this->assertSame($customer->id, $sale->fresh()->customer_id);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'phone' => '08123456789',
            'address' => 'Jakarta',
        ]);
    }

    private function createCreditSale(Customer $customer, User $seller): Sale
    {
        $salesManager = SalesManager::query()->create(['name' => 'Checkout Manager']);

        return Sale::query()->create([
            'user_id' => $seller->id,
            'sales_manager_id' => $salesManager->id,
            'sales_manager_name' => $salesManager->name,
            'sold_by_name' => $seller->name,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_address' => $customer->address,
            'payment_method' => 'credit',
            'total' => 1000,
            'cash_received' => 0,
            'change_due' => 0,
        ]);
    }
}
