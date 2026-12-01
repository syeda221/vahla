@extends('admin_panel.layout.app')

@section('content')
<style>
    /* Standardized Sale Report Pattern Styling */
    .sale-report-container {
        padding: 10px 14px;
        background: #f1f5f9;
        min-height: calc(100vh - 75px);
    }
    .sale-filter-label {
        margin-right: 4px !important;
        margin-bottom: 0 !important;
        white-space: nowrap;
        font-weight: 700;
        font-size: .78rem;
        color: #475569;
    }
    .summary-pill-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        overflow-x: auto;
        white-space: nowrap;
    }
    .stat-pill {
        flex: 1 1 0px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        text-align: center;
        box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    }
    .stat-pill .stat-label {
        font-size: .60rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 1px;
    }
    .stat-pill .stat-val {
        font-size: .88rem;
        font-weight: 800;
        line-height: 1.2;
    }

    /* Mobile Cards Styling */
    .mob-card {
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
    }
    .mob-metric-card {
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        padding: 10px 6px;
        text-align: center;
        height: 100%;
    }
    .mob-metric-label {
        font-size: 11px;
        color: #64748b;
        font-weight: 600;
    }
    .mob-metric-val {
        font-size: 14px;
        font-weight: 800;
    }

    /* Table Styling with Sticky Header */
    .sale-table-wrap {
        height: calc(100vh - 250px);
        max-height: calc(100vh - 250px);
        min-height: 380px;
        overflow-y: auto;
        border: 1px solid #3b82f6;
        border-radius: 8px;
        background: #ffffff;
    }
    .report-table {
        font-size: .78rem;
        margin-bottom: 0;
    }
    .report-table thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #374151 !important;
        color: #ffffff !important;
        font-size: .75rem;
        font-weight: 700;
        padding: 9px 10px;
        border-bottom: 2px solid #3b82f6;
        white-space: nowrap;
    }
    .report-table tbody tr:nth-child(even) td {
        background-color: rgba(224, 242, 254, 0.45);
    }

    .balance-positive {
        color: #16a34a;
        font-weight: bold;
    }
    .balance-negative {
        color: #dc2626;
        font-weight: bold;
    }

    @media print {
        @page { size: A4 portrait; margin: 0; } /* Set margin to 0 to remove browser headers/footers */
        body {
            background: #ffffff !important;
            font-size: 11px;
            color: #1e3a8a !important;
            padding: 12mm 10mm !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .no-print, header, .sidebar, .navbar, .rt_nav_header, footer, .sale-report-container > .card.no-print { display: none !important; }
        .app-page-body { padding-top: 0 !important; margin-top: 0 !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto !important; margin-top: 0 !important; }
        
        /* Force table to show, hide mobile cards */
        .d-md-none { display: none !important; }
        .d-md-block { display: block !important; }
        
        /* Table Styling for Print */
        .sale-table-wrap { height: auto !important; max-height: none !important; overflow: visible !important; border: none !important; }
        .report-table { width: 100% !important; border-collapse: collapse !important; border: 1.5px solid #3b82f6 !important; margin-bottom: 16px !important; }
        .report-table th, .report-table td { border: 1px solid #93c5fd !important; padding: 6px !important; color: #1e3a8a !important; }
        .report-table tbody tr:nth-child(even) td { background-color: rgba(224, 242, 254, 0.45) !important; }
        .report-table thead th {
            position: static !important;
            background-color: #374151 !important;
            color: #ffffff !important;
            border-color: #4b5563 !important;
            border-bottom: 2px solid #3b82f6 !important;
            text-align: center !important;
            font-size: 11px !important;
            text-transform: uppercase;
        }
        
        /* Keep accent colors cleanly */
        .badge { border: none !important; padding: 0 !important; font-weight: 700 !important; background: transparent !important; box-shadow: none !important; color: #1e3a8a !important; }
        .text-primary { color: #1e40af !important; }
        .text-success, .balance-positive { color: #15803d !important; font-weight: bold !important; }
        .text-danger, .balance-negative { color: #b91c1c !important; font-weight: bold !important; }
        .text-dark { color: #1e3a8a !important; }
        .text-muted { color: #475569 !important; }
        
        /* Invoice-Style Print Header: Left = Heading & Customer, Right = Logo & Company */
        .print-ledger-header {
            display: flex !important;
            justify-content: space-between !important;
            align-items: flex-start !important;
            border-bottom: 2px solid #3b82f6 !important;
            padding-bottom: 10px !important;
            margin-bottom: 12px !important;
        }
        .print-ledger-left { text-align: left !important; max-width: 58%; }
        .print-ledger-badge {
            display: inline-block;
            background-color: #3b82f6 !important;
            color: #ffffff !important;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 0.8px;
            padding: 4px 12px;
            border-radius: 999px;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .print-ledger-left h2 {
            font-weight: 800;
            margin: 2px 0 4px 0;
            font-size: 20px;
            color: #1e40af !important;
            text-transform: uppercase;
        }
        .print-ledger-meta {
            font-size: 11px;
            color: #1e3a8a !important;
            line-height: 1.5;
        }
        .print-ledger-right { text-align: right !important; max-width: 40%; }
        .print-ledger-right img {
            max-height: 58px;
            max-width: 190px;
            object-fit: contain;
            margin-bottom: 4px;
        }
        .print-company-name {
            font-weight: 800;
            font-size: 13px;
            color: #1e40af !important;
            text-transform: uppercase;
        }
        .print-company-sub {
            font-size: 10px;
            color: #334155 !important;
            line-height: 1.4;
        }
        
        /* Hide unwanted UI elements during print */
        #ledgerHeader, .summary-pill-bar, .card:not(.d-print-block) { display: none !important; box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
    }
</style>

<div class="sale-report-container">

    {{-- DESKTOP FILTER HEADER CARD (d-none d-md-block Standard Pattern) --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <form id="ledgerFormDesk">
                
                {{-- Top Section: Left Title, Mid Dates with Gap, Last Buttons --}}
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-2 pb-2 border-bottom">
                    
                    {{-- Left Title --}}
                    <div class="d-flex align-items-center me-3">
                        <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                            <i class="fas fa-file-invoice-dollar text-primary me-2"></i>Customer Ledger Report
                        </span>
                    </div>

                    {{-- Mid Dates with Explicit Spacing Gap --}}
                    <div class="d-flex align-items-center me-auto flex-wrap" style="gap: 16px !important;">
                        <div class="d-flex align-items-center gap-1">
                            <label for="start_date_desk" class="sale-filter-label mb-0 ms-1 me-1">Start:</label>
                            <input type="date" name="start_date" id="start_date_desk" class="form-control form-control-sm fw-bold startDateInput" value="2000-01-01" style="height: 32px; width: 135px; font-size: .78rem; border-radius: 6px;">
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <label for="end_date_desk" class="sale-filter-label mb-0 ms-2 me-1">End:</label>
                            <input type="date" name="end_date" id="end_date_desk" class="form-control form-control-sm fw-bold endDateInput" value="{{ date('Y-m-d') }}" style="height: 32px; width: 135px; font-size: .78rem; border-radius: 6px;">
                        </div>
                    </div>

                    {{-- Last Buttons with X-Axis Gap --}}
                    <div class="d-flex align-items-center ms-auto flex-wrap" style="gap: 8px !important;">
                        <a href="{{ route('sale.return.create_direct') }}" class="btn btn-outline-danger btn-sm px-3 fw-bold d-inline-flex align-items-center" style="height: 32px; border-radius: 6px; font-size: .78rem;" title="Create Sale Return">
                            <i class="fas fa-undo me-1"></i> Return
                        </a>
                        <a href="#" id="btnCombinedLedger" class="btn btn-warning btn-sm px-3 fw-bold d-none align-items-center" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-link me-1"></i> Combined
                        </a>
                        <button type="button" class="btn btn-primary btn-sm px-3 fw-bold d-inline-flex align-items-center btnSearchTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-filter me-1"></i> Generate
                        </button>
                        <button type="button" class="btn btn-info text-dark btn-sm px-3 fw-bold d-inline-flex align-items-center btnDetailedLedger" style="height: 32px; border-radius: 6px; font-size: .78rem;" title="Open Item-Wise Detailed Customer Ledger">
                            <i class="fas fa-list-ul me-1"></i> Detailed Ledger
                        </button>
                        <button type="button" class="btn btn-light border btn-sm px-3 fw-bold text-secondary d-inline-flex align-items-center btnResetTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-undo me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-success btn-sm px-3 fw-bold d-inline-flex align-items-center btnDownloadPdf" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-file-pdf me-1"></i> Download PDF
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold d-inline-flex align-items-center btnPrintReport" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                    </div>
                </div>

                {{-- Bottom Section: Zone, Customer, Quick Filter --}}
                <div class="row g-2">
                    <div class="col-md-4">
                        <label for="zone_id_desk" class="sale-filter-label mb-1">Zone:</label>
                        <select name="zone_id" id="zone_id_desk" class="form-select form-select-sm select2 zoneSelect">
                            <option value="">-- All Zones --</option>
                            @foreach ($zones as $z)
                                <option value="{{ $z->id }}">{{ $z->zone }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="customer_id_desk" class="sale-filter-label mb-1">Customer:</label>
                        <select name="customer_id" id="customer_id_desk" class="form-select form-select-sm select2 customerSelect">
                            <option value="all" data-zone="" data-linked-vendor="">-- All Customers --</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" data-zone="{{ $c->zone }}" data-linked-vendor="{{ $c->linked_vendor_id ?? '' }}">{{ $c->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="quick_filter_desk" class="sale-filter-label mb-1 d-block">Quick Filter:</label>
                        <select id="quick_filter_desk" class="form-control form-control-sm quickFilterSelect" style="height: 34px !important; font-size: .78rem; border-radius: 6px !important; border: 1px solid #cbd5e1 !important; background-color: #ffffff !important;">
                            <option value="custom">Custom Range</option>
                            <option value="daily">Daily (Today)</option>
                            <option value="weekly">Weekly (This Week)</option>
                            <option value="monthly">Monthly (This Month)</option>
                            <option value="yearly">Yearly (This Year)</option>
                        </select>
                    </div>
                </div>

            </form>
        </div>
    </div>

    {{-- MOBILE FILTER HEADER CARD (d-md-none With Top Margin to Prevent Navbar Overlap) --}}
    <div class="card border-0 shadow-sm mb-3 no-print d-md-none mt-2" style="border-radius: 12px;">
        <div class="card-body p-3">
            <form id="ledgerFormMob">
                <div class="row g-2">
                    <div class="col-12 mb-1">
                        <span class="fw-bold text-dark fs-6">
                            <i class="fas fa-file-invoice-dollar text-primary me-2"></i>Customer Ledger
                        </span>
                    </div>

                    {{-- 1. Zone --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Zone</label>
                        <select name="zone_id" class="form-select form-select-sm select2 zoneSelect">
                            <option value="">-- All Zones --</option>
                            @foreach ($zones as $z)
                                <option value="{{ $z->id }}">{{ $z->zone }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 2. Customer --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Customer</label>
                        <select name="customer_id" class="form-select form-select-sm select2 customerSelect">
                            <option value="all" data-zone="">-- All Customers --</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" data-zone="{{ $c->zone }}">{{ $c->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 3. Quick Filter --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Quick Filter</label>
                        <select class="form-control form-control-sm quickFilterSelect" style="font-size: 11px; height: 34px !important; border-radius: 6px !important; border: 1px solid #cbd5e1 !important; background-color: #ffffff !important;">
                            <option value="custom">Custom Range</option>
                            <option value="daily">Daily (Today)</option>
                            <option value="weekly">Weekly (This Week)</option>
                            <option value="monthly">Monthly (This Month)</option>
                            <option value="yearly">Yearly (This Year)</option>
                        </select>
                    </div>

                    {{-- 4. Start & End Date --}}
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Start Date</label>
                        <input type="date" name="start_date" id="start_date_mob" class="form-control form-control-sm startDateInput" value="2000-01-01" style="font-size: 11px;">
                    </div>
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">End Date</label>
                        <input type="date" name="end_date" id="end_date_mob" class="form-control form-control-sm endDateInput" value="{{ date('Y-m-d') }}" style="font-size: 11px;">
                    </div>

                    {{-- 5. Full Width Generate & Detailed Ledger Buttons --}}
                    <div class="col-12 my-2 d-flex gap-2" style="gap: 8px !important;">
                        <button type="button" class="btn btn-primary flex-fill py-2 fw-bold rounded-3 shadow-sm btnSearchTrigger" style="background-color: #3b82f6; border-color: #3b82f6; font-size: 13px;">
                            <i class="fas fa-filter me-1"></i> Generate
                        </button>
                        <button type="button" class="btn btn-info text-dark flex-fill py-2 fw-bold rounded-3 shadow-sm btnDetailedLedger" style="font-size: 13px;">
                            <i class="fas fa-list-ul me-1"></i> Detailed Ledger
                        </button>
                    </div>

                    {{-- 6. Centralized Reset, PDF & Print Actions With Horizontal Gap --}}
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-center gap-2 pt-1" style="gap: 8px !important;">
                            <button type="button" class="btn btn-light border btn-sm flex-fill fw-bold text-secondary btnResetTrigger" style="font-size: 11px;">
                                <i class="fas fa-undo me-1"></i> Reset
                            </button>
                            <button type="button" class="btn btn-success btn-sm flex-fill fw-bold btnDownloadPdf" style="font-size: 11px;">
                                <i class="fas fa-file-pdf me-1"></i> PDF
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-fill fw-bold btnPrintReport" style="font-size: 11px;">
                                <i class="fas fa-print me-1"></i> Print
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- DESKTOP SUMMARY METRIC PILL BAR (d-none d-md-block) --}}
    <div class="card border-0 shadow-sm mb-2 d-none d-md-block" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Opening Balance</div>
                    <div class="stat-val text-dark" id="pillOpeningBalance">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #fef2f2; border-color: #fca5a5;">
                    <div class="stat-label text-danger">Total Debit (Dr)</div>
                    <div class="stat-val text-danger" id="pillTotalDebit">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success">Total Credit (Cr)</div>
                    <div class="stat-val text-success" id="pillTotalCredit">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #f0f9ff; border-color: #bae6fd;">
                    <div class="stat-label text-info">Net Closing Balance</div>
                    <div class="stat-val text-primary" id="pillClosingBalance">Rs 0.00</div>
                </div>

            </div>
        </div>
    </div>

    {{-- MOBILE SUMMARY METRIC GRID (2 Columns col-6 d-md-none) --}}
    <div class="row g-2 mb-3 d-md-none no-print px-1">
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-wallet text-muted me-1"></i>Opening</span>
                <div class="mob-metric-val text-dark mt-1" id="mobPillOpeningBalance">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-arrow-up text-danger me-1"></i>Debit (Dr)</span>
                <div class="mob-metric-val text-danger mt-1" id="mobPillTotalDebit">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-arrow-down text-success me-1"></i>Credit (Cr)</span>
                <div class="mob-metric-val text-success mt-1" id="mobPillTotalCredit">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-balance-scale text-primary me-1"></i>Closing</span>
                <div class="mob-metric-val text-primary mt-1" id="mobPillClosingBalance">Rs 0.00</div>
            </div>
        </div>
    </div>

    {{-- Report Content Box --}}
    <div id="loader" style="display:none; text-align:center; padding: 20px;">
        <div class="spinner-border text-primary" role="status"></div>
        <div class="small text-muted mt-2">Generating Customer Ledger Report…</div>
    </div>

    <div id="ledgerBox" style="display:none;">
        
        {{-- Report Sub-Header (Screen only) --}}
        <div class="card border-0 shadow-sm mb-2 rounded-3 bg-white no-print">
            <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-2" id="ledgerHeader">
            </div>
        </div>

        {{-- PRINT ONLY HEADER (Left: Heading & Customer Name | Right: Company Logo & Details) --}}
        <div class="print-ledger-header d-none d-print-flex">
            <div class="print-ledger-left">
                <div class="print-ledger-badge">CUSTOMER LEDGER</div>
                <h2 id="printCustomerNameTitle">ALL CUSTOMERS</h2>
                <div class="print-ledger-meta">
                    <div><span id="printCustomerNameSubtitle" style="text-transform: uppercase; font-weight: 700;">ALL CUSTOMERS</span></div>
                    <div>Date: {{ date('d-M-Y') }} &nbsp;|&nbsp; Currency: <strong>PKR</strong></div>
                    <div><strong id="printTotalDue">Total Due: PKR 0.00</strong></div>
                </div>
            </div>
            <div class="print-ledger-right">
                @if(!empty($companyLogo) && file_exists(public_path($companyLogo)))
                    <img src="{{ asset($companyLogo) }}" alt="Company Logo">
                @else
                    <div class="print-company-name">{{ \App\Models\Setting::get('company_name', 'VAHLA MILL STORE') }}</div>
                @endif
                <div class="print-company-sub">
                    <div>{{ \App\Models\Setting::get('company_address', 'SHOP NO. 91/1, OPP: FG GIRLS HIGH SCHOOL, SADDAR BAZAR HYDERABAD SINDH') }}</div>
                    <div>{{ \App\Models\Setting::get('company_phone', '+92-022-2781224 / 0300-3077299') }}</div>
                    @if(\App\Models\Setting::get('company_ntn'))
                        <div><strong>NTN:</strong> {{ \App\Models\Setting::get('company_ntn') }}</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- DESKTOP TABLE VIEW (d-none d-md-block) --}}
        <div class="card border-0 shadow-sm mb-3 rounded-3 bg-white d-none d-md-block d-print-block">
            <div class="card-body p-0">
                <div class="sale-table-wrap">
                    <table class="table table-bordered table-hover align-middle mb-0 report-table">
                        <thead>
                            <tr>
                                <th style="width: 10%;">Date</th>
                                <th style="width: 12%;">Ref / Invoice</th>
                                <th style="width: 18%;">Customer</th>
                                <th>Description</th>
                                <th style="width: 12%;">Debit (Dr)</th>
                                <th style="width: 12%;">Credit (Cr)</th>
                                <th style="width: 14%;">Balance</th>
                            </tr>
                        </thead>
                        <tbody id="ledgerBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- MOBILE CARDS CONTAINER (d-md-none) --}}
        <div class="d-md-none" id="ledgerMobileContainer">
        </div>

    </div>

</div>
@endsection

@section('js')
    <script>
        $(document).ready(function() {
            if ($('.select2').length > 0) {
                $('.select2').select2({ width: '100%' });
            }

            let allCustomers = $('.customerSelect option').clone();
            let activeCustomerName = 'All Customers';
            const companyLogoUrl = @json(!empty($companyLogo) ? asset($companyLogo) : '');

            function getExportTitle() {
                let cid = $(".customerSelect").val();
                if (cid && cid !== 'all') {
                    let selectedText = $(".customerSelect option:selected").first().text().trim();
                    return 'Customer Ledger - ' + (selectedText || activeCustomerName);
                }
                return 'All Customers';
            }

            function getCurrentFilterParams() {
                return $.param({
                    zone_id: $(".zoneSelect").val() || '',
                    customer_id: $(".customerSelect").val() || 'all',
                    start_date: $(".startDateInput").val() || '2000-01-01',
                    end_date: $(".endDateInput").val() || '{{ date("Y-m-d") }}'
                });
            }

            // Sync Inputs between Desktop & Mobile
            $('.startDateInput').on('change', function() { $('.startDateInput').val($(this).val()); });
            $('.endDateInput').on('change', function() { $('.endDateInput').val($(this).val()); });
            $('.zoneSelect').on('change', function() {
                let selectedZone = $(this).val();
                $('.zoneSelect').val(selectedZone);

                $('.customerSelect').empty();
                allCustomers.each(function() {
                    let optionZone = $(this).attr('data-zone');
                    if ($(this).val() === 'all' || selectedZone === "" || optionZone == selectedZone) {
                        $('.customerSelect').append($(this).clone());
                    }
                });
                $('.customerSelect').val('all').trigger('change.select2');
            });
            $('.customerSelect').on('change', function() { 
                $('.customerSelect').val($(this).val()); 
                
                // Toggle Combined Ledger Button
                let selectedOption = $(this).find('option:selected');
                let linkedVendor = selectedOption.attr('data-linked-vendor');
                if (linkedVendor && linkedVendor.trim() !== '') {
                    $('#btnCombinedLedger').removeClass('d-none').addClass('d-inline-flex');
                    let customerId = $(this).val();
                    let routeUrl = "{{ route('customers.combined_ledger') }}?customer_id=" + customerId;
                    $('#btnCombinedLedger').attr('href', routeUrl);
                } else {
                    $('#btnCombinedLedger').removeClass('d-inline-flex').addClass('d-none');
                    $('#btnCombinedLedger').attr('href', '#');
                }
            });
            $('.quickFilterSelect').on('change', function() {
                let val = $(this).val();
                $('.quickFilterSelect').val(val);
                let today = new Date();
                let start = new Date();
                let end = new Date();

                if (val === 'daily') {
                } else if (val === 'weekly') {
                    let day = today.getDay();
                    let diff = today.getDate() - day + (day === 0 ? -6 : 1);
                    start.setDate(diff);
                } else if (val === 'monthly') {
                    start.setDate(1);
                } else if (val === 'yearly') {
                    start.setMonth(0, 1);
                } else if (val === 'custom') {
                    return;
                }

                let formatDate = (d) => {
                    let m = '' + (d.getMonth() + 1), day = '' + d.getDate(), y = d.getFullYear();
                    if (m.length < 2) m = '0' + m;
                    if (day.length < 2) day = '0' + day;
                    return [y, m, day].join('-');
                };

                $('.startDateInput').val(formatDate(start));
                $('.endDateInput').val(formatDate(end));
                loadLedger();
            });

            // Session Storage for Sticky Filters
            const storageKey = 'customerLedgerReportFilters';
            let isReset = window.location.search.includes('reset=1');
            
            if (isReset) {
                sessionStorage.removeItem(storageKey);
                window.history.replaceState({}, document.title, window.location.pathname);
            } else {
                let savedStr = sessionStorage.getItem(storageKey);
                if (savedStr) {
                    let saved = JSON.parse(savedStr);
                    if (saved.zone_id) $(".zoneSelect").val(saved.zone_id).trigger('change');
                    if (saved.customer_id) $(".customerSelect").val(saved.customer_id).trigger('change');
                    if (saved.start_date) $(".startDateInput").val(saved.start_date);
                    if (saved.end_date) $(".endDateInput").val(saved.end_date);
                    if (saved.quick_filter) $(".quickFilterSelect").val(saved.quick_filter);
                }
            }

            // Auto-load ledger on page load
            loadLedger();

            $(document).on('click', '.btnSearchTrigger', function() {
                loadLedger();
            });

            $(document).on('click', '.btnDetailedLedger', function() {
                window.location.href = "{{ route('report.customer.detailed_ledger') }}?" + getCurrentFilterParams();
            });

            $(document).on('click', '.btnDownloadPdf', function() {
                window.location.href = "{{ route('report.customer.ledger.pdf') }}?" + getCurrentFilterParams();
            });

            $('.btnResetTrigger').on('click', function() {
                window.location.href = window.location.pathname + '?reset=1';
            });

            $('.btnPrintReport').on('click', function() {
                let origTitle = document.title;
                document.title = getExportTitle();
                window.print();
                setTimeout(() => { document.title = origTitle; }, 1000);
            });

            function loadLedger() {
                let zid = $(".zoneSelect").val();
                let cid = $(".customerSelect").val();
                let start = $(".startDateInput").val() || '2000-01-01';
                let end = $(".endDateInput").val() || '{{ date("Y-m-d") }}';
                let quick = $(".quickFilterSelect").val() || 'custom';

                // Save to session storage
                sessionStorage.setItem(storageKey, JSON.stringify({
                    zone_id: zid,
                    customer_id: cid,
                    start_date: start,
                    end_date: end,
                    quick_filter: quick
                }));

                $("#loader").show();
                $("#ledgerBox").hide();

                $.get("{{ route('report.customer.ledger.fetch') }}", {
                    zone_id: zid,
                    customer_id: cid || 'all',
                    start_date: start,
                    end_date: end
                }, function(res) {
                    $("#loader").hide();
                    $("#ledgerBox").show();

                    let displayStart = formatDisplayDate(start);
                    let displayEnd = formatDisplayDate(end);

                    activeCustomerName = (res.customer && res.customer.customer_name) ? res.customer.customer_name : 'All Customers';
                    document.title = getExportTitle();

                    // Build Header (Left: Heading & Customer | Right: Company Logo)
                    let safeCustName = $('<span>').text(res.customer.customer_name || 'All Customers').html();
                    let rightLogoHtml = companyLogoUrl
                        ? `<img src="${companyLogoUrl}" alt="Company Logo" style="max-height: 44px; width: auto; object-fit: contain;">`
                        : `<span class="badge p-2 shadow-sm font-monospace" style="background:#3b82f6; color:#fff;">Statement of Account</span>`;

                    $("#ledgerHeader").html(`
                        <div>
                            <span class="badge mb-1 font-monospace" style="background:#3b82f6; color:#fff;">Statement of Account</span>
                            <h5 class="fw-bold mb-1" style="color:#1e40af;">${safeCustName}</h5>
                            <small style="color:#1e3a8a;">Period: <strong>${displayStart}</strong> to <strong>${displayEnd}</strong></small>
                        </div>
                        <div class="text-end">
                            ${rightLogoHtml}
                        </div>
                    `);

                    let totalDebit = 0;
                    let totalCredit = 0;
                    let lastBalance = parseFloat(res.opening_balance);

                    // Update Top Metrics (Desktop & Mobile)
                    let formattedOpening = 'Rs ' + lastBalance.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    $('#pillOpeningBalance, #mobPillOpeningBalance').text(formattedOpening);
                    
                    // Populate Print Header
                    let custNameTitle = res.customer.customer_name === 'all' || !res.customer.customer_name ? 'ALL CUSTOMERS' : res.customer.customer_name;
                    $("#printCustomerNameTitle").text(custNameTitle);
                    $("#printCustomerNameSubtitle").text('Period: ' + displayStart + ' to ' + displayEnd);

                    // Desktop Opening Row
                    let html = `
                        <tr class="bg-light fw-bold">
                            <td class="text-center">-</td>
                            <td class="text-center">-</td>
                            <td class="text-center">-</td>
                            <td class="text-start">Opening Balance (B/F)</td>
                            <td class="text-end">-</td>
                            <td class="text-end">-</td>
                            <td class="text-end text-dark">
                                Rs ${lastBalance.toLocaleString(undefined, {minimumFractionDigits: 2})} 
                            </td>
                        </tr>
                    `;

                    let mobHtml = `
                        <div class="mob-card p-2.5 p-2 mb-2 bg-light">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="text-dark" style="font-size: 12.5px;">Opening Balance (B/F)</strong>
                                <strong class="text-dark" style="font-size: 13px;">Rs ${lastBalance.toLocaleString(undefined, {minimumFractionDigits: 2})}</strong>
                            </div>
                        </div>
                    `;

                    res.transactions.forEach((t, i) => {
                        let debit = t.debit && t.debit > 0 ? parseFloat(t.debit) : 0;
                        let credit = t.credit && t.credit > 0 ? parseFloat(t.credit) : 0;
                        totalDebit += debit;
                        totalCredit += credit;
                        lastBalance = parseFloat(t.balance);

                        let balLabel = lastBalance >= 0 ? 'Dr' : 'Cr';
                        let balClass = lastBalance >= 0 ? 'balance-positive' : 'balance-negative';
                        let custName = t.customer_name || '-';

                        // Desktop Row
                        html += `
                            <tr>
                                <td class="text-center small text-nowrap">${t.date}</td>
                                <td class="text-center"><span class="badge bg-light text-primary border font-monospace">${t.invoice ?? '-'}</span></td>
                                <td class="fw-bold text-dark">${custName}</td>
                                <td class="text-start">${t.description}</td>
                                <td class="text-end text-danger fw-semibold">${debit > 0 ? 'Rs ' + debit.toLocaleString(undefined, {minimumFractionDigits: 2}) : '-'}</td>
                                <td class="text-end text-success fw-semibold">${credit > 0 ? 'Rs ' + credit.toLocaleString(undefined, {minimumFractionDigits: 2}) : '-'}</td>
                                <td class="text-end fw-bold ${balClass}">
                                    Rs ${Math.abs(lastBalance).toLocaleString(undefined, {minimumFractionDigits: 2})} 
                                    <small class="text-muted" style="font-size:0.75em">${balLabel}</small>
                                </td>
                            </tr>
                        `;

                        // Mobile Card
                        mobHtml += `
                            <div class="mob-card p-2.5 p-2 mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge bg-light text-primary border font-monospace">${t.invoice ?? 'REF'}</span>
                                    <small class="text-muted" style="font-size: 10.5px;">${t.date}</small>
                                </div>
                                <div class="mb-1">
                                    <strong class="text-dark d-block" style="font-size: 12.5px;">${custName}</strong>
                                    <small class="text-muted d-block" style="font-size: 11px;">${t.description}</small>
                                </div>
                                <div class="border-top pt-2 mt-1">
                                    <div class="row g-1 text-center" style="font-size: 11px;">
                                        <div class="col-4 border-end">
                                            <span class="text-muted d-block" style="font-size: 10px;">Debit (Dr)</span>
                                            <strong class="text-danger">${debit > 0 ? 'Rs ' + debit.toLocaleString(undefined, {minimumFractionDigits: 2}) : '-'}</strong>
                                        </div>
                                        <div class="col-4 border-end">
                                            <span class="text-muted d-block" style="font-size: 10px;">Credit (Cr)</span>
                                            <strong class="text-success">${credit > 0 ? 'Rs ' + credit.toLocaleString(undefined, {minimumFractionDigits: 2}) : '-'}</strong>
                                        </div>
                                        <div class="col-4">
                                            <span class="text-muted d-block" style="font-size: 10px;">Balance</span>
                                            <strong class="${balClass}">Rs ${Math.abs(lastBalance).toLocaleString(undefined, {minimumFractionDigits: 2})} <small>${balLabel}</small></strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    });

                    // Totals Row
                    html += `
                        <tr class="fw-bold bg-light">
                            <td colspan="4" class="text-end text-dark">Totals:</td>
                            <td class="text-end text-danger">Rs ${totalDebit.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                            <td class="text-end text-success">Rs ${totalCredit.toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                            <td class="text-end ${lastBalance >= 0 ? 'balance-positive' : 'balance-negative'}">Rs ${Math.abs(lastBalance).toLocaleString(undefined, {minimumFractionDigits: 2})} ${lastBalance >= 0 ? 'Dr' : 'Cr'}</td>
                        </tr>
                    `;

                    $("#ledgerBody").html(html);
                    $("#ledgerMobileContainer").html(mobHtml);

                    // Update Top Summary Pills (Desktop & Mobile)
                    let formattedDebit   = 'Rs ' + totalDebit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    let formattedCredit  = 'Rs ' + totalCredit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    let formattedClosing = 'Rs ' + Math.abs(lastBalance).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ' + (lastBalance >= 0 ? 'Dr' : 'Cr');

                    $('#pillTotalDebit, #mobPillTotalDebit').text(formattedDebit);
                    $('#pillTotalCredit, #mobPillTotalCredit').text(formattedCredit);
                    $('#pillClosingBalance, #mobPillClosingBalance').text(formattedClosing);
                    
                    // Update print total due
                    $('#printTotalDue').text('Total Due: PKR ' + Math.abs(lastBalance).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                }).fail(function() {
                    $("#loader").hide();
                    alert("Error loading report data.");
                });
            }

            function formatDisplayDate(dateStr) {
                if (!dateStr) return '-';
                let d = new Date(dateStr);
                let months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                return d.getDate().toString().padStart(2, '0') + '-' + months[d.getMonth()] + '-' + d.getFullYear();
            }
        });
    </script>
@endsection
