<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ !$is_all_customers ? 'Customer Ledger - ' . ($customer->customer_name ?? 'Customer') : 'All Customers' }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 9.5px;
            color: #1e3a8a;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #3b82f6;
            margin-bottom: 10px;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 8px;
        }
        .title-badge {
            display: inline-block;
            background-color: #3b82f6;
            color: #ffffff;
            font-weight: bold;
            font-size: 10.5px;
            padding: 3px 11px;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-radius: 2px;
            margin-bottom: 5px;
        }
        .customer-heading {
            font-size: 15px;
            font-weight: bold;
            color: #1e40af;
            text-transform: uppercase;
            margin: 2px 0 4px 0;
        }
        .meta-line {
            font-size: 9px;
            color: #1e3a8a;
            line-height: 1.45;
        }
        .company-right {
            text-align: right;
            font-size: 8.5px;
            color: #1e3a8a;
            line-height: 1.4;
        }
        .company-logo {
            max-height: 50px;
            width: auto;
            margin-bottom: 4px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .summary-table td {
            width: 25%;
            border: 1px solid #3b82f6;
            padding: 5px 8px;
            text-align: center;
            background: #e0f2fe;
        }
        .summary-label {
            font-size: 7.5px;
            text-transform: uppercase;
            color: #1e3a8a;
            font-weight: bold;
        }
        .summary-val {
            font-size: 10.5px;
            font-weight: bold;
            margin-top: 2px;
            color: #1e40af;
        }
        .ledger-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #3b82f6;
        }
        .ledger-table thead { display: table-header-group; }
        .ledger-table th {
            background-color: #374151;
            color: #ffffff;
            padding: 6px 5px;
            font-size: 8.5px;
            text-align: left;
            border: 1px solid #3b82f6;
            text-transform: uppercase;
        }
        .ledger-table td {
            padding: 5px;
            border: 1px solid #3b82f6;
            vertical-align: top;
            font-size: 8.5px;
            color: #000000;
        }
        .row-even { background-color: #f0f9ff; }
        .row-highlight { background-color: #e0f2fe; font-weight: bold; color: #1e3a8a; }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .text-danger { color: #b91c1c; font-weight: bold; }
        .text-success { color: #15803d; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $custDisplayName = !$is_all_customers ? ($customer->customer_name ?? 'Customer') : 'All Customers';
        $closingBal = (float) ($closing_balance ?? 0);
        $closingLabel = $closingBal >= 0 ? 'Dr' : 'Cr';
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 56%; text-align: left;">
                <div class="title-badge">CUSTOMER LEDGER STATEMENT</div>
                <div class="customer-heading">{{ $custDisplayName }}</div>
                <div class="meta-line">
                    @if(!empty($zone_name))
                        <strong>Zone:</strong> {{ $zone_name }} &nbsp;|&nbsp;
                    @endif
                    @if(!$is_all_customers && !empty($customer->mobile))
                        <strong>Mobile:</strong> {{ $customer->mobile }}<br>
                    @endif
                    @if(!$is_all_customers && !empty($customer->address))
                        <strong>Address:</strong> {{ $customer->address }}<br>
                    @endif
                    <strong>Period:</strong> {{ \Carbon\Carbon::parse($start_date)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($end_date)->format('d-M-Y') }}<br>
                    <strong>Currency:</strong> PKR &nbsp;|&nbsp; <strong>Printed:</strong> {{ date('d-M-Y h:i A') }}
                </div>
            </td>
            <td class="company-right" style="width: 44%;">
                @if(!empty($company_logo_base64))
                    <img src="{{ $company_logo_base64 }}" alt="Company Logo" class="company-logo"><br>
                @else
                    <div style="font-size: 14px; font-weight: bold; color: #1e40af; margin-bottom: 3px;">{{ \App\Models\Setting::get('company_name', 'VAHLA MILL STORE') }}</div>
                @endif
                <div>{{ \App\Models\Setting::get('company_address', 'SHOP NO. 91/1, OPP: FG GIRLS HIGH SCHOOL, SADDAR BAZAR HYDERABAD SINDH') }}</div>
                <div>{{ \App\Models\Setting::get('company_phone', '+92-022-2781224 / 0300-3077299') }}</div>
                @if(\App\Models\Setting::get('company_ntn'))
                    <div><strong>NTN:</strong> {{ \App\Models\Setting::get('company_ntn') }}</div>
                @endif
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
                <th style="width: 11%; text-align: center;">Date</th>
                <th style="width: 12%; text-align: center;">Ref / Invoice</th>
                <th style="width: 18%;">Customer</th>
                <th>Description</th>
                <th style="width: 12%; text-align: right;">Debit (Dr)</th>
                <th style="width: 12%; text-align: right;">Credit (Cr)</th>
                <th style="width: 13%; text-align: right;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr class="row-highlight">
                <td class="text-center">-</td>
                <td class="text-center">-</td>
                <td class="text-center">-</td>
                <td>Opening Balance (B/F)</td>
                <td class="text-right">-</td>
                <td class="text-right">-</td>
                <td class="text-right">Rs {{ number_format((float) $opening_balance, 2) }}</td>
            </tr>
            @foreach($transactions as $idx => $t)
                @php
                    $dr = (float) ($t['debit'] ?? 0);
                    $cr = (float) ($t['credit'] ?? 0);
                    $bal = (float) ($t['balance'] ?? 0);
                @endphp
                <tr class="{{ $idx % 2 === 1 ? 'row-even' : '' }}">
                    <td class="text-center">{{ $t['date'] }}</td>
                    <td class="text-center"><strong>{{ $t['invoice'] ?? '-' }}</strong></td>
                    <td style="color: #1e3a8a;"><strong>{{ $t['customer_name'] ?? $custDisplayName }}</strong></td>
                    <td>{{ $t['description'] ?? '-' }}</td>
                    <td class="text-right text-danger">{{ $dr > 0 ? 'Rs ' . number_format($dr, 2) : '-' }}</td>
                    <td class="text-right text-success">{{ $cr > 0 ? 'Rs ' . number_format($cr, 2) : '-' }}</td>
                    <td class="text-right"><strong>Rs {{ number_format(abs($bal), 2) }} {{ $bal >= 0 ? 'Dr' : 'Cr' }}</strong></td>
                </tr>
            @endforeach
            <tr class="row-highlight">
                <td colspan="4" class="text-right">Totals &amp; Overall Closing Balance:</td>
                <td class="text-right text-danger">Rs {{ number_format((float) $total_debit, 2) }}</td>
                <td class="text-right text-success">Rs {{ number_format((float) $total_credit, 2) }}</td>
                <td class="text-right">Rs {{ number_format(abs($closingBal), 2) }} {{ $closingLabel }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
