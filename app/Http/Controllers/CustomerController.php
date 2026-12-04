<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Services\WhatsAppReminderSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function sendReminder(Customer $customer, WhatsAppReminderSender $sender): RedirectResponse
    {
        $balance = $this->outstandingBalance($customer);
        $result = $sender->send($customer, $balance);

        return redirect()->route('customers.show', $customer)
            ->with($result['status'] === 'sent' ? 'success' : 'reminder_error', $result['message']);
    }

    public function index(): View
    {
        $customers = Customer::query()
            ->with(['sales' => function (HasMany $query): void {
                $query->with('items:id,sale_id,product_name,quantity')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(4);
            }])
            ->withMax('sales as last_sale_at', 'created_at')
            ->withCount('sales')
            ->withSum(['sales as credit_sales_total' => function (Builder $query): void {
                $query->where('payment_method', 'credit');
            }], 'total')
            ->withSum(['sales as credit_sales_cash_received' => function (Builder $query): void {
                $query->where('payment_method', 'credit');
            }], 'cash_received')
            ->withSum(['sales as credit_sales_credit_applied' => function (Builder $query): void {
                $query->where('payment_method', 'credit');
            }], 'customer_credit_applied')
            ->withSum('payments as payments_total', 'amount')
            ->orderByDesc('last_sale_at')
            ->orderBy('name')
            ->paginate(25);

        return view('customers.index', [
            'customers' => $customers,
            'canManageCustomers' => in_array(request()->user()->role, ['owner', 'manager', 'sales_manager'], true),
        ]);
    }

    public function show(Customer $customer): View
    {
        $creditSales = $customer->sales()->where('payment_method', 'credit');
        $sales = $customer->sales()
            ->with('items')
            ->withSum('customerPayments as payments_total', 'amount')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'sales_page');

        return view('customers.show', [
            'customer' => $customer,
            'sales' => $sales,
            'payments' => $customer->payments()->with(['sale', 'recorder'])->latest()->paginate(20, ['*'], 'payments_page'),
            'creditTotal' => (int) (clone $creditSales)->sum('total'),
            'paidTotal' => (int) (clone $creditSales)->sum('cash_received')
                + (int) (clone $creditSales)->sum('customer_credit_applied')
                + (int) $customer->payments()->sum('amount'),
            'canManageCustomers' => in_array(request()->user()->role, ['owner', 'manager', 'sales_manager'], true),
        ]);
    }

    public function edit(Customer $customer): View
    {
        return view('customers.edit', [
            'customer' => $customer,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:64'],
        ]);
        $query = trim($validated['q']);

        $customers = Customer::query()
            ->where(function (Builder $builder) use ($query): void {
                $builder->where('name', 'like', '%'.$query.'%')
                    ->orWhere('phone', 'like', '%'.$query.'%');
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'phone', 'address', 'credit_balance', 'whatsapp_opt_in']);

        return response()->json([
            'customers' => $customers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'whatsapp_reminder_opt_in' => ['sometimes', 'boolean'],
        ]);

        $customer = Customer::query()->create([
            'name' => trim($validated['name']),
            'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
            'address' => isset($validated['address']) ? trim($validated['address']) : null,
            'credit_balance' => 0,
            'whatsapp_opt_in' => (bool) ($validated['whatsapp_opt_in'] ?? false),
            'whatsapp_reminder_opt_in' => (bool) ($validated['whatsapp_reminder_opt_in'] ?? false),
        ]);

        return response()->json([
            'customer' => $customer->only(['id', 'name', 'phone', 'address', 'credit_balance', 'whatsapp_opt_in']),
        ], 201);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'whatsapp_reminder_opt_in' => ['sometimes', 'boolean'],
        ]);

        $phone = isset($validated['phone']) && trim($validated['phone']) !== '' ? trim($validated['phone']) : null;
        $phoneChanged = $phone !== $customer->phone;

        $customer->update([
            'name' => trim($validated['name']),
            'phone' => $phone,
            'address' => isset($validated['address']) && trim($validated['address']) !== '' ? trim($validated['address']) : null,
            'whatsapp_opt_in' => $phoneChanged ? false : (bool) ($validated['whatsapp_opt_in'] ?? false),
            'whatsapp_reminder_opt_in' => $phoneChanged ? false : (bool) ($validated['whatsapp_reminder_opt_in'] ?? false),
        ]);

        $message = $phoneChanged
            ? 'Customer details updated. Confirm WhatsApp consent again for the new number before sending receipts.'
            : 'Customer details updated.';

        return redirect()->route('customers.show', $customer)->with('success', $message);
    }

    public function recordPayment(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validate([
            'sale_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payment_method' => ['required', 'string', 'in:cash,gpay,bank_transfer'],
        ]);

        DB::transaction(function () use ($validated, $customer, $request): void {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $sale = Sale::query()
                ->whereKey($validated['sale_id'])
                ->where('customer_id', $customer->id)
                ->where('payment_method', 'credit')
                ->lockForUpdate()
                ->first();

            if (! $sale) {
                throw ValidationException::withMessages([
                    'sale_id' => 'Select an outstanding credit sale for this customer.',
                ]);
            }

            $paidAmount = (int) $sale->customerPayments()->sum('amount');
            $balanceDue = max(
                0,
                $sale->total - $sale->cash_received - $sale->customer_credit_applied - $paidAmount,
            );

            if ($validated['amount'] > $balanceDue) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot be more than the remaining balance of ₹'.number_format($balanceDue, 0, '.', ',').'.',
                ]);
            }

            CustomerPayment::query()->create([
                'customer_id' => $customer->id,
                'sale_id' => $sale->id,
                'user_id' => $request->user()->id,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
            ]);
        });

        return redirect()->route('customers.show', $customer)->with('success', 'Customer payment recorded.');
    }

    public function updatePayment(Request $request, Customer $customer, CustomerPayment $payment): RedirectResponse
    {
        if ((int) $payment->customer_id !== (int) $customer->id) {
            abort(404);
        }

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payment_method' => ['required', 'string', 'in:cash,gpay,bank_transfer'],
        ]);

        DB::transaction(function () use ($validated, $customer, $payment): void {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $sale = Sale::query()
                ->whereKey($payment->sale_id)
                ->where('customer_id', $customer->id)
                ->where('payment_method', 'credit')
                ->lockForUpdate()
                ->first();

            if (! $sale) {
                abort(404);
            }

            $lockedPayment = CustomerPayment::query()
                ->whereKey($payment->id)
                ->where('customer_id', $customer->id)
                ->where('sale_id', $sale->id)
                ->lockForUpdate()
                ->firstOrFail();
            $otherPaymentsTotal = (int) $sale->customerPayments()
                ->where('id', '!=', $lockedPayment->id)
                ->sum('amount');
            $maximumPayment = max(
                0,
                $sale->total - $sale->cash_received - $sale->customer_credit_applied - $otherPaymentsTotal,
            );

            if ($validated['amount'] > $maximumPayment) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot be more than the remaining balance of ₹'.number_format($maximumPayment, 0, '.', ',').'.',
                ]);
            }

            $lockedPayment->update([
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
            ]);
        });

        return redirect()->route('customers.show', $customer)->with('success', 'Debt repayment updated.');
    }

    private function outstandingBalance(Customer $customer): int
    {
        $creditSales = $customer->sales()->where('payment_method', 'credit');

        return max(
            0,
            (int) (clone $creditSales)->sum('total')
                - (int) (clone $creditSales)->sum('cash_received')
                - (int) (clone $creditSales)->sum('customer_credit_applied')
                - (int) $customer->payments()->sum('amount'),
        );
    }
}
