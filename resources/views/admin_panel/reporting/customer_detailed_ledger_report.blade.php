@extends('admin_panel.layout.app')

@section('content')
<style>
    :root {
        --pad-blue: #1e40af;
        --pad-light-blue: #e0f2fe;
        --pad-border: #3b82f6;
        --pad-text: #1e3a8a;
        --pad-header-bg: #374151;
    }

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

    .mob-card {
        border-radius: 12px;
        border: 1px solid #bfdbfe;
        background: #ffffff;
    }
    .mob-metric-card {
        border-radius: 10px;
        border: 1px solid #bfdbfe;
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

    .sale-table-wrap {
        height: calc(100vh - 265px);
        max-height: calc(100vh - 265px);
        min-height: 380px;
        overflow-y: auto;
        border: 1px solid var(--pad-border);
        border-radius: 8px;
        background: #ffffff;
    }
    .report-table {
        font-size: .78rem;
        margin-bottom: 0;
        border-color: var(--pad-border);
    }
    .report-table thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: var(--pad-header-bg) !important;
        color: #ffffff !important;
        font-size: .75rem;
        font-weight: 700;
        padding: 9px 10px;
        border: 1px solid var(--pad-border) !important;
        white-space: nowrap;
        text-transform: uppercase;
    }
    .report-table tbody td {
        border: 1px solid var(--pad-border) !important;
        color: #000000;
        vertical-align: top;
    }
    .report-table tbody tr:nth-child(even) {
        background-color: rgba(224, 242, 254, 0.4);
    }

    .product-bullets {
        margin: 4px 0 0 0;
        padding-left: 16px;
        font-size: .75rem;
        color: #1e293b;
        line-height: 1.45;
    }
    .product-bullets li {
        margin-bottom: 2px;
        font-weight: 500;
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
        @page { size: A4 portrait; margin: 0; }
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            background: #ffffff !important;
            font-size: 10.5px;
            color: var(--pad-text) !important;
            padding: 10mm 10mm !important;
        }
        .no-print, header, .sidebar, .navbar, .rt_nav_header, footer, .sale-report-container > .card.no-print { display: none !important; }
        .app-page-body { padding-top: 0 !important; margin-top: 0 !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto !important; margin-top: 0 !important; }
        .d-md-none { display: none !important; }
        .d-md-block { display: block !important; }

        .sale-table-wrap { height: auto !important; max-height: none !important; overflow: visible !important; border: none !important; }
        .report-table { width: 100% !important; border-collapse: collapse !important; border: 1.2px solid #3b82f6 !important; }
        .report-table thead th {
            position: static !important;
            background-color: #374151 !important;
            color: #ffffff !important;
            border: 1px solid #3b82f6 !important;
            text-align: center !important;
            font-size: 10px !important;
            padding: 6px 5px !important;
        }
        .report-table tbody td {
            border: 1px solid #3b82f6 !important;
            padding: 5px 6px !important;
            color: #000000 !important;
        }
        .report-table tbody tr:nth-child(even) {
            background-color: rgba(224, 242, 254, 0.45) !important;
        }
        .badge { border: none !important; color: #1e3a8a !important; padding: 0 !important; font-weight: bold !important; background: transparent !important; box-shadow: none !important; }
        .print-ledger-header {
            display: flex !important;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #3b82f6;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .print-header-left {
            width: 56%;
            text-align: left;
            color: #1e3a8a;
        }
        .print-badge {
            display: inline-block;
            background-color: #3b82f6 !important;
            color: #ffffff !important;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 1.2px;
            padding: 3px 12px;
            border-radius: 2px;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .print-customer-name {
            font-size: 18px;
            font-weight: 900;
            color: #1e40af !important;
            text-transform: uppercase;
            margin: 2px 0 4px 0;
        }
        .print-header-meta {
            font-size: 10px;
            color: #1e3a8a !important;
            line-height: 1.45;
        }
        .print-header-right {
            width: 42%;
            text-align: right;
            color: #1e3a8a;
        }
        .print-header-right img {
            max-height: 55px;
            width: auto;
            object-fit: contain;
            margin-bottom: 4px;
        }
        .print-company-info {
            font-size: 9px;
            line-height: 1.4;
            color: #1e3a8a !important;
        }
        #ledgerHeader, .summary-pill-bar, .card:not(.d-print-block) { display: none !important; box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
    }
</style>

<div class="sale-report-container">

    {{-- DESKTOP FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <form id="detailedLedgerFormDesk">

                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-2 pb-2 border-bottom">
                    <div class="d-flex align-items-center me-3">
                        <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                            <i class="fas fa-list-ul text-primary me-2"></i>Customer Detailed Ledger
                        </span>
                    </div>

                    <div class="d-flex align-items-center me-auto flex-wrap" style="gap: 16px !important;">
                        <div class="d-flex align-items-center gap-1">
                            <label for="start_date_desk" class="sale-filter-label mb-0 ms-1 me-1">Start:</label>
                            <input type="date" name="start_date" id="start_date_desk" class="form-control form-control-sm fw-bold startDateInput" value="{{ $startDate }}" style="height: 32px; width: 135px; font-size: .78rem; border-radius: 6px;">
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <label for="end_date_desk" class="sale-filter-label mb-0 ms-2 me-1">End:</label>
                            <input type="date" name="end_date" id="end_date_desk" class="form-control form-control-sm fw-bold endDateInput" value="{{ $endDate }}" style="height: 32px; width: 135px; font-size: .78rem; border-radius: 6px;">
                        </div>
                    </div>

                    <div class="d-flex align-items-center ms-auto flex-wrap" style="gap: 8px !important;">
                        <a href="{{ route('report.customer.ledger') }}" class="btn btn-outline-dark btn-sm px-3 fw-bold d-inline-flex align-items-center" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-arrow-left me-1"></i> Summary Ledger
                        </a>
                        <button type="button" class="btn btn-primary btn-sm px-3 fw-bold d-inline-flex align-items-center btnSearchTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-search me-1"></i> Search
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

                <div class="row g-2">
                    <div class="col-md-4">
                        <label for="zone_id_desk" class="sale-filter-label mb-1">Zone:</label>
                        <select name="zone_id" id="zone_id_desk" class="form-select form-select-sm select2 zoneSelect">
                            <option value="">-- All Zones --</option>
                            @foreach ($zones as $z)
                                <option value="{{ $z->id }}" {{ (string)$selectedZoneId === (string)$z->id ? 'selected' : '' }}>{{ $z->zone }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="customer_id_desk" class="sale-filter-label mb-1">Customer:</label>
                        <select name="customer_id" id="customer_id_desk" class="form-select form-select-sm select2 customerSelect">
                            <option value="all" data-zone="">-- All Customers --</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" data-zone="{{ $c->zone }}" {{ (string)$selectedCustomerId === (string)$c->id ? 'selected' : '' }}>{{ $c->customer_name }}</option>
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

    {{-- MOBILE FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-3 no-print d-md-none mt-2" style="border-radius: 12px;">
        <div class="card-body p-3">
            <form id="detailedLedgerFormMob">
                <div class="row g-2">
                    <div class="col-12 d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-dark fs-6">
                            <i class="fas fa-list-ul text-primary me-2"></i>Detailed Ledger
                        </span>
                        <a href="{{ route('report.customer.ledger') }}" class="btn btn-outline-dark btn-sm fw-bold" style="font-size: 11px;">
                            <i class="fas fa-arrow-left me-1"></i> Back
                        </a>
                    </div>

                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Zone</label>
                        <select name="zone_id" class="form-select form-select-sm select2 zoneSelect">
                            <option value="">-- All Zones --</option>
                            @foreach ($zones as $z)
                                <option value="{{ $z->id }}" {{ (string)$selectedZoneId === (string)$z->id ? 'selected' : '' }}>{{ $z->zone }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Customer</label>
                        <select name="customer_id" class="form-select form-select-sm select2 customerSelect">
                            <option value="all" data-zone="">-- All Customers --</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" data-zone="{{ $c->zone }}" {{ (string)$selectedCustomerId === (string)$c->id ? 'selected' : '' }}>{{ $c->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>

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

                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Start Date</label>
                        <input type="date" name="start_date" id="start_date_mob" class="form-control form-control-sm startDateInput" value="{{ $startDate }}" style="font-size: 11px;">
                    </div>
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">End Date</label>
                        <input type="date" name="end_date" id="end_date_mob" class="form-control form-control-sm endDateInput" value="{{ $endDate }}" style="font-size: 11px;">
                    </div>

                    <div class="col-12 my-2">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold rounded-3 shadow-sm btnSearchTrigger" style="font-size: 13px;">
                            <i class="fas fa-search me-1"></i> Search Detailed Ledger
                        </button>
                    </div>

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

    {{-- DESKTOP SUMMARY PILL BAR --}}
    <div class="card border-0 shadow-sm mb-2 d-none d-md-block" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Opening Balance</div>
                    <div class="stat-val text-dark" id="pillOpeningBalance">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #fef2f2; border-color: #fca5a5;">
                    <div class="stat-label text-danger">Total Debit (Dr / Sale)</div>
                    <div class="stat-val text-danger" id="pillTotalDebit">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success">Total Credit (Cr / Recv)</div>
                    <div class="stat-val text-success" id="pillTotalCredit">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #e0f2fe; border-color: #3b82f6;">
                    <div class="stat-label" style="color: #1e40af;">Overall Closing Balance</div>
                    <div class="stat-val" style="color: #1e3a8a;" id="pillClosingBalance">Rs 0.00</div>
                </div>
            </div>
        </div>
    </div>

    {{-- MOBILE SUMMARY GRID --}}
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
                <span class="mob-metric-label"><i class="fas fa-balance-scale text-primary me-1"></i>Overall Bal</span>
                <div class="mob-metric-val text-primary mt-1" id="mobPillClosingBalance">Rs 0.00</div>
            </div>
        </div>
    </div>

    <div id="loader" style="display:none; text-align:center; padding: 20px;">
        <div class="spinner-border text-primary" role="status"></div>
        <div class="small text-muted mt-2">Generating Detailed Customer Ledger…</div>
    </div>

    <div id="ledgerBox" style="display:none;">

        {{-- Screen Customer + Logo Header --}}
        <div class="card border-0 shadow-sm mb-2 rounded-3 bg-white no-print">
            <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-2" id="ledgerHeader">
            </div>
        </div>

        {{-- PRINT HEADER (Left: Customer Name & Heading | Right: Company Logo & Details) --}}
        <div class="print-ledger-header d-none d-print-flex">
            <div class="print-header-left">
                <div class="print-badge">DETAILED CUSTOMER LEDGER</div>
                <div class="print-customer-name" id="printCustomerNameTitle">ALL CUSTOMERS</div>
                <div class="print-header-meta">
                    <span id="printCustomerDetailsLine"></span>
                    <span id="printPeriodSubtitle">Period: -</span> &nbsp;|&nbsp; Currency: <strong>PKR</strong><br>
                    <strong id="printTotalDue">Overall Balance: PKR 0.00</strong>
                </div>
            </div>
            <div class="print-header-right">
                @if(!empty($companyLogo) && file_exists(public_path($companyLogo)))
                    <img src="{{ asset($companyLogo) }}" alt="Company Logo">
                @else
                    <div style="font-size: 18px; font-weight: 900; color: #1e40af;">{{ \App\Models\Setting::get('company_name', 'VAHLA MILL STORE') }}</div>
                @endif
                <div class="print-company-info">
                    <div>{{ \App\Models\Setting::get('company_address', 'SHOP NO. 91/1, OPP: FG GIRLS HIGH SCHOOL, SADDAR BAZAR HYDERABAD SINDH') }}</div>
                    <div>{{ \App\Models\Setting::get('company_phone', '+92-022-2781224 / 0300-3077299') }}</div>
                    @if(\App\Models\Setting::get('company_ntn'))
                        <div><strong>NTN:</strong> {{ \App\Models\Setting::get('company_ntn') }}</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- DESKTOP TABLE VIEW --}}
        <div class="card border-0 shadow-sm mb-3 rounded-3 bg-white d-none d-md-block d-print-block">
            <div class="card-body p-0">
                <div class="sale-table-wrap">
                    <table class="table table-bordered table-hover align-top mb-0 report-table">
                        <thead>
                            <tr>
                                <th style="width: 10%;">Date</th>
                                <th style="width: 11%;">Ref / Invoice</th>
                                <th style="width: 15%;" class="custColHeader">Customer</th>
                                <th>Products / Particulars</th>
                                <th style="width: 11%;" class="text-end">Debit (Dr)</th>
                                <th style="width: 11%;" class="text-end">Credit (Cr)</th>
                                <th style="width: 13%;" class="text-end">Overall Balance</th>
                            </tr>
                        </thead>
                        <tbody id="ledgerBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- MOBILE CARDS CONTAINER --}}
        <div class="d-md-none" id="ledgerMobileContainer"></div>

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
        let companyLogoUrl = "{{ !empty($companyLogo) ? asset($companyLogo) : '' }}";

        function escapeHtml(text) {
            if (text === null || text === undefined) return '';
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatMoney(num) {
            return parseFloat(num || 0).toLocaleString(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function getExportTitle() {
            let cid = $(".customerSelect").val();
            if (cid && cid !== 'all') {
                let selectedText = $(".customerSelect option:selected").first().text().trim();
                return 'Customer Ledger - ' + (selectedText || activeCustomerName);
            }
            return 'All Customers';
        }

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
            loadDetailedLedger();
        });

        loadDetailedLedger();

        $(document).on('click', '.btnSearchTrigger', function() {
            loadDetailedLedger();
        });

        $('.btnResetTrigger').on('click', function() {
            window.location.href = "{{ route('report.customer.detailed_ledger') }}";
        });

        $('.btnDownloadPdf').on('click', function() {
            let params = $.param({
                zone_id: $(".zoneSelect").val() || '',
                customer_id: $(".customerSelect").val() || 'all',
                start_date: $(".startDateInput").val() || '2000-01-01',
                end_date: $(".endDateInput").val() || '{{ date("Y-m-d") }}'
            });
            window.location.href = "{{ route('report.customer.detailed_ledger.pdf') }}?" + params;
        });

        $('.btnPrintReport').on('click', function() {
            let origTitle = document.title;
            document.title = getExportTitle();
            window.print();
            setTimeout(() => { document.title = origTitle; }, 1000);
        });

        function buildProductPointsHtml(t) {
            let names = Array.isArray(t.product_names) ? t.product_names : [];
            if (names.length === 0 && Array.isArray(t.items) && t.items.length > 0) {
                names = t.items.map(it => it.product_name_only || it.name).filter(Boolean);
            }

            let titleText = t.description || '';
            let html = `<div class="fw-semibold" style="color:#1e3a8a;">${escapeHtml(titleText)}</div>`;

            if (names.length > 0) {
                html += `<ul class="product-bullets">`;
                names.forEach((pName) => {
                    html += `<li>${escapeHtml(pName)}</li>`;
                });
                html += `</ul>`;
            }

            return html;
        }

        function loadDetailedLedger() {
            let zid = $(".zoneSelect").val();
            let cid = $(".customerSelect").val() || 'all';
            let start = $(".startDateInput").val() || '2000-01-01';
            let end = $(".endDateInput").val() || '{{ date("Y-m-d") }}';

            $("#loader").show();
            $("#ledgerBox").hide();

            $.get("{{ route('report.customer.detailed_ledger.fetch') }}", {
                zone_id: zid,
                customer_id: cid,
                start_date: start,
                end_date: end
            }, function(res) {
                $("#loader").hide();
                $("#ledgerBox").show();

                activeCustomerName = (res.customer && res.customer.customer_name) ? res.customer.customer_name : 'All Customers';
                document.title = getExportTitle();

                let displayStart = formatDisplayDate(start);
                let displayEnd = formatDisplayDate(end);

                let contactParts = [];
                if (res.zone_name) contactParts.push('Zone: ' + escapeHtml(res.zone_name));
                if (res.customer && res.customer.mobile) contactParts.push('Mobile: ' + escapeHtml(res.customer.mobile));
                if (res.customer && res.customer.address) contactParts.push('Address: ' + escapeHtml(res.customer.address));

                let rightLogoHtml = companyLogoUrl
                    ? `<img src="${companyLogoUrl}" alt="Company Logo" style="max-height: 44px; width: auto; object-fit: contain;">`
                    : `<span class="badge p-2 shadow-sm font-monospace" style="background:#3b82f6; color:#fff;">Detailed Customer Ledger</span>`;

                $("#ledgerHeader").html(`
                    <div>
                        <span class="badge mb-1 font-monospace" style="background:#3b82f6; color:#fff;">Detailed Customer Ledger</span>
                        <h5 class="fw-bold mb-1" style="color:#1e40af;"><i class="fas fa-user-circle me-1"></i> ${escapeHtml(activeCustomerName)}</h5>
                        <div class="small" style="color:#1e3a8a;">
                            Period: <strong>${displayStart}</strong> to <strong>${displayEnd}</strong>
                            ${contactParts.length > 0 ? ' &nbsp;|&nbsp; ' + contactParts.join(' &nbsp;|&nbsp; ') : ''}
                        </div>
                    </div>
                    <div class="text-end">
                        ${rightLogoHtml}
                    </div>
                `);

                let totalDebit = 0;
                let totalCredit = 0;
                let lastBalance = parseFloat(res.opening_balance || 0);

                $('#pillOpeningBalance, #mobPillOpeningBalance').text('Rs ' + formatMoney(lastBalance));

                let custTitleUpper = (!res.customer || res.is_all_customers) ? 'ALL CUSTOMERS' : res.customer.customer_name;
                $("#printCustomerNameTitle").text(custTitleUpper);
                $("#printCustomerDetailsLine").html(contactParts.length > 0 ? contactParts.join(' | ') + '<br>' : '');
                $("#printPeriodSubtitle").text(`Period: ${displayStart} to ${displayEnd}`);

                let html = `
                    <tr class="fw-bold" style="background-color: #e0f2fe;">
                        <td class="text-center">-</td>
                        <td class="text-center">-</td>
                        <td class="text-center">-</td>
                        <td class="text-start">Opening Balance (B/F)</td>
                        <td class="text-end">-</td>
                        <td class="text-end">-</td>
                        <td class="text-end text-dark text-nowrap">Rs ${formatMoney(lastBalance)}</td>
                    </tr>
                `;

                let mobHtml = `
                    <div class="mob-card p-2 mb-2" style="background-color: #e0f2fe;">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="text-dark" style="font-size: 12.5px;">Opening Balance (B/F)</strong>
                            <strong class="text-dark" style="font-size: 13px;">Rs ${formatMoney(lastBalance)}</strong>
                        </div>
                    </div>
                `;

                (res.transactions || []).forEach((t) => {
                    let debit = t.debit && t.debit > 0 ? parseFloat(t.debit) : 0;
                    let credit = t.credit && t.credit > 0 ? parseFloat(t.credit) : 0;
                    totalDebit += debit;
                    totalCredit += credit;
                    lastBalance = parseFloat(t.balance || 0);

                    let balLabel = lastBalance >= 0 ? 'Dr' : 'Cr';
                    let balClass = lastBalance >= 0 ? 'balance-positive' : 'balance-negative';
                    let rowCustName = t.customer_name || (res.is_all_customers ? '-' : activeCustomerName);
                    let timeLine = (t.sale_meta && t.sale_meta.sale_time)
                        ? `<div class="text-muted" style="font-size:0.68rem;">${escapeHtml(t.sale_meta.sale_time)}</div>`
                        : '';

                    html += `
                        <tr>
                            <td class="text-center small text-nowrap">${escapeHtml(t.date)}${timeLine}</td>
                            <td class="text-center"><span class="badge bg-light text-primary border font-monospace">${escapeHtml(t.invoice || '-')}</span></td>
                            <td class="fw-bold" style="color:#1e3a8a;">${escapeHtml(rowCustName)}</td>
                            <td class="text-start">${buildProductPointsHtml(t)}</td>
                            <td class="text-end text-danger fw-semibold text-nowrap">${debit > 0 ? 'Rs ' + formatMoney(debit) : '-'}</td>
                            <td class="text-end text-success fw-semibold text-nowrap">${credit > 0 ? 'Rs ' + formatMoney(credit) : '-'}</td>
                            <td class="text-end fw-bold text-nowrap ${balClass}">
                                Rs ${formatMoney(Math.abs(lastBalance))}
                                <small class="text-muted" style="font-size:0.75em">${balLabel}</small>
                            </td>
                        </tr>
                    `;

                    mobHtml += `
                        <div class="mob-card p-2 mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge bg-light text-primary border font-monospace">${escapeHtml(t.invoice || 'REF')}</span>
                                <small class="text-muted" style="font-size: 10.5px;">${escapeHtml(t.date)}${(t.sale_meta && t.sale_meta.sale_time) ? ' ' + escapeHtml(t.sale_meta.sale_time) : ''}</small>
                            </div>
                            <div class="mb-1">
                                <strong class="d-block" style="font-size: 12.5px; color:#1e3a8a;">${escapeHtml(rowCustName)}</strong>
                                <div class="mt-1">${buildProductPointsHtml(t)}</div>
                            </div>
                            <div class="border-top pt-2 mt-2">
                                <div class="row g-1 text-center" style="font-size: 11px;">
                                    <div class="col-4 border-end">
                                        <span class="text-muted d-block" style="font-size: 10px;">Debit (Dr)</span>
                                        <strong class="text-danger">${debit > 0 ? 'Rs ' + formatMoney(debit) : '-'}</strong>
                                    </div>
                                    <div class="col-4 border-end">
                                        <span class="text-muted d-block" style="font-size: 10px;">Credit (Cr)</span>
                                        <strong class="text-success">${credit > 0 ? 'Rs ' + formatMoney(credit) : '-'}</strong>
                                    </div>
                                    <div class="col-4">
                                        <span class="text-muted d-block" style="font-size: 10px;">Overall Bal</span>
                                        <strong class="${balClass}">Rs ${formatMoney(Math.abs(lastBalance))} <small>${balLabel}</small></strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                });

                html += `
                    <tr class="fw-bold" style="background-color: #e0f2fe;">
                        <td colspan="4" class="text-end" style="color:#1e3a8a;">Overall Totals &amp; Closing Balance:</td>
                        <td class="text-end text-danger text-nowrap">Rs ${formatMoney(totalDebit)}</td>
                        <td class="text-end text-success text-nowrap">Rs ${formatMoney(totalCredit)}</td>
                        <td class="text-end text-nowrap ${lastBalance >= 0 ? 'balance-positive' : 'balance-negative'}">Rs ${formatMoney(Math.abs(lastBalance))} ${lastBalance >= 0 ? 'Dr' : 'Cr'}</td>
                    </tr>
                `;

                $("#ledgerBody").html(html);
                $("#ledgerMobileContainer").html(mobHtml);

                $('#pillTotalDebit, #mobPillTotalDebit').text('Rs ' + formatMoney(totalDebit));
                $('#pillTotalCredit, #mobPillTotalCredit').text('Rs ' + formatMoney(totalCredit));
                $('#pillClosingBalance, #mobPillClosingBalance').text('Rs ' + formatMoney(Math.abs(lastBalance)) + ' ' + (lastBalance >= 0 ? 'Dr' : 'Cr'));
                $('#printTotalDue').text('Overall Balance: PKR ' + formatMoney(Math.abs(lastBalance)) + ' ' + (lastBalance >= 0 ? 'Dr' : 'Cr'));
            }).fail(function() {
                $("#loader").hide();
                alert("Error loading detailed ledger data.");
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
