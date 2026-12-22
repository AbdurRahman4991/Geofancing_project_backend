<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; font-size: 11px; }
        h1, h2, p { margin: 0 0 7px; }
        .header { border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 16px; }
        .company { color: #555; }
        .meta { width: 100%; margin: 12px 0; }
        .meta td { width: 50%; vertical-align: top; padding: 3px 0; }
        table.entries { border-collapse: collapse; width: 100%; margin-top: 16px; }
        .entries th, .entries td { border: 1px solid #aaa; padding: 6px; }
        .entries th { background: #eee; text-align: left; }
        .right { text-align: right; }
        .balance { margin: 16px 0 0 auto; width: 42%; border-collapse: collapse; }
        .balance td { border: 1px solid #aaa; padding: 7px; }
        .closing { font-weight: bold; background: #eee; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Customer Ledger</h1>
        @if($company)
            <h2>{{ $company->company_name }}</h2>
            <p class="company">{{ $company->address ?? '' }} @if($company->phone) | {{ $company->phone }} @endif</p>
        @endif
    </div>
    <table class="meta">
        <tr>
            <td><strong>Customer:</strong> {{ $data['customer']['firm_name'] }}<br>
                <strong>Code:</strong> {{ $data['customer']['customer_code'] ?? '—' }}<br>
                <strong>Address:</strong> {{ $data['customer']['address'] ?? '—' }}</td>
            <td class="right"><strong>From:</strong> {{ $data['period']['from'] ?? 'Beginning' }}<br>
                <strong>To:</strong> {{ $data['period']['to'] ?? 'Current' }}<br>
                <strong>Opening balance:</strong> {{ $data['opening_balance'] }}</td>
        </tr>
    </table>
    <table class="entries">
        <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th class="right">Debit</th><th class="right">Credit</th><th class="right">Balance</th></tr></thead>
        <tbody>
        @forelse($data['transactions'] as $entry)
            <tr>
                <td>{{ $entry['date'] }}</td>
                <td>{{ ucwords(str_replace('_', ' ', $entry['type'])) }}</td>
                <td>{{ $entry['reference'] ?? '—' }}</td>
                <td class="right">{{ $entry['debit'] }}</td>
                <td class="right">{{ $entry['credit'] }}</td>
                <td class="right">{{ $entry['balance'] }}</td>
            </tr>
        @empty
            <tr><td colspan="6">No transactions in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="balance">
        <tr><td>Opening balance</td><td class="right">{{ $data['opening_balance'] }}</td></tr>
        <tr class="closing"><td>Closing balance</td><td class="right">{{ $data['closing_balance'] }}</td></tr>
    </table>
</body>
</html>
