@extends('layouts.app')

@section('title', 'Sales List')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">TRANSACTION HISTORY</p>
            <h1>Sales List</h1>
            <p class="subheading">Review customer sales, outstanding balances, and the sales manager selected for each sale.</p>
        </div>
        <a class="button button-primary sales-new-button" href="{{ route('pos.index') }}">New sale</a>
    </section>

    @if (session('success'))
        <div class="notice notice-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="panel sales-list-panel">
        <div class="inventory-heading">
            <div>
                <h2>Completed sales</h2>
                <p>{{ $sales->total() }} {{ \Illuminate\Support\Str::plural('sale', $sales->total()) }}</p>
            </div>
        </div>

        @if ($sales->isEmpty())
            <div class="empty-inventory">
                <strong>No sales yet</strong>
                <span>Completed sales will appear here.</span>
            </div>
        @else
            <div class="table-wrap">
                <table class="inventory-table sales-table">
                    <thead>
                        <tr>
                            <th>DATE / RECEIPT</th>
                            <th>CUSTOMER / DEBT</th>
                            <th>PRODUCTS SOLD</th>
                            <th>SALES MANAGER</th>
                            <th>PAYMENT</th>
                            <th>SALE TOTAL</th>
                            <th>INVOICE</th>
                            @if ($canEditSales)
                                <th>ACTIONS</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sales as $sale)
                            <tr>
                                <td data-label="Date / receipt">
                                    <strong>{{ $sale->created_at->format('d M Y, h:i A') }}</strong>
                                    <span class="sales-secondary">{{ $sale->receipt_number ?? 'No receipt number' }}</span>
                                </td>
                                <td data-label="Customer / debt">
                                    @if ($sale->customer && $canViewCustomers)
                                        <a class="customer-history-link" href="{{ route('customers.show', $sale->customer) }}">{{ $sale->customer_name }}</a>
                                    @else
                                        <strong>{{ $sale->customer_name ?? 'Walk-in' }}</strong>
                                    @endif
                                    @if ($sale->customer_phone)
                                        <span class="sales-secondary">{{ $sale->customer_phone }}</span>
                                    @endif
                                    <span class="sales-secondary">{{ $sale->fulfillment_type === 'delivery' ? 'Delivery' : 'Walk-in' }}</span>
                                </td>
                                <td class="sales-products-cell" data-label="Products sold">
                                    @foreach ($sale->items as $item)
                                        <span>
                                            <strong>{{ $item->product_name }}</strong> × {{ $item->quantity }}
                                            <span class="sales-secondary">
                                                MRP ₹{{ number_format($item->product->mrp, 0, '.', ',') }} ·
                                                New price ₹{{ number_format($item->unit_price, 0, '.', ',') }} each
                                            </span>
                                            <span class="sales-line-total">Total ₹{{ number_format($item->line_total, 0, '.', ',') }}</span>
                                        </span>
                                    @endforeach
                                </td>
                                <td data-label="Sales manager">
                                    <strong>{{ $sale->sales_manager_name ?? $sale->sold_by_name ?? 'Not recorded' }}</strong>
                                    <span class="sales-secondary">Recorded by {{ $sale->sold_by_name ?? $sale->seller?->name ?? 'Not recorded' }}</span>
                                </td>
                                <td data-label="Payment">
                                    {{ $sale->payment_method === 'credit' ? 'Credit' : ucfirst(str_replace('_', ' ', $sale->payment_method)) }}
                                    @if ($sale->payment_method === 'credit')
                                        <span class="sales-secondary">Due ₹{{ number_format(max(0, $sale->total - $sale->cash_received - $sale->customer_credit_applied - (int) $sale->payments_total), 0, '.', ',') }}</span>
                                    @endif
                                    @if ($sale->customer_credit_applied > 0)
                                        <span class="sales-secondary">Credit used ₹{{ number_format($sale->customer_credit_applied, 0, '.', ',') }}</span>
                                    @endif
                                    @if ($sale->customer_debt_paid > 0)
                                        <span class="sales-secondary">Previous debt paid ₹{{ number_format($sale->customer_debt_paid, 0, '.', ',') }}</span>
                                    @endif
                                    @if ($sale->customer_credit_added > 0)
                                        <span class="sales-secondary">Credit added ₹{{ number_format($sale->customer_credit_added, 0, '.', ',') }}</span>
                                    @endif
                                </td>
                                <td class="sales-total-cell" data-label="Sale total"><strong>₹{{ number_format($sale->total, 0, '.', ',') }}</strong></td>
                                <td data-label="Invoice">
                                    <a class="button button-secondary sales-invoice-button"
                                        href="{{ route('sales.invoice', ['sale' => $sale, 'print' => 1]) }}"
                                        target="_blank" rel="noopener">Print invoice</a>
                                </td>
                                @if ($canEditSales)
                                    <td data-label="Actions">
                                        <div class="customer-actions">
                                            <a class="button button-secondary" href="{{ route('sales.edit', $sale) }}">Edit</a>
                                            @if ($isOwner)
                                                <form action="{{ route('sales.destroy', $sale) }}" method="POST"
                                                    onsubmit="return confirm('Permanently delete this sale? Sold stock will be returned to inventory. This cannot be undone.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="button button-danger" type="submit">Delete invoice</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $sales->links() }}</div>
        @endif
    </section>
@endsection
