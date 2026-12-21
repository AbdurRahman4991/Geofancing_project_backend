<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; font-size: 12px; }
        h1, h2, p { margin: 0 0 8px; }
        .header { border-bottom: 2px solid #333; padding-bottom: 12px; margin-bottom: 18px; }
        .title { text-align: right; float: right; }
        .meta { width: 100%; margin: 16px 0; }
        .meta td { vertical-align: top; width: 50%; }
        table.items { border-collapse: collapse; width: 100%; margin-top: 18px; }
        .items th, .items td { border: 1px solid #aaa; padding: 8px; }
        .items th { background: #eee; text-align: left; }
        .right { text-align: right; }
        .totals { margin: 14px 0 0 auto; width: 45%; border-collapse: collapse; }
        .totals td { padding: 5px 8px; }
        .grand { border-top: 2px solid #333; font-weight: bold; }
        .signatures { margin-top: 60px; width: 100%; }
        .signatures td { width: 50%; text-align: center; padding-top: 8px; }
        .line { border-top: 1px solid #555; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title"><h1>INVOICE</h1><strong>{{ $invoice->invoice_number }}</strong></div>
        <h2>{{ $company->company_name }}</h2>
        <p>{{ $company->address }}</p>
        <p>{{ $company->phone }} @if($company->email) | {{ $company->email }} @endif</p>
    </div>
    <table class="meta">
        <tr>
            <td><strong>Bill to:</strong> {{ $invoice->challan?->order?->geofence?->firm_name ?? '—' }}<br>{{ $invoice->challan?->order?->geofence?->address ?? '' }}<br><strong>Order:</strong> {{ $invoice->challan?->order?->order_number ?? '—' }}</td>
            <td class="right"><strong>Invoice date:</strong> {{ $invoice->invoice_date?->format('d M Y') }}<br><strong>Challan:</strong> {{ $invoice->challan?->challan_number ?? '—' }}<br><strong>Status:</strong> {{ ucfirst($invoice->status) }}</td>
        </tr>
    </table>
    <table class="items">
        <thead><tr><th style="width: 8%">#</th><th>Product</th><th class="right">Quantity</th><th class="right">Unit price</th><th class="right">Amount</th></tr></thead>
        <tbody>
        @forelse($invoice->items as $index => $item)
            <tr><td>{{ $index + 1 }}</td><td>{{ $item->product?->product_name ?? 'Product' }}</td><td class="right">{{ number_format((float) $item->quantity, 3) }}</td><td class="right">{{ number_format((float) $item->unit_price, 2) }}</td><td class="right">{{ number_format((float) $item->line_total, 2) }}</td></tr>
        @empty
            <tr><td colspan="5">No items</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Subtotal</td><td class="right">{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
        <tr><td>Discount</td><td class="right">-{{ number_format((float) $invoice->discount, 2) }}</td></tr>
        <tr><td>Tax</td><td class="right">{{ number_format((float) $invoice->tax, 2) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="right">{{ number_format((float) $invoice->total, 2) }}</td></tr>
        @if((float) $invoice->returned_amount > 0)<tr><td>Returned</td><td class="right">-{{ number_format((float) $invoice->returned_amount, 2) }}</td></tr>@endif
        <tr><td>Paid</td><td class="right">-{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
        <tr class="grand"><td>Balance due</td><td class="right">{{ number_format((float) $invoice->balance_due, 2) }}</td></tr>
    </table>
    @if($invoice->notes)<p style="margin-top: 14px"><strong>Notes:</strong> {{ $invoice->notes }}</p>@endif
    <table class="signatures"><tr><td><div class="line">Authorized signature</div></td><td><div class="line">Customer signature</div></td></tr></table>
</body>
</html>
