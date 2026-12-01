<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ !$is_all_customers ? 'Customer Ledger - ' . ($customer->customer_name ?? 'Customer') : 'All Customers' }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10px; color: #1e293b; margin: 0; padding: 0; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
        .header h2 { margin: 0; font-size: 16px; text-transform: uppercase; letter-spacing: 0.5px; color: #0f172a; }
        .header p { margin: 2px 0; font-size: 9px; color: #475569; }
        .header h4 { margin: 6px 0 0; font-size: 12px; text-transform: uppercase; background: #0f172a; color: #fff; display: inline-block; padding: 3px 12px; border-radius: 3px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.5px; }
        .meta-table td { padding: 4px 6px; vertical-align: top; }
        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary-table td { width: 25%; border: 1px solid #cbd5e1; padding: 5px 8px; text-align: center; background: #f8fafc; }
        .summary-label { font-size: 8px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .summary-val { font-size: 11px; font-weight: bold; margin-top: 2px; color: #0f172a; }
        .ledger-table { width: 100%; border-collapse: collapse; }
        .ledger-table thead { display: table-header-group; }
        .ledger-table th { background: #1e293b; color: #ffffff; padding: 6px 5px; font-size: 9px; text-align: left; border: 1px solid #1e293b; }
        .ledger-table td { padding: 5px; border: 1px solid #cbd5e1; vertical-align: top; font-size: 9px; }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .text-danger { color: #b91c1c; font-weight: bold; }
        .text-success { color: #15803d; font-weight: bold; }
        .bg-light { background: #f1f5f9; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $custDisplayName = !$is_all_customers ? ($customer->customer_name ?? 'Customer') : 'All Customers';
        $closingBal = (float) ($closing_balance ?? 0);
        $closingLabel = $closingBal >= 0 ? 'Dr' : 'Cr';
    @endphp

    <div class="header">
        <h2>{{ \App\Models\Setting::get('company_name', 'VAHLA MILL STORE') }}</h2>
        <p>{{ \App\Models\Setting::get('company_address', 'Hanif Garden Dry Port Road Near Soha Mall Faisalabad') }}</p>
        <h4>CUSTOMER LEDGER STATEMENT</h4>
    </div>

    <table class="meta-table">
        <tr>
            <td style="width: 60%;">
                <strong>Customer Name:</strong> <span style="font-size: 11px;">{{ $custDisplayName }}</span><br>
                @if(!empty($zone_name))
                    <strong>Zone:</strong> {{ $zone_name }}<br>
                @endif
                @if(!$is_all_customers && !empty($customer->mobile))
                    <strong>Mobile:</strong> {{ $customer->mobile }}<br>
                @endif
                @if(!$is_all_customers && !empty($customer->address))
                    <strong>Address:</strong> {{ $customer->address }}
                @endif
            </td>
            <td class="text-right" style="width: 40%;">
                <strong>Period:</strong> {{ \Carbon\Carbon::parse($start_date)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($end_date)->format('d-M-Y') }}<br>
                <strong>Generated On:</strong> {{ date('d-M-Y h:i A') }}<br>
                <strong>Currency:</strong> PKR
            </td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Opening Balance</div>
                <div class="summary-val">Rs {{ number_format((float) $opening_balance, 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Debit (Dr)</div>
                <div class="summary-val text-danger">Rs {{ number_format((float) $total_debit, 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Credit (Cr)</div>
                <div class="summary-val text-success">Rs {{ number_format((float) $total_credit, 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Overall Balance</div>
                <div class="summary-val">Rs {{ number_format(abs($closingBal), 2) }} {{ $closingLabel }}</div>
            </td>
        </tr>
    </table>

    <table class="ledger-table">
        <thead>
            <tr>
                <th style="width: 11%;">Date</th>
                <th style="width: 12%;">Ref / Invoice</th>
                <th style="width: 18%;">Customer</th>
                <th>Description</th>
                <th style="width: 12%;" class="text-right">Debit (Dr)</th>
                <th style="width: 12%;" class="text-right">Credit (Cr)</th>
                <th style="width: 13%;" class="text-right">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr class="bg-light">
                <td class="text-center">-</td>
                <td class="text-center">-</td>
                <td class="text-center">-</td>
                <td>Opening Balance (B/F)</td>
                <td class="text-right">-</td>
                <td class="text-right">-</td>
                <td class="text-right">Rs {{ number_format((float) $opening_balance, 2) }}</td>
            </tr>
            @foreach($transactions as $t)
                @php
                    $dr = (float) ($t['debit'] ?? 0);
                    $cr = (float) ($t['credit'] ?? 0);
                    $bal = (float) ($t['balance'] ?? 0);
                @endphp
                <tr>
                    <td class="text-center">{{ $t['date'] }}</td>
                    <td class="text-center">{{ $t['invoice'] ?? '-' }}</td>
                    <td>{{ $t['customer_name'] ?? $custDisplayName }}</td>
                    <td>{{ $t['description'] ?? '-' }}</td>
                    <td class="text-right text-danger">{{ $dr > 0 ? 'Rs ' . number_format($dr, 2) : '-' }}</td>
                    <td class="text-right text-success">{{ $cr > 0 ? 'Rs ' . number_format($cr, 2) : '-' }}</td>
                    <td class="text-right"><strong>Rs {{ number_format(abs($bal), 2) }} {{ $bal >= 0 ? 'Dr' : 'Cr' }}</strong></td>
                </tr>
            @endforeach
            <tr class="bg-light">
                <td colspan="4" class="text-right">Totals &amp; Overall Closing Balance:</td>
                <td class="text-right text-danger">Rs {{ number_format((float) $total_debit, 2) }}</td>
                <td class="text-right text-success">Rs {{ number_format((float) $total_credit, 2) }}</td>
                <td class="text-right">Rs {{ number_format(abs($closingBal), 2) }} {{ $closingLabel }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
