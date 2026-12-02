@extends('admin_panel.layout.app')
@section('content')
<style>
    .selection-bar {
        display: none;
        align-items: center;
        justify-content: space-between;
        background-color: #1a1d21;
        color: #fff;
        padding: 10px 18px;
        border-radius: 6px;
        margin-bottom: 15px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        transition: all 0.2s ease-in-out;
    }
    .selection-bar.error {
        background-color: #7f1d1d !important;
        color: #fee2e2 !important;
        border: 1px solid #ef4444 !important;
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25) !important;
    }
    .selection-info {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .selection-bar .btn-consolidate {
        background-color: #3b82f6;
        color: white;
        border: none;
        border-radius: 4px;
        padding: 6px 16px;
        font-weight: 500;
    }
    .selection-bar .btn-consolidate:disabled {
        background-color: #6b7280;
        cursor: not-allowed;
    }
    .highlight-uninvoiced-dc {
        background-color: #fffbeb !important;
        border-left: 4px solid #f59e0b !important;
        box-shadow: 0 0 12px rgba(245, 158, 11, 0.25);
    }
    .dataTables_wrapper .dataTables_length select {
        height: 38px !important;
        border: 1.5px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 4px 10px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        color: #1e293b !important;
        background-color: #ffffff !important;
        outline: none !important;
        margin: 0 4px !important;
    }
    .dataTables_wrapper .dataTables_filter input {
        height: 38px !important;
        border: 1.5px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 6px 12px !important;
        font-size: 13px !important;
        outline: none !important;
    }
</style>
<div class="content-wrapper">
    <!-- Modern Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="page-title mb-1 fw-bold text-dark">
                <i class="fas fa-truck-loading text-primary me-2"></i> Direct Delivery Challans
            </h3>
            <p class="text-muted mb-0" style="font-size: 0.9rem;">Manage and consolidate direct delivery challans</p>
        </div>
        @can('direct_dc.create')
        <a href="{{ route('direct-dc.create') }}" class="btn btn-primary shadow-sm px-4 fw-bold rounded-2">
            <i class="fas fa-plus me-1"></i> Create Direct DC
        </a>
        @endcan
    </div>
    <div class="row">
        <div class="col-12 grid-margin stretch-card">
            <div class="card">
                <div class="card-body">
                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif
                    @if(request('highlight_dc') || request('sale_id'))
                        <div class="alert alert-warning border-warning d-flex align-items-center mb-3 py-2 px-3 shadow-sm rounded-2">
                            <i class="fas fa-info-circle fa-lg me-2 text-warning"></i>
                            <div><strong>Delivery Challan Selected:</strong> Invoice generate karne ke liye upar diye gaye <strong>"Consolidate into invoice"</strong> button par click karein.</div>
                        </div>
                    @endif
                    
                    {{-- Filter Panel --}}
                    <div class="card mb-4" style="background-color: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 12px; padding: 16px;">
                        <div class="card-body p-0">
                            <form id="dcFilterForm" method="GET" action="{{ route('direct-dc.index') }}" class="row g-2 g-md-3 align-items-end" autocomplete="off">
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-secondary" style="font-size: 11px; letter-spacing: 0.5px;">From Date</label>
                                    <input type="date" class="form-control" name="from_date" id="filter_from_date" value="{{ request('from_date') }}" style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                </div>
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-secondary" style="font-size: 11px; letter-spacing: 0.5px;">To Date</label>
                                    <input type="date" class="form-control" name="to_date" id="filter_to_date" value="{{ request('to_date') }}" style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                </div>
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-primary" style="font-size: 11px; letter-spacing: 0.5px;"><i class="fas fa-hashtag me-1"></i>Ref / Order#</label>
                                    <input type="text" class="form-control" name="reference" id="filter_reference" value="{{ request('reference') ?? request('ref_no') }}" placeholder="Ref / Order#..." style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                </div>
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-info" style="font-size: 11px; letter-spacing: 0.5px;"><i class="fas fa-box me-1"></i>Product</label>
                                    <input type="text" class="form-control" name="product_name" id="filter_product_name" value="{{ request('product_name') ?? request('product') }}" placeholder="Product name/code..." style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                </div>
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-dark" style="font-size: 11px; letter-spacing: 0.5px;"><i class="fas fa-truck-loading me-1 text-primary"></i>DC Number</label>
                                    <input type="text" class="form-control" name="dc_number" id="filter_dc_number" value="{{ request('dc_number') }}" placeholder="DDC-..." style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                </div>
                                <div class="col-6 col-md-4 col-lg-2">
                                    <label class="form-label mb-1 fw-bold text-uppercase text-success" style="font-size: 11px; letter-spacing: 0.5px;"><i class="fas fa-user me-1"></i>Customer</label>
                                    <select class="form-select" name="customer_id" id="filter_customer_id" style="border: 1.5px solid #cbd5e1; border-radius: 8px; height: 38px; font-size: 13px;">
                                        <option value="">All Customers</option>
                                        @if(isset($customers))
                                            @foreach($customers as $c)
                                                <option value="{{ $c->id }}" {{ request('customer_id') == $c->id ? 'selected' : '' }}>
                                                    {{ $c->customer_name }} {{ $c->mobile ? '('.$c->mobile.')' : '' }}
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                                <div class="col-12 d-flex justify-content-end align-items-center gap-2 mt-2">
                                    <a href="{{ route('direct-dc.index') }}" class="btn btn-outline-secondary px-3" id="btnResetDC" style="height: 38px; border-radius: 8px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center;">
                                        <i class="fas fa-undo me-1"></i>Reset
                                    </a>
                                    <button type="submit" class="btn btn-primary px-4" id="btnSearchDC" style="height: 38px; border-radius: 8px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center;">
                                        <i class="fas fa-search me-1"></i>Search
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <form id="consolidateForm" action="{{ route('direct-dc.consolidate.preview') }}" method="POST">
                        @csrf
                        
                        <div id="selectionBar" class="selection-bar">
                            <div class="selection-info">
                                <input type="checkbox" id="selectAllBar" checked>
                                <span id="selectionText"><strong>0 selected</strong> &mdash; customer: <span id="selectionCustomerName"></span></span>
                            </div>
                            @canany(['direct_dc.consolidate', 'delivery_challans.generate_invoice'])
                            <button type="button" id="btnConsolidate" class="btn-consolidate">Consolidate into invoice</button>
                            @endcanany
                        </div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <label for="per_page" class="form-label mb-0 small text-muted fw-bold text-nowrap">
                                    <i class="fas fa-list-ol me-1 text-primary"></i>Show:
                                </label>
                                <select name="per_page" id="per_page" class="form-select form-select-sm" style="width: auto; min-width: 110px; height: 36px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-weight: 600; font-size: 13px; color: #1e293b; background-color: #ffffff;">
                                    <option value="25">25 rows</option>
                                    <option value="50" selected>50 rows</option>
                                    <option value="100">100 rows</option>
                                    <option value="250">250 rows</option>
                                </select>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover table-bordered align-middle" id="dcTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;" class="text-center">
                                            <input type="checkbox" id="selectAll">
                                        </th>
                                        <th class="fw-bold">DC Number</th>
                                        <th class="fw-bold">Date</th>
                                        <th class="fw-bold">Customer</th>
                                        <th class="fw-bold">Ref / Order No</th>
                                        <th class="fw-bold">Products</th>
                                        <th class="fw-bold text-center">Items</th>
                                        <th class="fw-bold text-center">Status</th>
                                        <th class="fw-bold text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($challans as $dc)
                                    @php
                                        $cName = $dc->customer->customer_name ?? ($dc->sale->walkin_name ?? ($dc->sale->customer_relation->customer_name ?? 'N/A'));
                                        $cId = $dc->customer_id ?? ($dc->sale->customer_id ?? '');
                                        $soNo = $dc->sale ? ($dc->sale->invoice_no ?: 'SO-' . $dc->sale->id) : '';
                                        $isInvoiced = $dc->is_invoiced || !empty($dc->invoice_id) || ($dc->sale && $dc->sale->sale_type === 'direct_sale');
                                        $hasLiveInvoice = $dc->invoice
                                            || ($dc->sale && !in_array($dc->sale->sale_type, ['sales_order', 'quotation']))
                                            || ($dc->sale && $dc->sale->sale_type === 'sales_order' && $dc->sale->sale_status === 'posted' && (empty($dc->invoice_id) || (int)$dc->invoice_id === (int)$dc->sale_id));
                                        $isOrphanedInvoiced = $isInvoiced && !$hasLiveInvoice;
                                        $isHighlighted = (request('highlight_dc') == $dc->id) || (request('sale_id') && $dc->sale_id == request('sale_id') && !$isInvoiced);
                                        $dcRef = $dc->reference_no ?? ($dc->sale?->reference ?? '');
                                        $isSingleDirectDcInvoice = $isInvoiced
                                            && $dc->sale
                                            && $dc->sale->sale_type === 'direct_sale'
                                            && $dc->sale->deliveryChallans->count() === 1
                                            && $dc->sale->items->count() > $dc->items->count();
                                        $displayItemsCollection = $isSingleDirectDcInvoice ? $dc->sale->items : $dc->items;
                                        $dcProductNames = $displayItemsCollection->map(function($item) {
                                            return $item->product ? $item->product->item_name : ($item->product_name ?? ($item->description ?? ''));
                                        })->filter()->unique()->values();
                                        $dcProductNamesStr = $dcProductNames->implode(', ');
                                        $dcItemsCount = $displayItemsCollection->count();
                                    @endphp
                                    <tr class="{{ $isHighlighted ? 'highlight-uninvoiced-dc' : '' }}" id="dc-row-{{ $dc->id }}">
                                        <td class="text-center">
                                            @if(!$isInvoiced)
                                                <input type="checkbox" name="dc_ids[]" class="dc-checkbox" value="{{ $dc->id }}" data-customer-id="{{ $cId }}" data-customer-name="{{ $cName }}" data-sale-id="{{ $dc->sale_id ?? '' }}" data-so-number="{{ $soNo }}" {{ $isHighlighted ? 'checked' : '' }}>
                                            @else
                                                <input type="checkbox" disabled style="opacity: 0.3;">
                                            @endif
                                        </td>
                                        <td class="fw-bold text-primary">
                                            {{ $dc->dc_number }}
                                            @if($dc->sale && $dc->sale->invoice_no)
                                                <small class="text-muted d-block font-monospace" style="font-size: 11px;">
                                                    <i class="fas fa-file-invoice text-secondary me-1"></i>{{ $dc->sale->invoice_no }}
                                                </small>
                                            @endif
                                            @if($isHighlighted)
                                                <span class="badge bg-warning text-dark ms-1 shadow-sm"><i class="fas fa-check-circle me-1"></i> Selected for Invoice</span>
                                            @endif
                                        </td>
                                        <td>{{ \Carbon\Carbon::parse($dc->dc_date)->format('d M, Y') }}</td>
                                        <td>{{ $cName }}</td>
                                        <td class="font-monospace text-dark" data-search="{{ $dcRef }}">
                                            {{ $dcRef ?: '-' }}
                                        </td>
                                        <td class="text-muted small" title="{{ $dcProductNamesStr }}" data-search="{{ $dcProductNamesStr }}" style="max-width: 220px;">
                                            @if($dcProductNames->isEmpty())
                                                <span class="text-muted">-</span>
                                            @elseif($dcProductNames->count() == 1)
                                                <span>{{ \Illuminate\Support\Str::limit($dcProductNames->first(), 28) }}</span>
                                            @else
                                                <span>{{ \Illuminate\Support\Str::limit($dcProductNames->first(), 22) }}</span>
                                                <span class="badge bg-secondary-subtle text-dark ms-1 px-1 py-0" style="font-size: 10px;">+{{ $dcProductNames->count() - 1 }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center font-monospace">{{ $dcItemsCount }}</td>
                                        <td class="text-center">
                                            @if($isInvoiced)
                                                <span class="badge bg-success rounded-pill px-3 py-2 shadow-sm"><i class="fas fa-check-circle me-1"></i> invoiced</span>
                                            @else
                                                <span class="badge bg-warning text-dark rounded-pill px-3 py-2 shadow-sm"><i class="fas fa-clock me-1"></i> un-invoiced</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-2">
                                                @if(!empty($dc->attachment))
                                                <a href="{{ asset('uploads/attachments/' . $dc->attachment) }}" class="btn btn-sm btn-outline-info rounded-pill px-2 shadow-sm" target="_blank" title="View Attachment">
                                                    <i class="fas fa-paperclip"></i>
                                                </a>
                                                @endif
                                                @if(!$isInvoiced)
                                                    @can('direct_dc.edit')
                                                    <a href="{{ route('direct-dc.edit', $dc->id) }}" class="btn btn-sm btn-outline-info rounded-pill px-3 shadow-sm"><i class="fas fa-edit"></i> Edit</a>
                                                    @endcan
                                                    @can('direct_dc.delete')
                                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 shadow-sm btn-delete-dc" data-id="{{ $dc->id }}" data-no="{{ $dc->dc_number }}" data-url="{{ route('direct-dc.destroy', $dc->id) }}" title="Delete Delivery Challan">
                                                        <i class="fas fa-trash-alt"></i> Delete
                                                    </button>
                                                    @endcan
                                                @elseif($isOrphanedInvoiced)
                                                    @canany(['direct_dc.consolidate', 'delivery_challans.generate_invoice', 'direct_dc.edit'])
                                                    <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3 shadow-sm btn-uninvoice-dc" data-id="{{ $dc->id }}" data-no="{{ $dc->dc_number }}" data-url="{{ route('direct-dc.uninvoice', $dc->id) }}" title="Linked invoice was deleted — click to revert this DC to Un-invoiced">
                                                        <i class="fas fa-unlock"></i> Un-invoice
                                                    </button>
                                                    @else
                                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-sm btn-invoiced-alert" title="Already Invoiced">
                                                        <i class="fas fa-lock"></i> Invoiced
                                                    </button>
                                                    @endcanany
                                                @else
                                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-sm btn-invoiced-alert" title="Already Invoiced">
                                                        <i class="fas fa-lock"></i> Invoiced
                                                    </button>
                                                @endif
                                                @can('direct_dc.print')
                                                <a href="{{ route('sales.dc_print', $dc->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-sm" target="_blank"><i class="fas fa-print"></i> Print</a>
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="9" class="text-center py-4 text-muted">No Direct Delivery Challans found.</td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@section('js')
<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        let dcTable = $('#dcTable').DataTable({
            "pageLength": 50,
            "lengthMenu": [
                [25, 50, 100, 250],
                ['25 rows', '50 rows', '100 rows', '250 rows']
            ],
            "order": [],
            "columnDefs": [
                { "orderable": false, "targets": [0, 8] }
            ],
            "language": {
                "search": "",
                "searchPlaceholder": "Search challans (Ref, Product, Customer)...",
                "lengthMenu": "_MENU_"
            },
            "dom": "<'row mb-3 align-items-center'<'col-12 col-md-6 mb-2 mb-md-0'l><'col-12 col-md-6'f>>" +
                "<'row'<'col-12'tr>>" +
                "<'row mt-3 align-items-center'<'col-12 col-md-5 mb-2 mb-md-0'i><'col-12 col-md-7'p>>",
        });

        // Instant Live search for Ref No, Product Name, and DC Number on DataTables
        let dcDebounceTimer = null;
        $('#filter_reference, #filter_product_name, #filter_dc_number').on('input', function() {
            clearTimeout(dcDebounceTimer);
            dcDebounceTimer = setTimeout(function() {
                let refVal = $('#filter_reference').val().trim();
                let prodVal = $('#filter_product_name').val().trim();
                let dcVal = $('#filter_dc_number').val().trim();

                // Column 1: DC Number, Column 4: Ref / Order No, Column 5: Products
                dcTable.column(1).search(dcVal);
                dcTable.column(4).search(refVal);
                dcTable.column(5).search(prodVal);
                dcTable.draw();
            }, 300);
        });

        $('#filter_customer_id').on('change', function() {
            if (!$(this).val()) {
                dcTable.column(3).search('').draw();
            } else {
                let custText = $(this).find('option:selected').text();
                let nameOnly = custText.split('(')[0].trim();
                dcTable.column(3).search(nameOnly).draw();
            }
        });

        $(document).on('change', '#per_page', function() {
            let len = parseInt($(this).val()) || 50;
            dcTable.page.len(len).draw();
        });

        $(document).on('change', 'select[name="dcTable_length"]', function() {
            let len = $(this).val();
            if (len) {
                $('#per_page').val(len);
            }
        });
    }

    function updateSelection() {
        var selectedCheckboxes = $('.dc-checkbox:checked');
        var count = selectedCheckboxes.length;
        
        if (count === 0) {
            $('#selectionBar').hide();
            $('#selectAll').prop('checked', false);
            $('#selectAllBar').prop('checked', false);
            return;
        }

        $('#selectionBar').css('display', 'flex');
        $('#selectAllBar').prop('checked', true);

        var customers = new Set();
        var customerName = '';
        var saleIds = new Set();
        var soNumbers = new Set();
        var hasSoDc = false;
        var hasDirectDc = false;

        selectedCheckboxes.each(function() {
            var cid = $(this).data('customer-id');
            var cname = $(this).data('customer-name');
            var sid = $(this).data('sale-id');
            var soNo = $(this).data('so-number');

            if (cid) {
                customers.add(cid);
                customerName = cname;
            }
            if (sid) {
                saleIds.add(sid);
                if (soNo) {
                    soNumbers.add(soNo);
                }
                hasSoDc = true;
            } else {
                hasDirectDc = true;
            }
        });

        if (customers.size > 1) {
            $('#selectionBar').addClass('error');
            $('#selectionText').html('<i class="fas fa-exclamation-triangle me-1"></i> <strong>Validation Error:</strong> Sirf ek hi customer ki DCs ek sath consolidate ho sakti hain.');
            $('#btnConsolidate').prop('disabled', true).hide();
        } else if (saleIds.size > 1) {
            var soList = Array.from(soNumbers).join(', ');
            $('#selectionBar').addClass('error');
            $('#selectionText').html('<i class="fas fa-exclamation-triangle me-1"></i> <strong>Validation Error:</strong> Different Sales Orders (' + (soList || 'Multiple SOs') + ') ki DCs ko aik sath consolidate nahi kar sakte! Sirf ek hi Sales Order ki DCs select karein.');
            $('#btnConsolidate').prop('disabled', true).hide();
        } else if (hasSoDc && hasDirectDc) {
            $('#selectionBar').addClass('error');
            $('#selectionText').html('<i class="fas fa-exclamation-triangle me-1"></i> <strong>Validation Error:</strong> Direct Delivery Challan aur Sales Order ki DC ko aik sath consolidate nahi kar sakte! Alag alag consolidate karein.');
            $('#btnConsolidate').prop('disabled', true).hide();
        } else {
            $('#selectionBar').removeClass('error');
            var infoText = '<strong>' + count + ' selected</strong> &mdash; customer: ' + customerName;
            if (soNumbers.size === 1) {
                infoText += ' <span class="badge bg-primary text-white ms-2" style="font-size: 11px;">' + Array.from(soNumbers)[0] + '</span>';
            }
            $('#selectionText').html(infoText);
            $('#btnConsolidate').prop('disabled', false).show();
        }
    }

    $(document).on('change', '#selectAll', function() {
        var isChecked = $(this).is(':checked');
        $('.dc-checkbox').prop('checked', isChecked);
        updateSelection();
    });
    
    $(document).on('change', '#selectAllBar', function() {
        if (!$(this).is(':checked')) {
            $('.dc-checkbox').prop('checked', false);
            $('#selectAll').prop('checked', false);
            updateSelection();
        }
    });

    $(document).on('change', '.dc-checkbox', function() {
        updateSelection();
        
        if ($('.dc-checkbox:checked').length === $('.dc-checkbox').length && $('.dc-checkbox').length > 0) {
            $('#selectAll').prop('checked', true);
        } else {
            $('#selectAll').prop('checked', false);
        }
    });

    $('#consolidateForm').on('submit', function(e) {
        if ($('#selectionBar').hasClass('error') || $('#btnConsolidate').prop('disabled')) {
            e.preventDefault();
            return false;
        }
    });

    $(document).on('click', '#btnConsolidate', function() {
        if ($('.dc-checkbox:checked').length > 0 && !$('#btnConsolidate').prop('disabled') && !$('#selectionBar').hasClass('error')) {
            $('#consolidateForm').submit();
        }
    });
    
    // Call it initially in case browser cached checkbox states or highlighted via URL
    updateSelection();

    if ($('.highlight-uninvoiced-dc').length) {
        $('html, body').animate({
            scrollTop: $('.highlight-uninvoiced-dc').first().offset().top - 150
        }, 500);
    }

    // Invoiced DC Alert Handler
    $(document).on('click', '.btn-invoiced-alert', function(e) {
        e.preventDefault();
        Swal.fire({
            title: "Cannot Delete!",
            text: "An invoice has already been generated for this Delivery Challan, so it cannot be deleted.",
            icon: "warning",
            confirmButtonColor: "#3085d6",
            confirmButtonText: "OK"
        });
    });

    // Un-invoice Orphaned DC Handler
    $(document).on('click', '.btn-uninvoice-dc', function(e) {
        e.preventDefault();
        let url = $(this).data('url');
        let dcNo = $(this).data('no') || 'Delivery Challan';

        Swal.fire({
            title: "Un-invoice " + dcNo + "?",
            text: "Is DC ki linked invoice delete ho chuki hai. Kya aap isay wapas Un-invoiced karna chahti hain? (Note: agar purani invoice delete hone par stock add ho gaya tha to warehouse stock verify kar lein.)",
            icon: "question",
            showCancelButton: true,
            confirmButtonColor: "#f59e0b",
            cancelButtonColor: "#6c757d",
            confirmButtonText: "Yes, Un-invoice DC!",
            cancelButtonText: "Cancel"
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Processing...',
                    text: 'Reverting Delivery Challan to Un-invoiced...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                $.ajax({
                    url: url,
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        Swal.fire({
                            title: 'Un-invoiced!',
                            text: response.message || (dcNo + ' is now un-invoiced.'),
                            icon: 'success',
                            timer: 1800,
                            showConfirmButton: true
                        }).then(() => {
                            window.location.reload();
                        });
                    },
                    error: function(xhr) {
                        let errMsg = 'Error un-invoicing Delivery Challan.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errMsg = xhr.responseJSON.message;
                        }
                        Swal.fire({
                            title: 'Cannot Un-invoice!',
                            text: errMsg,
                            icon: 'error',
                            confirmButtonColor: '#3085d6',
                            confirmButtonText: 'OK'
                        });
                    }
                });
            }
        });
    });

    // Delete DC Handler
    $(document).on('click', '.btn-delete-dc', function(e) {
        e.preventDefault();
        let url = $(this).data('url');
        let dcNo = $(this).data('no') || 'Delivery Challan';

        Swal.fire({
            title: "Delete Delivery Challan?",
            text: "Are you sure you want to delete " + dcNo + "? Deducted stock will be restored to the warehouse and any linked un-invoiced order / quotation will be deleted. This action cannot be undone.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#dc3545",
            cancelButtonColor: "#6c757d",
            confirmButtonText: "Yes, Delete & Restore Stock!",
            cancelButtonText: "Cancel"
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Processing...',
                    text: 'Deleting Delivery Challan and restoring warehouse stock...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                $.ajax({
                    url: url,
                    type: 'DELETE',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        Swal.fire({
                            title: 'Deleted!',
                            text: response.message || 'Delivery Challan deleted and stock restored successfully.',
                            icon: 'success',
                            timer: 1800,
                            showConfirmButton: true
                        }).then(() => {
                            window.location.reload();
                        });
                    },
                    error: function(xhr) {
                        let errMsg = 'Error deleting Delivery Challan.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errMsg = xhr.responseJSON.message;
                        }
                        Swal.fire({
                            title: 'Cannot Delete!',
                            text: errMsg,
                            icon: 'error',
                            confirmButtonColor: '#3085d6',
                            confirmButtonText: 'OK'
                        });
                    }
                });
            }
        });
    });
});
</script>
@endsection
