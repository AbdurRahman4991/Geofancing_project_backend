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
        .signatures { margin-top: 70px; width: 100%; }
        .signatures td { width: 33%; text-align: center; padding-top: 8px; }
        .line { border-top: 1px solid #555; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title"><h1>DELIVERY CHALLAN</h1><strong>{{ $challan->challan_number }}</strong></div>
        <h2>{{ $company->company_name }}</h2>
        <p>{{ $company->address }}</p>
        <p>{{ $company->phone }} @if($company->email) | {{ $company->email }} @endif</p>
    </div>
    <table class="meta">
        <tr>
            <td><strong>Customer:</strong> {{ $challan->order?->geofence?->firm_name ?? '—' }}<br>{{ $challan->order?->geofence?->address ?? '' }}<br><strong>Order:</strong> {{ $challan->order?->order_number ?? '—' }}</td>
            <td class="right"><strong>Challan date:</strong> {{ $challan->challan_date?->format('d M Y') }}<br><strong>Warehouse:</strong> {{ $challan->warehouse?->warehouse_name ?? '—' }}<br><strong>Vehicle:</strong> {{ $challan->vehicle_number ?? '—' }}<br><strong>Received by:</strong> {{ $challan->receiver_name ?? '—' }}</td>
        </tr>
    </table>
    <table class="items">
        <thead><tr><th style="width: 8%">#</th><th>Product</th><th class="right" style="width: 25%">Quantity</th></tr></thead>
        <tbody>
        @forelse($challan->items as $index => $item)
            <tr><td>{{ $index + 1 }}</td><td>{{ $item->product?->product_name ?? 'Product' }}</td><td class="right">{{ number_format((float) $item->quantity, 3) }}</td></tr>
        @empty
            <tr><td colspan="3">No items</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($challan->notes)<p style="margin-top: 14px"><strong>Notes:</strong> {{ $challan->notes }}</p>@endif
    <table class="signatures"><tr><td><div class="line">Prepared by</div></td><td><div class="line">Delivered by</div></td><td><div class="line">Customer signature</div></td></tr></table>
</body>
</html>
