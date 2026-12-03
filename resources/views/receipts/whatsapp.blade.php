<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { color: #1f2933; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1, p { margin: 0; }
        .heading { border-bottom: 2px solid #1f5b45; margin-bottom: 18px; padding-bottom: 12px; text-align: center; }
        .heading h1 { color: #1f5b45; font-size: 20px; margin-bottom: 4px; }
        .muted { color: #62716a; }
        .meta { margin-bottom: 18px; width: 100%; }
        .meta td { padding: 4px 0; }
        .meta td:last-child { text-align: right; }
        table.items { border-collapse: collapse; margin-top: 10px; width: 100%; }
        .items th, .items td { border-bottom: 1px solid #d8dfda; padding: 8px 5px; text-align: right; }
        .items th:first-child, .items td:first-child { text-align: left; }
        .total { border-top: 2px solid #1f5b45; font-size: 15px; font-weight: bold; margin-top: 12px; padding-top: 10px; text-align: right; }
        .footer { color: #62716a; margin-top: 24px; text-align: center; }
    </style>
</head>
<body>
    <header class="heading">
        <h1>{{ $settings['receipt_heading'] }}</h1>
        <p class="muted">Sales receipt</p>
    </header>

    <table class="meta">
        <tr><td class="muted">Receipt</td><td>{{ $sale->receipt_number }}</td></tr>
        <tr><td class="muted">Date</td><td>{{ $sale->created_at->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</td></tr>
        <tr><td class="muted">Customer</td><td>{{ $customer->name }}</td></tr>
        <tr><td class="muted">Payment</td><td>{{ match ($sale->payment_method) { 'gpay' => 'GPay', 'bank_transfer' => 'Bank transfer', 'credit' => 'Credit / pay later', default => 'Cash' } }}</td></tr>
    </table>

    <table class="items">
        <thead>
            <tr><th>Product</th><th>Qty</th><th>Sale price</th><th>Total</th></tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>{{ $item['name'] }}</td>
                    <td>{{ $item['quantity'] }} {{ $item['quantity_unit'] }}</td>
                    <td>₹{{ number_format($item['unit_price'], 0, '.', ',') }}</td>
                    <td>₹{{ number_format($item['line_total'], 0, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="total">Total: ₹{{ number_format($sale->total, 0, '.', ',') }}</p>
    @if ($sale->cash_received > 0)
        <p class="total">Cash received: ₹{{ number_format($sale->cash_received, 0, '.', ',') }}</p>
    @endif
    @if ($sale->customer_credit_applied > 0)
        <p class="total">Customer credit used: ₹{{ number_format($sale->customer_credit_applied, 0, '.', ',') }}</p>
    @endif
    @if ($sale->customer_debt_paid > 0)
        <p class="total">Previous debt paid: ₹{{ number_format($sale->customer_debt_paid, 0, '.', ',') }}</p>
    @endif
    @if ($sale->payment_method === 'credit')
        <p class="total">Balance due: ₹{{ number_format(max(0, $sale->total - $sale->cash_received - $sale->customer_credit_applied), 0, '.', ',') }}</p>
    @endif
    @if ($sale->customer_credit_added > 0)
        <p class="total">Customer credit added: ₹{{ number_format($sale->customer_credit_added, 0, '.', ',') }}</p>
    @endif
    @if ($sale->change_due > 0)
        <p class="total">Change: ₹{{ number_format($sale->change_due, 0, '.', ',') }}</p>
    @endif
    <p class="footer">{{ $settings['receipt_footer'] }}</p>
</body>
</html>
