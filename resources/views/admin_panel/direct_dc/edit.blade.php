@extends('admin_panel.layout.app')
@section('content')
<div class="content-wrapper">
    <div class="page-header">
        <h3 class="page-title">Edit Direct Delivery Challan</h3>
    </div>
    <div class="row">
        <div class="col-12 grid-margin stretch-card">
            <div class="card">
                <div class="card-body">
                    <form action="{{ route('direct-dc.update', $dc->id) }}" method="POST" id="dcEditForm" enctype="multipart/form-data">
                        @csrf
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul>
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label>Customer</label>
                                @php
                                    $effCustId = $dc->customer_id ?? ($dc->sale->customer_id ?? null);
                                @endphp
                                <select name="customer_id" class="form-control select2" required>
                                    @foreach($customers as $c)
                                        <option value="{{ $c->id }}" {{ $effCustId == $c->id ? 'selected' : '' }}>{{ $c->customer_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>DC Date</label>
                                <input type="date" name="dc_date" class="form-control" value="{{ \Carbon\Carbon::parse($dc->dc_date)->format('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>DC Number</label>
                                <input type="text" class="form-control" value="{{ $dc->dc_number }}" readonly>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Order No / Ref</label>
                                <input type="text" name="reference_no" class="form-control" value="{{ $dc->reference_no }}">
                            </div>
                            @php
                                $mainStoreId = $mainStoreId ?? (\App\Models\Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? 1);
                                $whList = isset($warehouses) ? $warehouses : \App\Models\Warehouse::orderByRaw("is_shop DESC, id ASC")->get();
                                $selectedWh = ($dc->items->first()->warehouse_id ?? '') ?: $mainStoreId;
                            @endphp
                            <div class="col-md-3 form-group">
                                <label><i class="fas fa-warehouse text-primary me-1"></i> Dispatch Warehouse</label>
                                <select class="form-select fw-semibold" id="warehouseSelect" name="warehouse_id">
                                    @foreach($whList as $wh)
                                        <option value="{{ $wh->id }}" {{ ($selectedWh == $wh->id) ? 'selected' : '' }}>
                                            {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5 form-group">
                                <label>Remarks</label>
                                <input type="text" name="remarks" class="form-control" value="{{ $dc->remarks }}">
                            </div>
                            <div class="col-md-4 form-group">
                                <label>Attachment (Optional)</label>
                                @if(!empty($dc->attachment))
                                    <div class="mb-1">
                                        <a href="{{ asset('uploads/attachments/' . $dc->attachment) }}" target="_blank" class="small text-info fw-bold">
                                            <i class="fas fa-paperclip me-1"></i> View Current File ({{ $dc->attachment }})
                                        </a>
                                    </div>
                                @endif
                                <input type="file" name="attachment" class="form-control">
                            </div>
                        </div>

                        <h5>Items</h5>
                        <table class="table table-bordered" id="itemsTable">
                            <thead>
                                <tr>
                                    <th style="width: 22%;">Product</th>
                                    <th style="width: 9%;" class="text-center">Item Code</th>
                                    <th style="width: 17%;">Location</th>
                                    <th style="width: 9%;">Stock</th>
                                    <th style="width: 8%;">Qty</th>
                                    <th style="width: 12%;">Description</th>
                                    <th style="width: 9%;">Price</th>
                                    <th style="width: 6%;">Discount %</th>
                                    <th style="width: 9%;">Amount</th>
                                    <th style="width: 4%;"><i class="fas fa-trash"></i></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dc->items as $item)
                                <tr>
                                     <td>
                                         @php
                                             $itemColor = !empty($item->color) ? $item->color : optional($item->saleItem)->color;
                                             $vName = '';
                                             if (!empty($itemColor)) {
                                                 $b64 = base64_decode($itemColor, true);
                                                 $vd = $b64 !== false ? json_decode($b64, true) : json_decode($itemColor, true);
                                                 if (is_array($vd) && !empty($vd['name'])) {
                                                     $vName = ' — ' . $vd['name'];
                                                 }
                                             }
                                             $itemWhId = $item->warehouse_id ?: $selectedWh;
                                             $itemBreakdown = $item->warehouse_breakdown ?? '';
                                         @endphp
                                         <select class="form-select product-select" style="width: 100%;">
                                             <option value="{{ $item->product_id }}|variant|{{ $itemColor }}" selected>{{ ($item->product->item_name ?? 'Product') . $vName }}</option>
                                         </select>
                                         <input type="hidden" name="product_id[]" class="product-id-hidden" value="{{ $item->product_id }}">
                                         <input type="hidden" name="color[]" class="variant-data-hidden" value="{{ $itemColor }}">
                                         <input type="hidden" class="size-mode-hidden" value="{{ $item->product->size_mode ?? '' }}">
                                         <input type="hidden" class="pack-qty-hidden" value="{{ $item->product->pieces_per_box ?? 1 }}">
                                     </td>
                                     <td><input type="text" class="form-control item-code-display text-center bg-light font-monospace" readonly value="{{ $item->product->item_code ?? '' }}" placeholder="—" tabindex="-1"></td>
                                     <td class="col-wh">
                                         <div class="d-flex align-items-center gap-1">
                                             <select class="form-select form-select-sm row-warehouse-select fw-semibold" name="row_warehouse_id[]" data-selected="{{ $itemWhId }}" style="font-size:0.75rem; flex: 1; min-width: 0;">
                                                 @foreach($whList as $wh)
                                                     <option value="{{ $wh->id }}" {{ ($itemWhId == $wh->id) ? 'selected' : '' }}>
                                                         {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }}
                                                     </option>
                                                 @endforeach
                                             </select>
                                             <button type="button" class="btn btn-sm btn-outline-primary btn-split-wh px-1 py-0" title="Deliver from Multiple Locations (Shop & Warehouse)">
                                                 <i class="fas fa-boxes" style="font-size: 0.72rem;"></i>
                                             </button>
                                         </div>
                                         <input type="hidden" class="warehouse-breakdown-input" name="warehouse_breakdown[]" value="{{ is_string($itemBreakdown) ? $itemBreakdown : json_encode($itemBreakdown) }}">
                                         <div class="mwh-applied-badge-wrap mt-1" style="display: none;"></div>
                                         <div class="wh-stock-hint text-muted mt-1" style="font-size: 0.65rem; line-height: 1.2; display: none; cursor: pointer;" title="Click to split across warehouses"></div>
                                     </td>
                                     @php
                                         $stockRec = \App\Models\WarehouseStock::where('warehouse_id', $item->warehouse_id ?? 1)
                                             ->where('product_id', $item->product_id)->first();
                                         
                                         $initStock = 0;
                                         if ($stockRec) {
                                             $sizeMode = $item->product ? $item->product->size_mode : '';
                                             $stockTotalPieces = $stockRec->total_pieces;
                                             
                                             if (($sizeMode === 'by_kg' || $sizeMode === 'by_gm') && !empty($itemColor)) {
                                                 $b64 = base64_decode($itemColor, true);
                                                 $vd = $b64 !== false ? json_decode($b64, true) : json_decode($itemColor, true);
                                                 $conv = 0;
                                                 if (is_array($vd)) {
                                                     if (!empty($vd['conv_factor'])) $conv = (float)$vd['conv_factor'];
                                                     elseif (!empty($vd['weight_per_piece'])) $conv = (float)$vd['weight_per_piece'] / 1000.0;
                                                 }
                                                 if ($conv > 0 && isset($vd['unit']) && in_array(strtolower($vd['unit']), ['pcs', 'pc', 'piece'])) {
                                                     $initStock = $stockTotalPieces / $conv;
                                                 } else {
                                                     $initStock = $stockRec->quantity;
                                                 }
                                             } else {
                                                 $initStock = $stockRec->quantity;
                                             }
                                         }
                                     @endphp
                                     <td><input type="text" class="form-control stock-display text-center" readonly tabindex="-1" value="{{ round($initStock, 2) }}"></td>
                                     <td>
                                         @php
                                             $ppb = $item->product ? ($item->product->pieces_per_box > 0 ? $item->product->pieces_per_box : 1) : 1;
                                             $sizeMode = $item->product ? $item->product->size_mode : '';
                                             
                                             $itemBoxes = ($item->boxes !== null && (float)$item->boxes > 0) 
                                                 ? (float)$item->boxes 
                                                 : ((float)$item->delivered_qty > 0 ? (float)$item->delivered_qty : 0);
                                                 
                                             $itemLoose = (float)($item->loose_pieces ?? 0);
                                             
                                             $displayQty = $itemBoxes;
                                             if (($sizeMode === 'by_cartons' || $sizeMode === 'by_size') && $itemLoose > 0) {
                                                 $displayQty = $itemBoxes . '.' . $itemLoose;
                                             }

                                             $itemPrice = ($item->price !== null && (float)$item->price > 0)
                                                 ? (float)$item->price
                                                 : ((float)optional($item->saleItem)->price > 0 ? (float)optional($item->saleItem)->price : 0);
                                         @endphp
                                         <input type="text" class="form-control display-qty-input" required value="{{ $displayQty }}">
                                         <input type="hidden" name="qty[]" class="real-qty-hidden" value="{{ $itemBoxes }}">
                                         <input type="hidden" name="loose_qty[]" class="real-loose-hidden" value="{{ $itemLoose }}">
                                     </td>
                                     <td><input type="text" name="description[]" class="form-control" value="{{ $item->description ?? '' }}" placeholder="Description"></td>
                                     <td><input type="number" step="any" name="price[]" class="form-control price-input" required value="{{ $itemPrice }}"></td>
                                    <td><input type="number" step="any" class="form-control disc-input" value="0"></td>
                                    <td><input type="text" class="form-control amount-display text-end" readonly tabindex="-1"></td>
                                    <td><button type="button" class="btn btn-danger btn-sm remove-row">X</button></td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="mt-2 text-end">
                            <strong>Total Amount: <span id="gridTotal">0.00</span></strong>
                        </div>
                        <button type="button" id="addRow" class="btn btn-info btn-sm mt-2">Add Row</button>
                        
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary">Update DC</button>
                            <a href="{{ route('direct-dc.index') }}" class="btn btn-secondary">Cancel</a>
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
        var amount = 0;

        if (sizeMode === 'by_cartons' || sizeMode === 'by_size') {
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

    const warehouseOptionsHtml = `@foreach($whList as $wh)<option value="{{ $wh->id }}" {{ $wh->id == $selectedWh ? 'selected' : '' }}>{{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ addslashes($wh->warehouse_name) }}</option>@endforeach`;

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
            '<td><input type="text" class="form-control stock-display text-center" readonly tabindex="-1"></td>' +
            '<td><input type="text" class="form-control display-qty-input" required value="1">' +
            '<input type="hidden" name="qty[]" class="real-qty-hidden" value="1">' +
            '<input type="hidden" name="loose_qty[]" class="real-loose-hidden" value="0"></td>' +
            '<td><input type="text" name="description[]" class="form-control" placeholder="Description"></td>' +
            '<td><input type="number" step="any" name="price[]" class="form-control price-input" required value="0"></td>' +
            '<td><input type="number" step="any" class="form-control disc-input" value="0"></td>' +
            '<td><input type="text" class="form-control amount-display text-end" readonly tabindex="-1"></td>' +
            '<td><button type="button" class="btn btn-danger btn-sm remove-row">X</button></td>' +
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

    // Initialize existing rows (stock per warehouse, split badges, fallback prices)
    $('#itemsTable tbody tr').each(function() {
        var tr = $(this);
        var pid = tr.find('.product-id-hidden').val();
        var rowWhId = tr.find('.row-warehouse-select').data('selected') || tr.find('.row-warehouse-select').val();
        if (pid) {
            DirectDcWarehouse.loadWarehousesForRow(tr, pid, rowWhId);
        }

        var rawBd = tr.find('.warehouse-breakdown-input').val();
        if (rawBd && rawBd !== 'null' && rawBd !== '[]') {
            try {
                var parsedBd = JSON.parse(rawBd);
                if (Array.isArray(parsedBd) && parsedBd.length > 1) {
                    tr.data('warehouse_breakdown', parsedBd);
                    DirectDcWarehouse.renderSplitBadge(tr, parsedBd);
                }
            } catch (e) {}
        }

        var price = parseFloat(tr.find('.price-input').val()) || 0;
        if (price === 0 && pid) {
            $.get('{{ route("get-price") }}', { product_id: pid }, function(res) {
                if (res && res.retail_price !== undefined) {
                    var p = res.retail_price;
                    var vdEncoded = tr.find('.variant-data-hidden').val();
                    if (vdEncoded) {
                        try {
                            var vData;
                            try { vData = JSON.parse(atob(vdEncoded)); } catch(e) { vData = JSON.parse(vdEncoded); }
                            if (vData.sale_price) p = vData.sale_price;
                        } catch(e) {}
                    }
                    tr.find('.price-input').val(p);
                    calculateRow(tr);
                }
            });
        } else {
            calculateRow(tr);
        }
    });
    calculateTotal();

    // Prevent form submission on Enter key press
    $('#dcEditForm').on('keydown', function(e) {
        if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
            e.preventDefault();
            return false;
        }
    });
});
</script>
@endsection
