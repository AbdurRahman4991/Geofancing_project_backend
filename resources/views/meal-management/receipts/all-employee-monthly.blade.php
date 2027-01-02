<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">

    <title>All Employee Monthly Meal Bill</title>

    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #222;
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #333;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }

        .employee-title {
            background: #eeeeee;
            padding: 10px;
            margin-bottom: 12px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 7px;
            text-align: left;
        }

        th {
            background: #eeeeee;
        }

        .amount {
            text-align: right;
        }

        .section-title {
            margin: 15px 0 8px;
            font-size: 13px;
        }

        .page-break {
            page-break-after: always;
        }

        .footer {
            margin-top: 25px;
            text-align: center;
            font-size: 9px;
        }

        .no-data {
            text-align: center;
            padding: 25px;
        }
    </style>
</head>

<body>

<div class="header">
    <h2>MEAL MANAGEMENT SYSTEM</h2>
    <h3>ALL EMPLOYEE MONTHLY BILL REPORT</h3>

    <p>
        Month:
        {{ \Carbon\Carbon::create($year, $month, 1)->format('F Y') }}
    </p>

    <p>Total Employees: {{ $total_employees }}</p>
</div>

@if($bills->isEmpty())

    <div class="no-data">
        <h3>No monthly bills found.</h3>
    </div>

@else

    @foreach($bills as $bill)

        <div class="employee-title">
            <strong>Employee:</strong>
            {{ $bill->user?->name ?? 'N/A' }}

            <br>

            <strong>Email:</strong>
            {{ $bill->user?->email ?? 'N/A' }}

            <br>

            <strong>Bill Month:</strong>
            {{ \Carbon\Carbon::create($bill->year, $bill->month, 1)->format('F Y') }}
        </div>

        <h4 class="section-title">Monthly Billing Summary</h4>

        <table>
            <tr>
                <th>Description</th>
                <th class="amount">Value</th>
            </tr>

            <tr>
                <td>Normal Quantity</td>
                <td class="amount">{{ $bill->normal_quantity }}</td>
            </tr>

            <tr>
                <td>VIP Quantity</td>
                <td class="amount">{{ $bill->vip_quantity }}</td>
            </tr>

            <tr>
                <td>Normal Unit Price</td>
                <td class="amount">
                    {{ number_format((float) $bill->normal_unit_price, 2) }}
                </td>
            </tr>

            <tr>
                <td>VIP Unit Price</td>
                <td class="amount">
                    {{ number_format((float) $bill->vip_unit_price, 2) }}
                </td>
            </tr>

            <tr>
                <td>Total Bill Amount</td>
                <td class="amount">
                    {{ number_format((float) $bill->total_amount, 2) }}
                </td>
            </tr>

            <tr>
                <td>Opening Balance</td>
                <td class="amount">
                    {{ number_format((float) $bill->opening_balance, 2) }}
                </td>
            </tr>

            <tr>
                <td>Paid Amount</td>
                <td class="amount">
                    {{ number_format((float) $bill->paid_amount, 2) }}
                </td>
            </tr>

            <tr>
                <td>Closing Balance</td>
                <td class="amount">
                    {{ number_format((float) $bill->closing_balance, 2) }}
                </td>
            </tr>

            <tr>
                <td>Bill Status</td>
                <td>{{ ucfirst($bill->status) }}</td>
            </tr>
        </table>

        <h4 class="section-title">Transaction Details</h4>

        <table>
            <thead>
                <tr>
                    <th>SL</th>
                    <th>Date</th>
                    <th>Transaction Type</th>
                    <th>Reference</th>
                    <th>Payment Method</th>
                    <th class="amount">Amount</th>
                </tr>
            </thead>

            <tbody>
                @forelse($bill->monthlyTransactions as $index => $transaction)

                    <tr>
                        <td>{{ $index + 1 }}</td>

                        <td>{{ $transaction->transaction_date }}</td>

                        <td>
                            {{ ucfirst(str_replace('_', ' ', $transaction->type)) }}
                        </td>

                        <td>{{ $transaction->reference ?? 'N/A' }}</td>

                        <td>{{ $transaction->payment_method ?? 'N/A' }}</td>

                        <td class="amount">
                            {{ number_format((float) $transaction->amount, 2) }}
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="6" style="text-align:center;">
                            No transactions found.
                        </td>
                    </tr>

                @endforelse
            </tbody>
        </table>

        <div class="footer">
            <p>Generated on: {{ now()->format('d M Y h:i A') }}</p>
            <p>Authorized Signature: __________________________</p>
        </div>

        @if(!$loop->last)
            <div class="page-break"></div>
        @endif

    @endforeach

@endif

</body>
</html>