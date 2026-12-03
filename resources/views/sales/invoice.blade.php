@extends('layouts.app')

@section('title', 'Sales Invoice')

@section('content')
    <div class="invoice-toolbar">
        <a class="button button-secondary" href="{{ route('sales.index') }}">Back to sales</a>
    </div>

    <article id="print-invoice-content" class="invoice-document">
        <header class="invoice-heading">
            <div>
                <p class="eyebrow">PT FROZEN FOODS</p>
                <h1>Sales invoice</h1>
            </div>
            <div class="invoice-number">
                <span>Invoice number</span>
                <strong>{{ $sale->receipt_number ?? 'SALE-'.$sale->id }}</strong>
            </div>
        </header>

        <section class="invoice-meta" aria-label="Invoice details">
            <div><span>Date</span><strong>{{ $sale->created_at->format('d M Y, h:i A') }}</strong></div>
            <div>
                <span>Payment</span>
                <strong>{{ [
                    'cash' => 'Cash',
                    'gpay' => 'GPay',
                    'bank_transfer' => 'Bank transfer',
                    'credit' => 'Credit / pay later',
                ][$sale->payment_method] ?? ucfirst(str_replace('_', ' ', $sale->payment_method)) }}</strong>
            </div>
            <div><span>Order type</span><strong>{{ $sale->fulfillment_type === 'delivery' ? 'Delivery' : 'Walk-in' }}</strong></div>
            <div><span>Sales manager</span><strong>{{ $sale->sales_manager_name ?? 'Not recorded' }}</strong></div>
            <div><span>Recorded by</span><strong>{{ $sale->sold_by_name ?? $sale->seller?->name ?? 'Not recorded' }}</strong></div>
        </section>

        <section class="invoice-customer" aria-label="Customer details">
            <h2>Bill to</h2>
            <strong>{{ $sale->customer_name ?? 'Walk-in customer' }}</strong>
            @if ($sale->customer_phone)
                <span>{{ $sale->customer_phone }}</span>
            @endif
            @if ($sale->customer_address)
                <span>{{ $sale->customer_address }}</span>
            @endif
        </section>

        <table class="invoice-items">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Quantity</th>
                    <th>Unit price</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->product_name }}</strong>
                            <small>{{ $item->barcode }}</small>
                        </td>
                        <td>{{ $item->quantity }}</td>
                        <td>₹{{ number_format($item->unit_price, 0, '.', ',') }}</td>
                        <td>₹{{ number_format($item->line_total, 0, '.', ',') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3">Total</th>
                    <td><strong>₹{{ number_format($sale->total, 0, '.', ',') }}</strong></td>
                </tr>
            </tfoot>
        </table>

        @if (in_array($sale->payment_method, ['cash', 'credit'], true)
            || $sale->customer_credit_applied > 0
            || $sale->customer_credit_added > 0
            || $sale->customer_debt_paid > 0)
            <section class="invoice-payment" aria-label="Payment details">
                @if ($sale->cash_received > 0)
                    <div><span>Cash received</span><strong>₹{{ number_format($sale->cash_received, 0, '.', ',') }}</strong></div>
                @endif
                @if ($sale->customer_credit_applied > 0)
                    <div><span>Customer credit used</span><strong>₹{{ number_format($sale->customer_credit_applied, 0, '.', ',') }}</strong></div>
                @endif
                @if ($sale->customer_debt_paid > 0)
                    <div><span>Previous debt paid</span><strong>₹{{ number_format($sale->customer_debt_paid, 0, '.', ',') }}</strong></div>
                @endif
                @if ($sale->payment_method === 'credit')
                    <div><span>Balance due</span><strong>₹{{ number_format(max(0, $sale->total - $sale->cash_received - $sale->customer_credit_applied - $sale->customerPayments->sum('amount')), 0, '.', ',') }}</strong></div>
                @endif
                @if ($sale->customer_credit_added > 0)
                    <div><span>Customer credit added</span><strong>₹{{ number_format($sale->customer_credit_added, 0, '.', ',') }}</strong></div>
                @endif
                @if ($sale->change_due > 0)
                    <div><span>Change</span><strong>₹{{ number_format($sale->change_due, 0, '.', ',') }}</strong></div>
                @endif
            </section>
        @endif

        <footer class="invoice-footer">Thank you for your purchase.</footer>
    </article>

    @if (request()->boolean('print'))
        <script>
            window.addEventListener('load', () => window.print());
        </script>
    @endif
@endsection
