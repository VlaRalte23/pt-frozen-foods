@extends('layouts.app')

@section('title', 'Customers & Debts')

@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">CUSTOMER ACCOUNTS</p>
        <h1>Customers &amp; Debts</h1>
        <p class="subheading">Review regular customer sales and outstanding credit balances.</p>
    </div>
    <a class="button button-primary sales-new-button" href="{{ route('pos.index') }}">New sale</a>
</section>

<section class="panel customers-list-panel">
    <div class="inventory-heading">
        <div>
            <h2>Regular customers</h2>
            <p>{{ $customers->total() }} {{ \Illuminate\Support\Str::plural('customer', $customers->total()) }}</p>
        </div>
    </div>
    @if ($customers->isEmpty())
        <div class="empty-inventory">
            <strong>No regular customers yet</strong>
            <span>Add a customer during checkout to keep sales history and manage debts.</span>
        </div>
    @else
        <div class="table-wrap">
            <table class="inventory-table customers-table">
                <thead>
                    <tr>
                        <th>CUSTOMER</th>
                        <th>PHONE</th>
                        <th>SALES</th>
                        <th>RECENT PURCHASES</th>
                        <th>TOTAL CREDIT</th>
                        <th>PAID</th>
                        <th>BALANCE DUE</th>
                        <th>STORE CREDIT</th>
                        @if ($canManageCustomers)
                            <th>ACTIONS</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($customers as $customer)
                        @php
                            $creditTotal = (int) $customer->credit_sales_total;
                            $paidTotal = (int) $customer->credit_sales_cash_received
                                + (int) $customer->credit_sales_credit_applied
                                + (int) $customer->payments_total;
                            $balanceDue = max(0, $creditTotal - $paidTotal);
                        @endphp
                        <tr>
                            <td data-label="Customer">
                                <a class="customer-history-link" href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                                @if ($customer->address)
                                    <span class="sales-secondary">{{ $customer->address }}</span>
                                @endif
                            </td>
                            <td data-label="Phone">{{ $customer->phone ?? '—' }}</td>
                            <td data-label="Sales">{{ $customer->sales_count }}</td>
                            <td class="sales-products-cell" data-label="Recent purchases">
                                @forelse ($customer->sales as $sale)
                                    <span class="sales-secondary">
                                        <strong>{{ $loop->iteration }}.</strong> {{ $sale->created_at->timezone(config('app.timezone'))->format('d M Y, h:i a') }}
                                    </span>
                                    @foreach ($sale->items as $item)
                                        <span>{{ $item->product_name }} × {{ $item->quantity }}</span>
                                    @endforeach
                                @empty
                                    —
                                @endforelse
                                @if ($customer->sales_count > 4)
                                    <a class="button button-secondary customers-show-more"
                                        href="{{ route('customers.show', $customer) }}#customer-sales-history"
                                        aria-label="Show more purchases for {{ $customer->name }}">Show more</a>
                                @endif
                            </td>
                            <td data-label="Total credit">₹{{ number_format($creditTotal, 0, '.', ',') }}</td>
                            <td data-label="Paid">₹{{ number_format($paidTotal, 0, '.', ',') }}</td>
                            <td data-label="Balance due"><strong class="{{ $balanceDue > 0 ? 'customer-balance-due' : '' }}">₹{{ number_format($balanceDue, 0, '.', ',') }}</strong></td>
                            <td data-label="Store credit"><strong>₹{{ number_format($customer->credit_balance, 0, '.', ',') }}</strong></td>
                            @if ($canManageCustomers)
                                <td data-label="Actions">
                                    <a class="button button-secondary" href="{{ route('customers.edit', $customer) }}">Edit</a>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination-wrap">{{ $customers->links() }}</div>
    @endif
</section>
@endsection
