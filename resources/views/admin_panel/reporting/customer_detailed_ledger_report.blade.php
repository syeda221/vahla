@extends('admin_panel.layout.app')

@section('content')
<style>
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

    .sale-table-wrap {
        height: calc(100vh - 265px);
        max-height: calc(100vh - 265px);
        min-height: 380px;
        overflow-y: auto;
        border: 1px solid #cbd5e1;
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
        background-color: #1e293b !important;
        color: #ffffff !important;
        font-size: .75rem;
        font-weight: 700;
        padding: 9px 10px;
        border-bottom: 2px solid #334155;
        white-space: nowrap;
    }

    .detail-items-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 6px;
        font-size: .72rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
    }
    .detail-items-table th {
        background: #e2e8f0;
        color: #1e293b;
        font-weight: 700;
        padding: 4px 6px;
        border: 1px solid #cbd5e1;
        font-size: .68rem;
        text-transform: uppercase;
    }
    .detail-items-table td {
        padding: 4px 6px;
        border: 1px solid #e2e8f0;
        color: #334155;
        vertical-align: middle;
    }
    .detail-meta-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 5px;
        font-size: .70rem;
    }
    .detail-meta-tag {
        background: #eef2ff;
        color: #3730a3;
        border: 1px solid #c7d2fe;
        border-radius: 4px;
        padding: 1px 6px;
        font-weight: 600;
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
        body { background: #ffffff !important; font-size: 11px; color: #000; padding: 12mm 10mm !important; }
        .no-print, header, .sidebar, .navbar, .rt_nav_header, footer, .sale-report-container > .card.no-print { display: none !important; }
        .app-page-body { padding-top: 0 !important; margin-top: 0 !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto !important; margin-top: 0 !important; }
        .d-md-none { display: none !important; }
        .d-md-block { display: block !important; }
        .sale-table-wrap { height: auto !important; max-height: none !important; overflow: visible !important; border: none !important; }
        .report-table { width: 100% !important; border-collapse: collapse !important; border: 1px solid #000 !important; }
        .report-table th, .report-table td { border: 1px solid #000 !important; padding: 5px !important; color: #000 !important; background: transparent !important; }
        .report-table thead th { position: static !important; background-color: #fff !important; color: #000 !important; border-bottom: 2px solid #000 !important; text-align: center !important; font-size: 11px !important; text-transform: uppercase; }
        .detail-items-table { background: #fff !important; border: 1px solid #666 !important; }
        .detail-items-table th { background: #f1f5f9 !important; color: #000 !important; border: 1px solid #666 !important; }
        .detail-items-table td { border: 1px solid #999 !important; color: #000 !important; }
        .detail-meta-tag { border: 1px solid #666 !important; color: #000 !important; background: transparent !important; }
        .badge { border: none !important; color: #000 !important; padding: 0 !important; font-weight: bold !important; background: transparent !important; box-shadow: none !important; }
        .text-primary, .text-danger, .text-success, .text-dark, .text-muted { color: #000 !important; }
        .print-header { display: block !important; text-align: center; margin-bottom: 12px; }
        .print-header h2 { font-weight: 900; margin: 0; font-size: 20px; text-transform: uppercase; }
        .print-header h4 { font-weight: 800; margin: 6px 0; font-size: 15px; text-transform: uppercase; letter-spacing: 1px; }
        .print-header p { margin: 2px 0; font-size: 10px; }
        .print-meta-info { display: flex !important; justify-content: space-between; margin-bottom: 10px; font-weight: bold; font-size: 11px; }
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
                            <i class="fas fa-list-ul text-info me-2"></i>Customer Detailed Ledger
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
                            <i class="fas fa-list-ul text-info me-2"></i>Detailed Ledger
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
                <div class="stat-pill" style="background: #f0f9ff; border-color: #bae6fd;">
                    <div class="stat-label text-info">Overall Closing Balance</div>
                    <div class="stat-val text-primary" id="pillClosingBalance">Rs 0.00</div>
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

        {{-- Customer Header Card --}}
        <div class="card border-0 shadow-sm mb-2 rounded-3 bg-white no-print">
            <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-2" id="ledgerHeader">
            </div>
        </div>

        {{-- PRINT HEADER --}}
        <div class="print-header d-none d-print-block">
            <h2 id="printCustomerNameTitle">CUSTOMER NAME</h2>
            <p>{{ \App\Models\Setting::get('company_address', 'Hanif Garden Dry Port Road Near Soha Mall Faisalabad') }}<br>Tel: +92 3216293333 | +92 300 7995500</p>
            <h4>DETAILED CUSTOMER LEDGER</h4>
        </div>

        <div class="print-meta-info d-none d-print-flex">
            <div>
                Customer: <span id="printCustomerNameSubtitle" style="text-transform: uppercase;">ALL CUSTOMERS</span><br>
                <span id="printPeriodSubtitle">Period: -</span>
            </div>
            <div class="text-end" style="text-align: right;">
                Printed: {{ date('d-M-Y') }}<br>
                Currency: PKR<br>
                <span id="printTotalDue">Overall Balance: PKR 0.00</span>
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
                                <th style="width: 14%;" class="custColHeader">Customer</th>
                                <th>Material / Product &amp; Particulars</th>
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

        function buildItemsHtmlDesktop(t) {
            let baseDesc = escapeHtml(t.description || '');
            let items = Array.isArray(t.items) ? t.items : [];
            let html = `<div class="fw-semibold text-dark">${baseDesc}</div>`;

            if (items.length > 0) {
                let isReturn = t.entry_kind === 'sale_return';
                html += `
                    <table class="detail-items-table">
                        <thead>
                            <tr>
                                <th style="width: 5%; text-align:center;">#</th>
                                <th>${isReturn ? 'Returned Material / Product' : 'Material / Product'}</th>
                                <th style="width: 14%; text-align:center;">Qty</th>
                                <th style="width: 15%; text-align:right;">Rate</th>
                                <th style="width: 12%; text-align:right;">Disc</th>
                                <th style="width: 16%; text-align:right;">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                items.forEach((it, idx) => {
                    html += `
                        <tr>
                            <td class="text-center">${idx + 1}</td>
                            <td class="fw-semibold">${escapeHtml(it.name)}</td>
                            <td class="text-center text-nowrap">${escapeHtml(it.qty)} ${escapeHtml(it.unit)}</td>
                            <td class="text-end text-nowrap">Rs ${formatMoney(it.rate)}</td>
                            <td class="text-end text-nowrap">${it.discount > 0 ? 'Rs ' + formatMoney(it.discount) : '-'}</td>
                            <td class="text-end fw-bold text-nowrap">Rs ${formatMoney(it.total)}</td>
                        </tr>
                    `;
                });
                html += `</tbody></table>`;
            }

            if (t.sale_meta) {
                let tags = [];
                if (t.sale_meta.sale_time) tags.push(`Time: ${escapeHtml(t.sale_meta.sale_time)}`);
                if (t.sale_meta.reference) tags.push(`Ref: ${escapeHtml(t.sale_meta.reference)}`);
                if (t.sale_meta.extra_discount > 0) tags.push(`Extra Disc: -Rs ${formatMoney(t.sale_meta.extra_discount)}`);
                if (t.sale_meta.shipping_charges > 0) tags.push(`Shipping: +Rs ${formatMoney(t.sale_meta.shipping_charges)}`);
                if (t.sale_meta.cutting_charges > 0) tags.push(`Cutting: +Rs ${formatMoney(t.sale_meta.cutting_charges)}`);
                if (t.sale_meta.cash_paid > 0) tags.push(`Cash Paid at Sale: Rs ${formatMoney(t.sale_meta.cash_paid)}`);
                if (t.sale_meta.advance_adjusted > 0) tags.push(`Advance Adjusted: Rs ${formatMoney(t.sale_meta.advance_adjusted)}`);

                if (tags.length > 0) {
                    html += `<div class="detail-meta-tags">` + tags.map(tg => `<span class="detail-meta-tag">${tg}</span>`).join('') + `</div>`;
                }
            }

            return html;
        }

        function buildItemsHtmlMobile(t) {
            let items = Array.isArray(t.items) ? t.items : [];
            if (items.length === 0) return '';

            let html = `<div class="mt-2 pt-2 border-top">`;
            items.forEach((it, idx) => {
                html += `
                    <div class="d-flex justify-content-between align-items-start py-1 border-bottom" style="font-size: 11px;">
                        <div class="pe-2">
                            <span class="fw-bold text-dark">${idx + 1}. ${escapeHtml(it.name)}</span>
                            <div class="text-muted" style="font-size: 10px;">
                                ${escapeHtml(it.qty)} ${escapeHtml(it.unit)} @ Rs ${formatMoney(it.rate)}
                                ${it.discount > 0 ? ' | Disc: Rs ' + formatMoney(it.discount) : ''}
                            </div>
                        </div>
                        <strong class="text-dark text-nowrap">Rs ${formatMoney(it.total)}</strong>
                    </div>
                `;
            });
            html += `</div>`;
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

                $("#ledgerHeader").html(`
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><i class="fas fa-user-circle text-primary me-1"></i> ${escapeHtml(activeCustomerName)}</h5>
                        <div class="small text-muted">
                            Period: <strong>${displayStart}</strong> to <strong>${displayEnd}</strong>
                            ${contactParts.length > 0 ? ' &nbsp;|&nbsp; ' + contactParts.join(' &nbsp;|&nbsp; ') : ''}
                        </div>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-info text-dark p-2 shadow-sm font-monospace">Detailed Ledger (Item-Wise)</span>
                    </div>
                `);

                let totalDebit = 0;
                let totalCredit = 0;
                let lastBalance = parseFloat(res.opening_balance || 0);

                $('#pillOpeningBalance, #mobPillOpeningBalance').text('Rs ' + formatMoney(lastBalance));

                let custTitleUpper = (!res.customer || res.is_all_customers) ? 'ALL CUSTOMERS' : res.customer.customer_name;
                $("#printCustomerNameTitle").text(custTitleUpper);
                $("#printCustomerNameSubtitle").text(custTitleUpper);
                $("#printPeriodSubtitle").text(`Period: ${displayStart} to ${displayEnd}`);

                let html = `
                    <tr class="bg-light fw-bold">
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
                    <div class="mob-card p-2 mb-2 bg-light">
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
                            <td class="fw-bold text-dark">${escapeHtml(rowCustName)}</td>
                            <td class="text-start">${buildItemsHtmlDesktop(t)}</td>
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
                                <strong class="text-dark d-block" style="font-size: 12.5px;">${escapeHtml(rowCustName)}</strong>
                                <small class="text-muted d-block" style="font-size: 11px;">${escapeHtml(t.description)}</small>
                            </div>
                            ${buildItemsHtmlMobile(t)}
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
                    <tr class="fw-bold bg-light">
                        <td colspan="4" class="text-end text-dark">Overall Totals &amp; Closing Balance:</td>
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
