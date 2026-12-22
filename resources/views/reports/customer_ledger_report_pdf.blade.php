<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Customer Ledger Report</title>

    <style>
        @page { margin: 25px 25px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #333; line-height: 1.5; }
        .company-header { text-align: center; padding-bottom: 12px; margin-bottom: 15px; border-bottom: 2px solid #333; }
        .company-name { font-size: 21px; font-weight: bold; margin-bottom: 8px; text-transform: uppercase; }
        .company-info { font-size: 9px; line-height: 1.8; color: #555; text-align: center; }
        .company-info p { margin: 2px 0; }
        .report-title { text-align: center; font-size: 16px; font-weight: bold; margin: 15px 0; text-transform: uppercase; letter-spacing: 0.5px; }
        .generated-date { text-align: right; font-size: 8px; color: #666; margin-bottom: 12px; }
        .section-title { font-size: 11px; font-weight: bold; margin-bottom: 8px; padding-bottom: 5px; border-bottom: 1px solid #999; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .summary td { width: 25%; border: 1px solid #ccc; padding: 8px; vertical-align: middle; }
        .summary-label { font-size: 8px; color: #666; font-weight: bold; }
        .summary-value { font-size: 14px; font-weight: bold; margin-top: 3px; color: #222; }
        .filter-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .filter-table td { border: 1px solid #ddd; padding: 6px; font-size: 8px; }
        .filter-label { font-weight: bold; color: #555; }
        .details { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .details th { background-color: #e9e9e9; color: #222; font-weight: bold; text-align: center; border: 1px solid #777; padding: 7px 4px; font-size: 8px; }
        .details td { border: 1px solid #aaa; padding: 6px 4px; font-size: 8px; vertical-align: middle; }
        .details tbody tr:nth-child(even) { background-color: #f7f7f7; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .paid { color: #16803c; font-weight: bold; }
        .unpaid { color: #dc2626; font-weight: bold; }
        .due { color: #d97706; font-weight: bold; }
        .footer { margin-top: 12px; padding-top: 7px; border-top: 1px solid #ccc; text-align: right; font-size: 8px; color: #555; }
        .no-record { text-align: center; padding: 15px; font-weight: bold; color: #777; }
    </style>
</head>

<body>
    <div class="company-header">
        <div class="company-name">{{ $company->company_name ?? 'Company Name' }}</div>
        <div class="company-info">
            <p><strong>Address:</strong> {{ $company->address ?? 'N/A' }}</p>
            <p><strong>Phone:</strong> {{ $company->phone ?? 'N/A' }}</p>
            <p><strong>Email:</strong> {{ $company->email ?? 'N/A' }}</p>
        </div>
    </div>

    <div class="report-title">Customer Ledger Report</div>

    <div class="generated-date">
        Generated Date: {{ now()->format('d M Y h:i A') }}
    </div>

    <div class="section-title">Report Summary</div>

    <table class="summary">
        <tr>
            <td><div class="summary-label">Total Customers</div><div class="summary-value">{{ $summary['total_customers'] ?? 0 }}</div></td>
            <td><div class="summary-label">Paid Customers</div><div class="summary-value paid">{{ $summary['paid_customers'] ?? 0 }}</div></td>
            <td><div class="summary-label">Unpaid Customers</div><div class="summary-value unpaid">{{ $summary['unpaid_customers'] ?? 0 }}</div></td>
            <td><div class="summary-label">Due Customers</div><div class="summary-value due">{{ $summary['due_customers'] ?? 0 }}</div></td>
        </tr>
        <tr>
            <td><div class="summary-label">Total Sales</div><div class="summary-value">{{ $summary['total_sales'] ?? '0.00' }}</div></td>
            <td><div class="summary-label">Total Paid</div><div class="summary-value">{{ $summary['total_paid'] ?? '0.00' }}</div></td>
            <td><div class="summary-label">Total Returns</div><div class="summary-value">{{ $summary['total_returned'] ?? '0.00' }}</div></td>
            <td><div class="summary-label">Total Due</div><div class="summary-value">{{ $summary['total_due'] ?? '0.00' }}</div></td>
        </tr>
    </table>

    <div class="section-title">Report Filters</div>
    <table class="filter-table">
        <tr>
            <td><span class="filter-label">From Date:</span> {{ $filters['from_date'] }}</td>
            <td><span class="filter-label">To Date:</span> {{ $filters['to_date'] }}</td>
            <td><span class="filter-label">Status:</span> {{ ucfirst($filters['status'] ?? 'All') }}</td>
        </tr>
    </table>

    <div class="section-title">Customer Ledger Details</div>
    <table class="details">
        <thead>
            <tr>
                <th width="4%">SL</th>
                <th width="9%">Customer Code</th>
                <th width="15%">Customer Name</th>
                <th width="19%">Address</th>
                <th width="10%">Opening Balance</th>
                <th width="9%">Sales</th>
                <th width="9%">Paid</th>
                <th width="8%">Returns</th>
                <th width="9%">Due</th>
                <th width="8%">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($customers as $index => $customer)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>{{ $customer['customer_code'] ?? 'N/A' }}</td>
                    <td>{{ $customer['firm_name'] ?? 'N/A' }}</td>
                    <td>{{ $customer['address'] ?? 'N/A' }}</td>
                    <td class="text-right">{{ $customer['opening_balance'] }}</td>
                    <td class="text-right">{{ $customer['sales'] }}</td>
                    <td class="text-right">{{ $customer['paid'] }}</td>
                    <td class="text-right">{{ $customer['returned'] }}</td>
                    <td class="text-right">{{ $customer['due'] }}</td>
                    <td class="text-center"><span class="{{ $customer['status'] }}">{{ ucfirst($customer['status']) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="10" class="no-record">No Customer Ledger Records Found</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <strong>Total Records:</strong> {{ $customers->count() }}
    </div>
</body>
</html>
