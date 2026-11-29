@extends('admin_panel.layout.app')
@section('content')
<style>
    .form-control, .form-select, .select2-container--default .select2-selection--single {
        border: 1px solid #ced4da !important;
        box-shadow: none !important;
    }
    .table-bordered th, .table-bordered td, .table-bordered {
        border: 1px solid #dee2e6 !important;
    }
</style>
<div class="content-wrapper">
    <!-- Modern Header -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="page-title mb-1 fw-bold text-dark">
                <i class="fas fa-truck-loading text-primary me-2"></i> Create Direct Delivery Challan
            </h4>
            <p class="text-muted mb-0" style="font-size: 0.85rem;">Fill in the details to generate a new direct delivery challan</p>
        </div>
        <a href="{{ route('direct-dc.index') }}" class="btn btn-sm btn-light px-3 fw-bold rounded-2 border">
            <i class="fas fa-arrow-left me-1"></i> Back to List
        </a>
    </div>

    <div class="row">
        <div class="col-12 grid-margin stretch-card">
            <div class="card border border-light-subtle rounded-3 shadow-sm">
                <div class="card-body p-3">
                    <form action="{{ route('direct-dc.store') }}" method="POST" enctype="multipart/form-data" id="dcForm">
                        @csrf
                        @if ($errors->any())
                            <div class="alert alert-danger rounded-3">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        
                        <h6 class="fw-bold text-dark mb-2 pb-1 border-bottom"><i class="fas fa-info-circle text-primary me-1"></i> Basic Information</h6>
                        <div class="row mb-3">
                            <div class="col-md-3 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">Customer <span class="text-danger">*</span></label>
                                <select name="customer_id" class="form-control select2" required>
                                    <option value="">Select...</option>
                                    @foreach($customers as $c)
                                        <option value="{{ $c->id }}">{{ $c->customer_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">DC Date <span class="text-danger">*</span></label>
                                <input type="date" name="dc_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-3 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">DC Number</label>
                                <input type="text" name="dc_number" class="form-control font-monospace fw-bold" value="{{ $nextDcNumber }}" placeholder="e.g. DDC-0001" required title="Aap custom DC number bhi enter kar sakte hain">
                            </div>
                            <div class="col-md-3 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">Order No / Ref</label>
                                <input type="text" name="reference_no" class="form-control" placeholder="Order No (Optional)">
                            </div>
                            <div class="col-md-3 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;"><i class="fas fa-warehouse text-primary me-1"></i> Dispatch Warehouse</label>
                                @php
                                    $mainStoreId = $mainStoreId ?? (\App\Models\Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? 1);
                                    $whList = isset($warehouses) ? $warehouses : \App\Models\Warehouse::orderByRaw("CASE WHEN id = {$mainStoreId} THEN 0 ELSE 1 END, is_shop DESC, id ASC")->get();
                                @endphp
                                <select class="form-select fw-semibold" id="warehouseSelect" name="warehouse_id">
                                    @foreach($whList as $wh)
                                        <option value="{{ $wh->id }}" {{ $wh->id == $mainStoreId ? 'selected' : '' }}>
                                            {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-12 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">Remarks</label>
                                <input type="text" name="remarks" class="form-control" placeholder="Any additional notes or instructions...">
                            </div>
                            <div class="col-md-12 form-group mb-2">
                                <label class="fw-bold text-muted mb-1" style="font-size: 0.8rem;">Attachment (Optional)</label>
                                <input type="file" name="attachment" class="form-control">
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                            <h6 class="fw-bold text-dark mb-0"><i class="fas fa-boxes text-primary me-1"></i> Items Details</h6>
                            <button type="button" id="addRow" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold" style="padding-top: 2px; padding-bottom: 2px;"><i class="fas fa-plus me-1"></i> Add Row</button>
                        </div>
                        
                        <div class="table-responsive mb-2">
                            <table class="table table-hover table-bordered align-middle" id="itemsTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 22%;" class="fw-bold text-dark">Product</th>
                                        <th style="width: 9%;" class="fw-bold text-dark text-center">Item Code</th>
                                        <th style="width: 17%;" class="fw-bold text-dark">Location</th>
                                        <th style="width: 9%;" class="fw-bold text-dark text-center">Stock</th>
                                        <th style="width: 8%;" class="fw-bold text-dark text-center">Qty</th>
                                        <th style="width: 12%;" class="fw-bold text-dark text-center">Description</th>
                                        <th style="width: 9%;" class="fw-bold text-dark text-end">Price</th>
                                        <th style="width: 6%;" class="fw-bold text-dark text-center">Disc %</th>
                                        <th style="width: 9%;" class="fw-bold text-dark text-end">Amount</th>
                                        <th style="width: 4%;" class="text-center"><i class="fas fa-trash text-danger"></i></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <select class="form-select product-select" style="width: 100%;">
                                                <option value="">Select Product...</option>
                                            </select>
                                            <input type="hidden" name="product_id[]" class="product-id-hidden">
                                            <input type="hidden" name="color[]" class="variant-data-hidden">
                                            <input type="hidden" class="size-mode-hidden">
                                            <input type="hidden" class="pack-qty-hidden" value="1">
                                        </td>
                                        <td><input type="text" class="form-control item-code-display text-center bg-light font-monospace" readonly placeholder="—" tabindex="-1"></td>
                                        <td class="col-wh">
                                            <div class="d-flex align-items-center gap-1">
                                                <select class="form-select form-select-sm row-warehouse-select fw-semibold" name="row_warehouse_id[]" style="font-size:0.75rem; flex: 1; min-width: 0;">
                                                    @foreach($whList as $wh)
                                                        <option value="{{ $wh->id }}" {{ $wh->id == $mainStoreId ? 'selected' : '' }}>
                                                            {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-split-wh px-1 py-0" title="Deliver from Multiple Locations (Shop & Warehouse)">
                                                    <i class="fas fa-boxes" style="font-size: 0.72rem;"></i>
                                                </button>
                                            </div>
                                            <input type="hidden" class="warehouse-breakdown-input" name="warehouse_breakdown[]" value="">
                                            <div class="mwh-applied-badge-wrap mt-1" style="display: none;"></div>
                                            <div class="wh-stock-hint text-muted mt-1" style="font-size: 0.65rem; line-height: 1.2; display: none; cursor: pointer;" title="Click to split across warehouses"></div>
                                        </td>
                                        <td><input type="text" class="form-control stock-display text-center bg-light" readonly tabindex="-1"></td>
                                        <td>
                                            <input type="text" class="form-control display-qty-input text-center fw-bold" required value="1">
                                            <input type="hidden" name="qty[]" class="real-qty-hidden" value="1">
                                            <input type="hidden" name="loose_qty[]" class="real-loose-hidden" value="0">
                                        </td>
                                        <td><input type="text" name="description[]" class="form-control" placeholder="Description"></td>
                                        <td><input type="number" step="any" name="price[]" class="form-control price-input text-end fw-bold" required value="0"></td>
                                        <td><input type="number" step="any" class="form-control disc-input text-center" value="0"></td>
                                        <td><input type="text" class="form-control amount-display text-end bg-light fw-bold text-primary" readonly tabindex="-1"></td>
                                        <td class="text-center"><button type="button" class="btn btn-outline-danger btn-sm rounded-circle remove-row" style="width: 28px; height: 28px; padding: 0;"><i class="fas fa-times"></i></button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="d-flex justify-content-end align-items-center mb-3 p-2 bg-light rounded-2 border">
                            <h5 class="mb-0 fw-bold text-dark">Total Amount: <span id="gridTotal" class="text-primary ms-2">0.00</span></h5>
                        </div>
                        
                        <div class="text-end">
                            <a href="{{ route('direct-dc.index') }}" class="btn btn-light px-4 fw-bold rounded-pill border me-2">Cancel</a>
                            <button type="submit" class="btn btn-primary px-5 fw-bold rounded-pill"><i class="fas fa-save me-1"></i> Save DC</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@include('admin_panel.sale.partials.multi_warehouse_modal')
@endsection
@section('js')
@include('admin_panel.direct_dc.partials.warehouse_script')
<script>
$(document).ready(function() {
    function formatProduct(repo) {
        if (repo.loading) return repo.text;
        let stock = repo.stock !== undefined ? repo.stock : 0;
        let sku = repo.sku || 'N/A';
        let stockVal = parseFloat(repo.stock_pieces !== undefined ? repo.stock_pieces : repo.stock) || 0;
        let badgeClass = stockVal > 0 ? 'bg-success' : 'bg-danger';

        let whBadges = '';
        if (repo.warehouses && repo.warehouses.length > 0) {
            whBadges = repo.warehouses.map(w => {
                let hasStock = parseFloat(w.stock_pieces) > 0;
                let badgeStyle = hasStock
                    ? (w.is_shop ? 'background:#e0f2fe; color:#0369a1; border:1px solid #7dd3fc;' : 'background:#f1f5f9; color:#334155; border:1px solid #cbd5e1;')
                    : 'background:#f8fafc; color:#94a3b8; border:1px dashed #cbd5e1; opacity:0.85;';
                let icon = w.is_shop 
                    ? '<i class="fas fa-store me-1 text-primary"></i>' 
                    : '<i class="fas fa-warehouse me-1 text-secondary"></i>';
                return `<span class="badge me-1 py-1 px-2" style="font-size:0.68rem; font-weight:600; ${badgeStyle}">${icon}${w.name}: <strong>${w.stock}</strong></span>`;
            }).join('');
        }

        return $(`
        <div class="clearfix py-1">
            <div class="float-start">
                <div class="fw-bold">${repo.name || repo.text}</div>
                <small class="text-muted">SKU: ${sku}</small>
                <div class="d-flex flex-wrap gap-1 align-items-center mt-1">${whBadges}</div>
            </div>
            <div class="float-end text-end">
                <span class="badge ${badgeClass} rounded-pill px-2 py-1" style="font-size:0.75rem;">Total: ${stock}</span>
            </div>
        </div>
        `);
    }

    function formatSelection(repo) {
        return repo.name || repo.text;
    }

    function initProductSelect2($el) {
        $el.select2({
            placeholder: 'Search Product...',
            allowClear: true,
            width: '100%',
            ajax: {
                url: '{{ route("products.ajax.search") }}',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        term: params.term,
                        page: params.page || 1
                    };
                },
                processResults: function(data, params) {
                    params.page = params.page || 1;
                    return {
                        results: data.results,
                        pagination: {
                            more: data.pagination.more
                        }
                    };
                },
                cache: true
            },
            minimumInputLength: 0,
            escapeMarkup: function(m) { return m; },
            templateResult: formatProduct,
            templateSelection: formatSelection
        });
    }

    $('.select2').not('.product-select').select2();
    initProductSelect2($('.product-select'));

    function calculateRow(tr) {
        var qtyStr = (tr.find('.display-qty-input').val() || '').toString().trim();
        var rawQty = parseFloat(qtyStr) || 0;
        var price = parseFloat(tr.find('.price-input').val()) || 0;
        var disc = parseFloat(tr.find('.disc-input').val()) || 0;
        var sizeMode = tr.find('.size-mode-hidden').val();
        
        var realQty = rawQty;
        var looseQty = 0;
        var pcsDisplay = rawQty;
        var amount = 0;

        if (sizeMode === 'by_cartons') {
            var packQty = parseFloat(tr.find('.pack-qty-hidden').val()) || 1;
            if (qtyStr.includes('.')) {
                var parts = qtyStr.split('.');
                var boxes = parseInt(parts[0]) || 0;
                var loose = parseInt(parts[1]) || 0;
                realQty = boxes;
                looseQty = loose;
                var piecePrice = packQty > 0 ? (price / packQty) : price;
                amount = (boxes * price) + (loose * piecePrice);
            } else {
                realQty = rawQty;
                looseQty = 0;
                amount = rawQty * price;
            }
        } else {
            // For kg, gm, etc.
            realQty = rawQty;
            looseQty = 0;
            amount = rawQty * price;
        }
        
        if (disc > 0) {
            amount = amount - (amount * (disc / 100));
        }

        tr.find('.real-qty-hidden').val(realQty);
        tr.find('.real-loose-hidden').val(looseQty);
        tr.find('.amount-display').val(amount.toFixed(2));
        
        calculateTotal();
    }

    function calculateTotal() {
        var total = 0;
        $('.amount-display').each(function() {
            total += parseFloat($(this).val()) || 0;
        });
        $('#gridTotal').text(total.toFixed(2));
    }

    const warehouseOptionsHtml = `@foreach($whList as $wh)<option value="{{ $wh->id }}" {{ $wh->id == $mainStoreId ? 'selected' : '' }}>{{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ addslashes($wh->warehouse_name) }}</option>@endforeach`;

    $('#addRow').click(function() {
        var headerWhId = $('#warehouseSelect').val();
        var tr = '<tr>' +
            '<td><select class="form-select product-select" style="width: 100%;"></select>' +
            '<input type="hidden" name="product_id[]" class="product-id-hidden">' +
            '<input type="hidden" name="color[]" class="variant-data-hidden">' +
            '<input type="hidden" class="size-mode-hidden">' +
            '<input type="hidden" class="pack-qty-hidden" value="1"></td>' +
            '<td><input type="text" class="form-control item-code-display text-center bg-light font-monospace" readonly placeholder="—" tabindex="-1"></td>' +
            '<td class="col-wh">' +
                '<div class="d-flex align-items-center gap-1">' +
                    '<select class="form-select form-select-sm row-warehouse-select fw-semibold" name="row_warehouse_id[]" style="font-size:0.75rem; flex: 1; min-width: 0;">' + warehouseOptionsHtml + '</select>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary btn-split-wh px-1 py-0" title="Deliver from Multiple Locations (Shop & Warehouse)"><i class="fas fa-boxes" style="font-size: 0.72rem;"></i></button>' +
                '</div>' +
                '<input type="hidden" class="warehouse-breakdown-input" name="warehouse_breakdown[]" value="">' +
                '<div class="mwh-applied-badge-wrap mt-1" style="display: none;"></div>' +
                '<div class="wh-stock-hint text-muted mt-1" style="font-size: 0.65rem; line-height: 1.2; display: none; cursor: pointer;" title="Click to split across warehouses"></div>' +
            '</td>' +
            '<td><input type="text" class="form-control stock-display text-center bg-light" readonly tabindex="-1"></td>' +
            '<td><input type="text" class="form-control display-qty-input text-center fw-bold" required value="1">' +
            '<input type="hidden" name="qty[]" class="real-qty-hidden" value="1">' +
            '<input type="hidden" name="loose_qty[]" class="real-loose-hidden" value="0"></td>' +
            '<td><input type="text" name="description[]" class="form-control" placeholder="Description"></td>' +
            '<td><input type="number" step="any" name="price[]" class="form-control price-input text-end fw-bold" required value="0"></td>' +
            '<td><input type="number" step="any" class="form-control disc-input text-center" value="0"></td>' +
            '<td><input type="text" class="form-control amount-display text-end bg-light fw-bold text-primary" readonly tabindex="-1"></td>' +
            '<td class="text-center"><button type="button" class="btn btn-outline-danger btn-sm rounded-circle remove-row" style="width: 28px; height: 28px; padding: 0;"><i class="fas fa-times"></i></button></td>' +
            '</tr>';
        var $tr = $(tr);
        if (headerWhId) $tr.find('.row-warehouse-select').val(headerWhId);
        $('#itemsTable tbody').append($tr);
        initProductSelect2($tr.find('.product-select'));
        calculateRow($tr);
    });

    DirectDcWarehouse.bindEvents(calculateRow);

    $(document).on('click', '.remove-row', function() {
        $(this).closest('tr').remove();
        calculateTotal();
    });

    $(document).on('keyup change', '.display-qty-input, .price-input, .disc-input', function() {
        calculateRow($(this).closest('tr'));
    });

    $(document).on('select2:select', '.product-select', function(e) {
        var tr = $(this).closest('tr');
        var data = e.params.data;
        
        tr.find('.item-code-display').val(data.sku || data.item_code || '');
        tr.find('.stock-display').val(data.stock !== undefined ? data.stock : 0);
        tr.find('.size-mode-hidden').val(data.size_mode || '');
        tr.find('.pack-qty-hidden').val(data.pieces_per_box || 1);
        tr.removeData('product_warehouses');
        tr.find('.warehouse-breakdown-input').val('');
        tr.find('.mwh-applied-badge-wrap').html('').hide();
        
        var val = data.id;
        var realId = val;
        
        if (val && typeof val === 'string' && val.includes('|variant|')) {
            var parts = val.split('|variant|');
            realId = parts[0];
            var variantB64 = parts[1] || '';
            
            tr.find('.product-id-hidden').val(realId);
            tr.find('.variant-data-hidden').val(variantB64);
            
            $.get('{{ route("get-price") }}', { product_id: realId }, function(res) {
                if (res && res.retail_price !== undefined) {
                    var price = res.retail_price;
                    if (variantB64) {
                        try {
                            var vData = JSON.parse(atob(variantB64));
                            if (vData.sale_price) price = vData.sale_price;
                        } catch(err) {}
                    }
                    tr.find('.price-input').val(price);
                    calculateRow(tr);
                }
            });
        } else if (val) {
            tr.find('.product-id-hidden').val(val);
            tr.find('.variant-data-hidden').val('');
            
            $.get('{{ route("get-price") }}', { product_id: val }, function(res) {
                if (res && res.retail_price !== undefined) {
                    tr.find('.price-input').val(res.retail_price);
                    calculateRow(tr);
                }
            });
        }

        if (realId) {
            DirectDcWarehouse.loadWarehousesForRow(tr, realId, tr.find('.row-warehouse-select').val() || $('#warehouseSelect').val());
        }
    });
    // Prevent form submission on Enter key press
    $('#dcForm').on('keydown', function(e) {
        if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
            e.preventDefault();
            return false;
        }
    });
});
</script>
@endsection
