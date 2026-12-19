@extends('admin_panel.layout.app')

@section('content')
<style>
    .premium-card { border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: none; }
    .premium-table thead th { background: #f8fafc; color: #475569; font-weight: 600; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; border-bottom: 2px solid #e2e8f0; }
    .premium-table tbody td { vertical-align: middle; padding: 12px 15px; border-bottom: 1px solid #f1f5f9; }
    .product-title { font-weight: 600; color: #1e293b; margin-bottom: 4px; }
    .stock-badge { font-size: 11px; padding: 4px 8px; border-radius: 6px; font-weight: 600; }
    .qty-display { font-family: monospace; font-size: 14px; font-weight: 600; }
    .input-group-text { background: #f8fafc; color: #64748b; font-weight: 600; border-color: #cbd5e1; }
    .form-control:focus, .form-select:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.1); }
    .wh-stock-hint { font-size: 11px; color: #64748b; cursor: pointer; line-height: 1.35; }
    .wh-stock-hint:hover { color: #2563eb; }
    #extraDcItemsTable { border: 1px solid #dee2e6 !important; }
    #extraDcItemsTable th, #extraDcItemsTable td { border: 1px solid #dee2e6 !important; vertical-align: middle; }
    #extraDcItemsTable .form-control, #extraDcItemsTable .form-select,
    .extra-dc-item-row .select2-container--default .select2-selection--single {
        border: 1px solid #ced4da !important;
        box-shadow: none !important;
        height: 36px !important;
        border-radius: 6px !important;
    }
    .extra-dc-item-row .select2-container--default .select2-selection--single {
        display: flex;
        align-items: center;
    }
    .extra-dc-item-row .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 34px !important;
        font-size: 0.85rem !important;
        font-weight: 500 !important;
    }
    .extra-dc-item-row .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 34px !important;
    }
</style>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card premium-card">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <div>
                        @php
                            $orderDocNo = $sale->invoice_no ?: (($sale->sale_type === 'sales_order' && $sale->sale_status !== 'posted') 
                                ? ('SO-' . str_pad($sale->id, 4, '0', STR_PAD_LEFT)) 
                                : ($sale->sale_type === 'quotation' ? ('QUO-' . str_pad($sale->id, 4, '0', STR_PAD_LEFT)) : ('#' . $sale->id)));
                        @endphp
                        <small class="text-muted">Order: <span class="text-dark fw-bold">{{ $orderDocNo }}</span> | Customer: <span class="text-dark fw-bold">{{ optional($sale->customer_relation)->customer_name ?? 'Walk-in' }}</span></small>
                    </div>
                    <div>
                        <span class="badge bg-light text-dark border"><i class="fas fa-calendar-alt me-1"></i> {{ $sale->created_at->format('d M, Y') }}</span>
                    </div>
                </div>
                <div class="card-body p-0">
                    @if(session('error'))
                        <div class="alert alert-danger m-3 py-2 px-3 small fw-semibold rounded-2">
                            <i class="fas fa-exclamation-triangle me-1"></i> {{ session('error') }}
                        </div>
                    @endif
                    <form action="{{ route('sales.store_dc', $sale->id) }}" method="POST" enctype="multipart/form-data" id="createDcForm" onkeydown="return event.key != 'Enter';">
                        @csrf
                        <div class="row p-3 bg-light border-bottom m-0 g-3">
                            @php
                                $dcCount = \App\Models\DeliveryChallan::where('sale_id', $sale->id)->count() + 1;
                                $baseNo = $sale->invoice_no ?: (($sale->sale_type === 'sales_order' ? 'SO-' : ($sale->sale_type === 'quotation' ? 'QUO-' : '#')) . str_pad($sale->id, 4, '0', STR_PAD_LEFT));
                                $defaultDcNo = $baseNo . '-DC' . str_pad($dcCount, 2, '0', STR_PAD_LEFT);
                                $defaultHeaderWhId = $mainStoreId ?? ($warehouses->first()->id ?? 1);
                            @endphp
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">DC Number</label>
                                <input type="text" name="dc_number" class="form-control" value="{{ $defaultDcNo }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">DC Date</label>
                                <input type="date" name="dc_date" class="form-control" value="{{ date('Y-m-d') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold"><i class="fas fa-warehouse text-primary me-1"></i> Dispatch Location</label>
                                <select class="form-select fw-bold" id="warehouseSelect" name="header_warehouse_id">
                                    @foreach($warehouses as $wh)
                                        <option value="{{ $wh->id }}" {{ $wh->id == $defaultHeaderWhId ? 'selected' : '' }}>
                                            {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table premium-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 32%">Product Details</th>
                                        <th style="width: 220px;">Location</th>
                                        <th class="text-center">Ordered</th>
                                        <th class="text-center">Delivered</th>
                                        <th class="text-center text-danger">Remaining</th>
                                        <th style="width: 190px;">
                                            <div class="d-flex align-items-center justify-content-between gap-1">
                                                <span>Deliver Now</span>
                                                <div class="btn-group btn-group-sm" role="group">
                                                    <button type="button" id="btnDeliverAll" class="btn btn-success py-0 px-2" style="font-size: 11px;" title="Fill remaining qty for all items">
                                                        Deliver All
                                                    </button>
                                                    <button type="button" id="btnClearDeliverAll" class="btn btn-outline-secondary py-0 px-1" style="font-size: 11px;" title="Clear all quantities">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($sale->items as $item)
                                        @php
                                            $variant = [];
                                            if (!empty($item->color)) {
                                                $b64Decoded = base64_decode($item->color, true);
                                                if ($b64Decoded !== false) {
                                                    $json = json_decode($b64Decoded, true);
                                                    if (is_array($json)) $variant = $json;
                                                }
                                                if (empty($variant)) {
                                                    $json = json_decode($item->color, true);
                                                    if (is_array($json)) $variant = $json;
                                                }
                                            }
                                            
                                            $vName = $variant['name'] ?? '';
                                            $vSize = (!empty($variant['size']) && $variant['size'] !== '-') ? $variant['size'] : '';
                                            $vColor = (!empty($variant['color']) && $variant['color'] !== '-') ? $variant['color'] : '';
                                            
                                            $vExtra = [];
                                            if ($vSize) $vExtra[] = $vSize;
                                            if ($vColor) $vExtra[] = $vColor;
                                            $vExtraStr = count($vExtra) > 0 ? ' (' . implode(', ', $vExtra) . ')' : '';

                                            $baseName = $item->product_name ?? optional($item->product)->item_name ?? 'Unknown Item';
                                            $productTitle = $baseName;
                                            if ($vName && strtolower(trim($vName)) !== strtolower(trim($baseName))) {
                                                $productTitle .= ' - ' . $vName;
                                            }
                                            $productTitle .= $vExtraStr;

                                            $sizeMode = $item->size_mode ?? optional($item->product)->size_mode ?? 'by_size';
                                            $vUnit = strtolower($variant['unit'] ?? optional(optional($item->product)->unit)->name ?? '');
                                            
                                            // INFER UNIT FROM PRICE RATIO
                                            if (empty($variant['unit']) && !in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces']) && in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
                                                $grossTotal = (float)$item->total + (float)$item->discount_amount;
                                                $basePricePerUnit = ($item->total_pieces > 0) ? ($grossTotal / $item->total_pieces) : 0;
                                                $storedPrice = (float) $item->price;
                                                $wtConvForInference = (float)($variant['conv_factor'] ?? $item->pieces_per_box ?? 1);
                                                if ($wtConvForInference <= 0) $wtConvForInference = 1;
                                                
                                                if ($storedPrice > 0 && $basePricePerUnit > 0) {
                                                    $ratio = round($storedPrice / $basePricePerUnit, 4);
                                                    if (abs($ratio - $wtConvForInference) < 0.001) {
                                                        $vUnit = 'pcs';
                                                    } elseif ($sizeMode === 'by_feet' && abs($ratio - (1 / 12)) < 0.001) {
                                                        $vUnit = 'in';
                                                    } elseif (abs($ratio - 0.001) < 0.0001) {
                                                        $vUnit = ($sizeMode === 'by_meter') ? 'mm' : 'gm';
                                                    } elseif (abs($ratio - 1) < 0.001) {
                                                        $vUnit = ($sizeMode === 'by_meter') ? 'mtr' : (($sizeMode === 'by_feet') ? 'ft' : 'kg');
                                                    }
                                                }
                                            }

                                            $dispQtyFactor = 1;
                                            $dispUnit = 'Pcs';
                                            if (in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
                                                if (in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces'])) {
                                                    $dispUnit = 'Pcs';
                                                    $wtConv = (float)($variant['conv_factor'] ?? $item->pieces_per_box ?? 1);
                                                    if ($wtConv <= 0) $wtConv = 1;
                                                    $dispQtyFactor = 1 / $wtConv;
                                                } elseif (in_array($vUnit, ['in', 'inch', 'inches'])) {
                                                    $dispUnit = 'In';
                                                    $dispQtyFactor = 12;
                                                } elseif (in_array($vUnit, ['mm'])) {
                                                    $dispUnit = 'Mm';
                                                    $dispQtyFactor = 1000;
                                                } elseif (in_array($vUnit, ['gm', 'g'])) {
                                                    $dispUnit = 'Gm';
                                                    $dispQtyFactor = 1000;
                                                } else {
                                                    $dispUnit = $sizeMode === 'by_meter' ? 'Mtr' : ($sizeMode === 'by_feet' ? 'Ft' : 'Kg');
                                                }
                                            } elseif ($sizeMode === 'by_cartons') {
                                                $dispUnit = 'Ctn';
                                            } elseif ($sizeMode === 'by_box' || $sizeMode === 'by_boxes') {
                                                $dispUnit = 'Box';
                                            }
                                            
                                            $rawOrdered = (float) $item->total_pieces * $dispQtyFactor;
                                            $rawDelivered = (float) $item->delivered_qty * $dispQtyFactor;
                                            $rawRemaining = (float) $item->remaining_qty * $dispQtyFactor;
                                            
                                            $ordered = $rawOrdered == (int)$rawOrdered ? (int)$rawOrdered : number_format($rawOrdered, 3, '.', '');
                                            $delivered = $rawDelivered == (int)$rawDelivered ? (int)$rawDelivered : number_format($rawDelivered, 3, '.', '');
                                            $remaining = $rawRemaining == (int)$rawRemaining ? (int)$rawRemaining : number_format($rawRemaining, 3, '.', '');

                                            $selectedWhId = (int) ($item->warehouse_id ?: $defaultHeaderWhId);
                                            $whStockMap = $item->product_id ? ($productWhStocks[$item->product_id] ?? []) : [];

                                            // Selected warehouse stock in display unit
                                            $selBaseStock = (float) ($whStockMap[$selectedWhId] ?? 0);
                                            $rawStock = $selBaseStock * $dispQtyFactor;
                                            $availStr = $rawStock == (int)$rawStock ? (int)$rawStock : number_format($rawStock, 2, '.', '');
                                            $stockColor = $rawStock >= $rawRemaining ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle';

                                            // Build warehouse list payload for JS modal
                                            $whModalPayload = [];
                                            $hintParts = [];
                                            foreach ($warehouses as $wh) {
                                                $wBase = (float) ($whStockMap[$wh->id] ?? 0);
                                                $wDisp = $wBase * $dispQtyFactor;
                                                $wDispFmt = $wDisp == (int)$wDisp ? (int)$wDisp : round($wDisp, 2);
                                                $whModalPayload[] = [
                                                    'warehouse_id' => $wh->id,
                                                    'warehouse_name' => $wh->warehouse_name,
                                                    'is_shop' => (int) ($wh->is_shop ?? 0),
                                                    'stock' => $wDispFmt,
                                                    'base_stock' => $wBase,
                                                ];
                                                $icon = $wh->is_shop ? '🏪' : '🏢';
                                                $shortName = trim(str_replace('WAREHOUSE', 'WH', $wh->warehouse_name));
                                                $colorCls = $wDisp > 0 ? 'text-primary fw-bold font-monospace' : 'text-danger font-monospace';
                                                $hintParts[] = "{$icon} {$shortName}: <span class=\"{$colorCls}\">{$wDispFmt} {$dispUnit}</span>";
                                            }
                                        @endphp
                                    <tr class="dc-item-row"
                                        data-item-id="{{ $item->id }}"
                                        data-product-id="{{ $item->product_id }}"
                                        data-product-name="{{ $productTitle }}"
                                        data-product-code="{{ optional($item->product)->item_code ?? '—' }}"
                                        data-price="{{ (float) $item->price }}"
                                        data-disp-unit="{{ $dispUnit }}"
                                        data-disp-factor="{{ $dispQtyFactor }}"
                                        data-remaining="{{ $rawRemaining }}"
                                        data-warehouses='@json($whModalPayload)'>
                                        <td>
                                            <div class="product-title">{{ $productTitle }}</div>
                                            @if(optional($item->product)->item_code)
                                                <span class="badge bg-light text-secondary border font-monospace mt-1" style="font-size: 11px;">{{ $item->product->item_code }}</span>
                                            @endif
                                            <div class="stock-badge {{ $stockColor }} d-inline-block mt-1">
                                                <i class="fas fa-cubes me-1"></i> Stock Available: <span class="row-avail-val">{{ $availStr }}</span> {{ $dispUnit }}
                                            </div>
                                            @if(count($warehouses) > 1 && $item->product_id)
                                                <div class="wh-stock-hint mt-1" title="Click to split delivery across locations">
                                                    {!! implode(' | ', $hintParts) !!}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-1">
                                                <select class="form-select form-select-sm row-warehouse-select fw-semibold"
                                                        name="dc_warehouse_id[{{ $item->id }}]"
                                                        style="font-size: 0.78rem; flex: 1; min-width: 0;"
                                                        {{ $rawRemaining <= 0 ? 'disabled' : '' }}>
                                                    @foreach($warehouses as $wh)
                                                        @php
                                                            $optBase = (float) ($whStockMap[$wh->id] ?? 0);
                                                            $optDisp = $optBase * $dispQtyFactor;
                                                            $optFmt = $optDisp == (int)$optDisp ? (int)$optDisp : round($optDisp, 2);
                                                        @endphp
                                                        <option value="{{ $wh->id }}"
                                                                data-stock="{{ $optDisp }}"
                                                                {{ $wh->id == $selectedWhId ? 'selected' : '' }}>
                                                            {{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ $wh->warehouse_name }} ({{ $optFmt }} {{ $dispUnit }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary btn-split-wh px-2 py-1"
                                                        title="Deliver from Multiple Locations (Shop & Warehouse)"
                                                        {{ ($rawRemaining <= 0 || !$item->product_id) ? 'disabled' : '' }}>
                                                    <i class="fas fa-boxes" style="font-size: 0.75rem;"></i>
                                                </button>
                                            </div>
                                            <input type="hidden" class="warehouse-breakdown-input" name="dc_warehouse_breakdown[{{ $item->id }}]" value="">
                                            <div class="mwh-applied-badge-wrap mt-1" style="display: none;"></div>
                                        </td>
                                        <td class="text-center text-muted qty-display">{{ $ordered }}</td>
                                        <td class="text-center text-primary qty-display">{{ $delivered }}</td>
                                        <td class="text-center text-danger qty-display">{{ $remaining }}</td>
                                        <td>
                                            @if($rawRemaining > 0)
                                                <div class="input-group input-group-sm">
                                                    <input type="number" name="dc_qty[{{ $item->id }}]" 
                                                        class="form-control text-end fw-bold dc-qty-input" 
                                                        max="{{ $rawRemaining }}" min="0" step="any"
                                                        placeholder="0">
                                                    <span class="input-group-text">{{ $dispUnit }}</span>
                                                </div>
                                            @else
                                                <div class="text-center">
                                                    <span class="badge bg-success w-100 py-2"><i class="fas fa-check"></i> Delivered</span>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- ADDITIONAL NEW ITEMS SECTION --}}
                        <div class="border-top bg-white">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 bg-light border-bottom flex-wrap gap-2">
                                <div>
                                    <span class="fw-bold text-dark" style="font-size: 0.85rem;">
                                        <i class="fas fa-plus-circle text-primary me-1"></i> Additional New Items (Optional)
                                    </span>
                                    <small class="text-muted ms-2 d-none d-md-inline" style="font-size: 0.75rem;">
                                        Naye items add karein jo order mein pehle se nahi the (Order aur DC dono mein include honge)
                                    </small>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1" id="extraItemsBadge" style="display: none; font-size: 0.75rem;">
                                        <span id="extraItemsCount">0</span> Added &bull; PKR <span id="extraItemsTotal">0.00</span>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-primary fw-bold px-3" id="btnAddExtraDcItem">
                                        <i class="fas fa-plus me-1"></i> Add New Item
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive p-3 pt-2" id="extraDcItemsWrap" style="display: none;">
                                <table class="table table-hover table-bordered align-middle mb-0" id="extraDcItemsTable" style="font-size: 0.84rem;">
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
                                    <tbody id="extraDcItemsBody"></tbody>
                                </table>
                            </div>
                        </div>

                        <div class="p-4 bg-light border-top">
                            <div class="row align-items-end">
                                <div class="col-md-6">
                                    <label class="fw-bold text-muted mb-2" style="font-size: 12px; text-transform: uppercase;">Remarks / Note</label>
                                    <input type="text" name="remarks" class="form-control" placeholder="Enter any additional notes for this delivery challan (optional)...">
                                </div>
                                <div class="col-md-6 mt-3 mt-md-0">
                                    <label class="fw-bold text-muted mb-2" style="font-size: 12px; text-transform: uppercase;">Attachment</label>
                                    <input type="file" name="attachment" class="form-control">
                                </div>
                                <div class="col-md-12 text-end mt-4">
                                    <a href="{{ route('sales_orders.index') }}" class="btn btn-light border fw-bold me-2 px-4">Cancel</a>
                                    <button type="submit" 
                                            class="btn btn-primary fw-bold px-4 shadow-sm"
                                            data-confirm="true"
                                            data-confirm-title="Confirm Delivery Challan?"
                                            data-confirm-text="Are you sure you want to dispatch and generate this Delivery Challan?"
                                            data-confirm-btn="<i class='fas fa-truck me-1'></i> Yes, Generate DC">
                                        <i class="fas fa-save me-1"></i> Confirm DC
                                    </button>
                                </div>
                            </div>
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
<script>
$(document).ready(function() {
    let $activeDcRow = null;

    function formatQtyDisplay(val) {
        const num = parseFloat(val) || 0;
        return num === Math.floor(num) ? String(num) : parseFloat(num.toFixed(3)).toString();
    }

    function refreshRowStockBadge($row) {
        const $sel = $row.find('.row-warehouse-select');
        const $opt = $sel.find('option:selected');
        const stockVal = parseFloat($opt.data('stock')) || 0;
        const remaining = parseFloat($row.data('remaining')) || 0;
        const $badge = $row.find('.stock-badge');

        $row.find('.row-avail-val').text(formatQtyDisplay(stockVal));
        if (stockVal >= remaining) {
            $badge.removeClass('bg-danger-subtle text-danger border-danger-subtle')
                  .addClass('bg-success-subtle text-success border-success-subtle');
        } else {
            $badge.removeClass('bg-success-subtle text-success border-success-subtle')
                  .addClass('bg-danger-subtle text-danger border-danger-subtle');
        }
    }

    function clearRowBreakdown($row) {
        $row.find('.warehouse-breakdown-input').val('');
        $row.removeData('warehouse_breakdown');
        $row.find('.mwh-applied-badge-wrap').html('').hide();
    }

    function showMwhModal() {
        const modalEl = document.getElementById('multiWarehouseModal');
        if (!modalEl) return;
        if (typeof $(modalEl).modal === 'function') {
            $(modalEl).modal('show');
        } else if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    function hideMwhModal() {
        const modalEl = document.getElementById('multiWarehouseModal');
        if (!modalEl) return;
        if (typeof $(modalEl).modal === 'function') {
            $(modalEl).modal('hide');
        } else if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    }

    // Header Dispatch Location syncs all rows
    $('#warehouseSelect').on('change', function() {
        const whId = $(this).val();
        $('.dc-item-row').each(function() {
            const $row = $(this);
            const $sel = $row.find('.row-warehouse-select');
            if (!$sel.prop('disabled')) {
                $sel.val(whId);
                clearRowBreakdown($row);
                refreshRowStockBadge($row);
            }
        });
        $('.extra-dc-item-row').each(function() {
            const $row = $(this);
            $row.find('.row-warehouse-select').val(whId);
            clearRowBreakdown($row);
            const pid = $row.find('.extra-product-id').val();
            if (pid) {
                loadWarehousesForExtraRow($row, pid, whId);
            }
        });
    });

    // Row warehouse change updates stock badge & clears split
    $(document).on('change', '.dc-item-row .row-warehouse-select', function() {
        const $row = $(this).closest('.dc-item-row');
        clearRowBreakdown($row);
        refreshRowStockBadge($row);
    });

    $(document).on('change', '.extra-dc-item-row .row-warehouse-select', function() {
        const $row = $(this).closest('.extra-dc-item-row');
        clearRowBreakdown($row);
        const cached = $row.data('product_warehouses');
        if (cached && Array.isArray(cached)) {
            renderExtraWarehouseState($row, cached, $(this).val());
        } else {
            const pid = $row.find('.extra-product-id').val();
            if (pid) loadWarehousesForExtraRow($row, pid, $(this).val());
        }
    });

    // Open Multi-Warehouse Allocation Modal (works for both Order DC rows and New Extra Item rows)
    $(document).on('click', '.btn-split-wh, .wh-stock-hint, .mwh-applied-badge', function() {
        const $orderRow = $(this).closest('.dc-item-row');
        const $extraRow = $(this).closest('.extra-dc-item-row');
        const isExtra = $extraRow.length > 0;
        const $row = isExtra ? $extraRow : $orderRow;
        if ($row.length === 0) return;

        const pid = isExtra ? $row.find('.extra-product-id').val() : $row.data('product-id');
        if (!pid) {
            if (isExtra) {
                Swal.fire({ icon: 'warning', title: 'Select Product', text: 'Pehle is row mein product select karein.' });
            }
            return;
        }

        const remaining = isExtra ? null : (parseFloat($row.data('remaining')) || 0);
        if (!isExtra && remaining <= 0) return;

        $activeDcRow = $row;
        const prodName = isExtra
            ? ($row.find('.extra-product-select option:selected').text().trim() || 'Selected Product')
            : ($row.data('product-name') || 'Product');
        const prodCode = isExtra ? ($row.find('.extra-sku-hidden').val() || '—') : ($row.data('product-code') || '—');
        const price = isExtra ? (parseFloat($row.find('.extra-price-input').val()) || 0) : (parseFloat($row.data('price')) || 0);
        const dispUnit = isExtra ? ($row.find('.extra-unit-hidden').val() || 'Pcs') : ($row.data('disp-unit') || 'Pcs');
        const currentQty = isExtra ? (parseFloat($row.find('.extra-qty-input').val()) || 0) : (parseFloat($row.find('.dc-qty-input').val()) || 0);
        const currentWhId = $row.find('.row-warehouse-select').val();

        let existingBreakdown = null;
        const rawBd = $row.find('.warehouse-breakdown-input').val();
        if (rawBd) {
            try { existingBreakdown = JSON.parse(rawBd); } catch (e) {}
        }

        const needed = isExtra ? (currentQty > 0 ? currentQty : 1) : (currentQty > 0 ? Math.min(currentQty, remaining) : remaining);
        $('#mwhProductName').text(prodName);
        $('#mwhProductCode').text(prodCode);
        $('#mwhProductMeta').text(
            isExtra
                ? `Rate: Rs. ${price.toLocaleString('en-US', {minimumFractionDigits: 2})} | Unit: ${dispUnit.toUpperCase()}`
                : `Rate: Rs. ${price.toLocaleString('en-US', {minimumFractionDigits: 2})} | Remaining: ${formatQtyDisplay(remaining)} ${dispUnit}`
        );
        if (isExtra) {
            $('#mwhTotalQty').val(needed).removeAttr('max');
        } else {
            $('#mwhTotalQty').val(needed).attr('max', remaining);
        }
        $('#mwhUnitLabel').text(dispUnit.toUpperCase());

        const populateModalTable = function(whList) {
            let html = '';
            const sortedWhs = [...whList].sort((a, b) => (b.is_shop || 0) - (a.is_shop || 0));
            const meta = isExtra ? getExtraRowMeta($row) : null;

            sortedWhs.forEach(function(wh, idx) {
                const isShop = wh.is_shop == 1;
                const icon = isShop ? '🏪' : '🏢';
                const typeBadge = isShop
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle px-1" style="font-size: 0.65rem;">SHOP / STORE</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-1" style="font-size: 0.65rem;">GODOWN / WH</span>';
                const stockInfo = isExtra ? computeExtraWarehouseStock(wh, meta) : { val: parseFloat(wh.stock) || 0, label: `${formatQtyDisplay(parseFloat(wh.stock) || 0)} ${dispUnit}` };
                const stockVal = stockInfo.val;
                const stockBadge = `<span class="badge ${stockVal > 0 ? 'bg-success' : 'bg-danger'} text-white fw-bold px-2 py-1" style="font-size: 0.78rem;">${stockInfo.label}</span>`;

                let initVal = '';
                if (existingBreakdown && Array.isArray(existingBreakdown)) {
                    const found = existingBreakdown.find(a => (a.wh_id == wh.warehouse_id || a.warehouse_id == wh.warehouse_id));
                    if (found && parseFloat(found.qty) > 0) initVal = parseFloat(found.qty);
                } else if (wh.warehouse_id == currentWhId && currentQty > 0) {
                    initVal = currentQty;
                }

                html += `
                    <tr>
                        <td class="text-center text-muted small">${idx + 1}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span style="font-size: 1.05rem;">${icon}</span>
                                <div>
                                    <strong class="text-dark d-block" style="font-size: 0.85rem;">${wh.warehouse_name}</strong>
                                    ${typeBadge}
                                </div>
                            </div>
                        </td>
                        <td class="text-center">${stockBadge}</td>
                        <td>
                            <input type="number" step="any" min="0" class="form-control form-control-sm text-center fw-bold mwh-wh-input"
                                   data-wh-id="${wh.warehouse_id}"
                                   data-wh-name="${wh.warehouse_name}"
                                   data-wh-stock="${stockVal}"
                                   value="${initVal}"
                                   placeholder="0">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-xs btn-outline-secondary mwh-btn-max py-0 px-2" data-stock="${stockVal}" title="Fill available stock">Max</button>
                        </td>
                    </tr>
                `;
            });
            $('#mwhWarehousesBody').html(html);
            updateMwhCalculation();
            showMwhModal();
        };

        if (isExtra) {
            const cached = $row.data('product_warehouses');
            if (cached && Array.isArray(cached) && cached.length > 0) {
                populateModalTable(cached);
            } else {
                $('#mwhWarehousesBody').html('<tr><td colspan="5" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin me-1"></i> Loading warehouses...</td></tr>');
                showMwhModal();
                $.get('{{ route('warehouses.get') }}', { product_id: pid }).done(function(whs) {
                    const validWhs = Array.isArray(whs) ? whs : [];
                    $row.data('product_warehouses', validWhs);
                    populateModalTable(validWhs);
                });
            }
        } else {
            populateModalTable($row.data('warehouses') || []);
        }
    });

    function updateMwhCalculation() {
        const needed = parseFloat($('#mwhTotalQty').val()) || 0;
        let allocated = 0;
        $('.mwh-wh-input').each(function() {
            allocated += parseFloat($(this).val()) || 0;
        });
        const rem = needed - allocated;
        $('#mwhDispNeeded').text(formatQtyDisplay(needed));
        $('#mwhDispAllocated').text(formatQtyDisplay(allocated));
        $('#mwhDispRemaining').text(formatQtyDisplay(Math.max(0, rem)));

        const $badge = $('#mwhStatusBadge');
        if (allocated <= 0) {
            $badge.removeClass('bg-success bg-warning text-dark').addClass('bg-secondary text-white').text('Enter Quantities');
        } else if (Math.abs(rem) < 0.0001) {
            $badge.removeClass('bg-secondary bg-warning text-dark').addClass('bg-success text-white').text('Matched');
        } else {
            $badge.removeClass('bg-secondary bg-success').addClass('bg-warning text-dark').text('Allocated: ' + formatQtyDisplay(allocated));
        }
    }

    $(document).on('input', '.mwh-wh-input, #mwhTotalQty', updateMwhCalculation);

    $(document).on('click', '.mwh-btn-max', function() {
        const stock = parseFloat($(this).data('stock')) || 0;
        $(this).closest('tr').find('.mwh-wh-input').val(stock > 0 ? stock : 0).trigger('input');
    });

    $(document).on('click', '#mwhBtnAutoDistribute', function() {
        let remaining = parseFloat($('#mwhTotalQty').val()) || 0;
        $('.mwh-wh-input').each(function() {
            const avail = Math.max(0, parseFloat($(this).data('wh-stock')) || 0);
            if (remaining > 0 && avail > 0) {
                const give = Math.min(remaining, avail);
                $(this).val(give);
                remaining -= give;
            } else {
                $(this).val('');
            }
        });
        if (remaining > 0) {
            const $first = $('.mwh-wh-input').first();
            $first.val((parseFloat($first.val()) || 0) + remaining);
        }
        updateMwhCalculation();
    });

    $(document).on('click', '#mwhBtnApply', function() {
        if (!$activeDcRow) {
            hideMwhModal();
            return;
        }
        const isExtra = $activeDcRow.hasClass('extra-dc-item-row');
        const maxRemaining = isExtra ? null : (parseFloat($activeDcRow.data('remaining')) || 0);
        const allocations = [];
        let totalAllocated = 0;

        $('.mwh-wh-input').each(function() {
            const qty = parseFloat($(this).val()) || 0;
            const whId = $(this).data('wh-id');
            const whName = $(this).data('wh-name');
            const whStock = parseFloat($(this).data('wh-stock')) || 0;
            if (qty > 0) {
                allocations.push({ wh_id: whId, warehouse_id: whId, wh_name: whName, warehouse_name: whName, wh_stock: whStock, qty: qty });
                totalAllocated += qty;
            }
        });

        if (allocations.length === 0) {
            Swal.fire({ icon: 'warning', title: 'Quantity Required', text: 'Kam az kam aik warehouse / location mein delivery quantity enter karein.' });
            return;
        }
        if (!isExtra && totalAllocated > maxRemaining + 0.0001) {
            Swal.fire({ icon: 'error', title: 'Exceeds Remaining', text: `Total allocated (${formatQtyDisplay(totalAllocated)}) remaining quantity (${formatQtyDisplay(maxRemaining)}) se zyada nahi ho sakti.` });
            return;
        }

        const firstAlloc = allocations[0];
        if (isExtra) {
            const cached = $activeDcRow.data('product_warehouses');
            if (cached && Array.isArray(cached)) {
                renderExtraWarehouseState($activeDcRow, cached, firstAlloc.wh_id);
            } else {
                $activeDcRow.find('.row-warehouse-select').val(firstAlloc.wh_id);
            }
            $activeDcRow.find('.extra-qty-input').val(formatQtyDisplay(totalAllocated));
            calculateExtraRow($activeDcRow);
        } else {
            $activeDcRow.find('.row-warehouse-select').val(firstAlloc.wh_id);
            $activeDcRow.find('.dc-qty-input').val(formatQtyDisplay(totalAllocated));
            refreshRowStockBadge($activeDcRow);
        }

        if (allocations.length > 1) {
            $activeDcRow.find('.warehouse-breakdown-input').val(JSON.stringify(allocations));
            $activeDcRow.data('warehouse_breakdown', allocations);

            const badgesHtml = allocations.map(a => {
                const sName = (a.wh_name || '').replace('WAREHOUSE', 'WH').trim();
                return `<span class="badge bg-primary text-white border me-1 px-1 py-0" style="font-size:0.65rem;">${sName}: <b>${formatQtyDisplay(a.qty)}</b></span>`;
            }).join('');

            $activeDcRow.find('.mwh-applied-badge-wrap').html(`
                <div class="mwh-applied-badge d-flex flex-wrap align-items-center gap-1 mt-1 p-1 bg-light rounded border border-primary-subtle" style="font-size:0.68rem; cursor:pointer;" title="Click to edit multi-location allocation">
                    <span class="text-primary fw-bold"><i class="fas fa-boxes me-1"></i>Split:</span>
                    ${badgesHtml}
                </div>
            `).show();
        } else {
            clearRowBreakdown($activeDcRow);
        }

        hideMwhModal();
    });

    // ================= ADDITIONAL NEW ITEMS LOGIC =================
    const extraWarehouseOptionsHtml = `@foreach($warehouses as $wh)<option value="{{ $wh->id }}" {{ $wh->id == $defaultHeaderWhId ? 'selected' : '' }}>{{ $wh->is_shop ? '🏪 ' : '🏢 ' }}{{ addslashes($wh->warehouse_name) }}</option>@endforeach`;
    const saleCustomerId = {{ (int) ($sale->customer_id ?? 0) }};
    let extraRowIdx = 0;

    function getExtraRowMeta($row) {
        const sizeMode = ($row.find('.extra-size-mode').val() || '').toLowerCase();
        const ppb = parseFloat($row.find('.extra-pack-qty').val()) || 1;
        let convFactor = 0;
        let unit = ($row.find('.extra-unit-hidden').val() || '').toLowerCase();
        const vdEncoded = $row.find('.extra-variant-data').val();
        if (vdEncoded) {
            try {
                let vd;
                try { vd = JSON.parse(atob(vdEncoded)); } catch (e) { vd = JSON.parse(vdEncoded); }
                if (vd && typeof vd === 'object') {
                    if (vd.unit) unit = vd.unit.toLowerCase();
                    if (vd.conv_factor && parseFloat(vd.conv_factor) > 0) {
                        convFactor = parseFloat(vd.conv_factor);
                    } else if (vd.weight_per_piece && parseFloat(vd.weight_per_piece) > 0) {
                        convFactor = parseFloat(vd.weight_per_piece) / 1000.0;
                    }
                }
            } catch (ex) {}
        }
        return { sizeMode, ppb, convFactor, unit };
    }

    function computeExtraWarehouseStock(wh, meta) {
        const rawBase = parseFloat(wh.stock) || 0;
        const sm = wh.size_mode || meta.sizeMode;
        const ppb = parseFloat(wh.ppb) || meta.ppb || 1;
        const u = meta.unit;

        if ((sm === 'by_cartons' || sm === 'by_box' || sm === 'by_size') && ppb > 1) {
            if (u === 'pcs' || u === 'pc' || u === 'piece' || u === 'pieces') {
                return { val: rawBase, label: formatQtyDisplay(rawBase) + ' Pcs' };
            }
            const sign = rawBase < 0 ? '-' : '';
            const absVal = Math.abs(rawBase);
            const boxes = Math.floor(absVal / ppb);
            const loose = Math.round((absVal % ppb) * 100) / 100;
            const disp = loose > 0 ? `${sign}${boxes}.${loose}` : `${sign}${boxes}`;
            return { val: parseFloat(disp) || 0, label: disp + (sm === 'by_box' ? ' Box' : ' Ctn') };
        }

        if (sm === 'by_kg' || sm === 'by_gm' || sm === 'by_meter' || sm === 'by_feet') {
            if ((u === 'pcs' || u === 'pc' || u === 'piece' || u === 'pieces') && meta.convFactor > 0) {
                const pcs = Math.round(rawBase / meta.convFactor);
                return { val: pcs, label: `${pcs} Pcs (${rawBase.toFixed(2)} Kg)` };
            }
            if (u === 'gm' || u === 'g') {
                const gm = rawBase * 1000;
                return { val: gm, label: formatQtyDisplay(gm) + ' Gm' };
            }
            if (u === 'mm') {
                const mm = rawBase * 1000;
                return { val: mm, label: formatQtyDisplay(mm) + ' mm' };
            }
            if (u === 'in' || u === 'inch' || u === 'inches') {
                const inches = rawBase * 12;
                return { val: inches, label: formatQtyDisplay(inches) + ' In' };
            }
            const unitTxt = sm === 'by_meter' ? 'Mtr' : (sm === 'by_feet' ? 'Ft' : 'Kg');
            return { val: rawBase, label: `${formatQtyDisplay(rawBase)} ${unitTxt}` };
        }

        return { val: rawBase, label: formatQtyDisplay(rawBase) };
    }

    function renderExtraWarehouseState($row, warehouses, preferredWhId) {
        const sortedWhs = [...warehouses].sort((a, b) => (b.is_shop || 0) - (a.is_shop || 0));
        const meta = getExtraRowMeta($row);
        const $sel = $row.find('.row-warehouse-select');
        const currentSel = preferredWhId || $sel.val() || $('#warehouseSelect').val() || (sortedWhs[0] ? sortedWhs[0].warehouse_id : '');

        let optsHtml = '';
        let hintItems = [];
        let matched = null;

        sortedWhs.forEach(function(w) {
            const info = computeExtraWarehouseStock(w, meta);
            const icon = w.is_shop == 1 ? '🏪' : '🏢';
            const isSelected = String(w.warehouse_id) === String(currentSel);
            if (isSelected) matched = { w, info };

            optsHtml += `<option value="${w.warehouse_id}" data-stock="${info.val}" data-label="${info.label}" ${isSelected ? 'selected' : ''}>${icon} ${w.warehouse_name} (${info.label})</option>`;
            const shortName = (w.warehouse_name || '').replace('WAREHOUSE', 'WH').trim();
            const colorCls = (parseFloat(w.stock) || 0) > 0 ? 'text-primary fw-bold font-monospace' : 'text-danger font-monospace';
            hintItems.push(`${icon} ${shortName}: <span class="${colorCls}">${info.label}</span>`);
        });

        $sel.html(optsHtml);
        if (currentSel) $sel.val(currentSel);
        if (!matched && sortedWhs.length > 0) {
            const firstInfo = computeExtraWarehouseStock(sortedWhs[0], meta);
            matched = { w: sortedWhs[0], info: firstInfo };
            $sel.val(sortedWhs[0].warehouse_id);
        }

        if (matched) {
            $row.find('.extra-stock-display').val(matched.info.label);
        }
        if (sortedWhs.length > 1) {
            $row.find('.wh-stock-hint').html(hintItems.join(' | ')).show();
        } else {
            $row.find('.wh-stock-hint').hide();
        }
    }

    function loadWarehousesForExtraRow($row, productId, preferredWhId) {
        if (!productId) return;
        const cached = $row.data('product_warehouses');
        if (cached && Array.isArray(cached) && cached.length > 0 && !preferredWhId) {
            renderExtraWarehouseState($row, cached, $row.find('.row-warehouse-select').val());
            return;
        }
        $.get('{{ route('warehouses.get') }}', { product_id: productId }).done(function(warehouses) {
            const validWhs = Array.isArray(warehouses) ? warehouses : [];
            $row.data('product_warehouses', validWhs);
            renderExtraWarehouseState($row, validWhs, preferredWhId);
        });
    }

    function computeExtraDispFactor(data, variantObj) {
        const sizeMode = (data.size_mode || '').toLowerCase();
        const ppb = parseFloat(data.pieces_per_box) || 1;
        const vUnit = ((variantObj && variantObj.unit) || data.unit_name || '').toLowerCase().trim();

        if (['by_kg', 'by_gm', 'by_meter', 'by_feet'].includes(sizeMode)) {
            if (['pcs', 'pc', 'piece', 'pieces'].includes(vUnit)) {
                const wtConv = parseFloat(variantObj && variantObj.conv_factor) || ppb || 1;
                return wtConv > 0 ? (1 / wtConv) : 1;
            }
            if (['in', 'inch', 'inches'].includes(vUnit)) return 12;
            if (['mm', 'millimeter', 'millimeters', 'gm', 'g'].includes(vUnit)) return 1000;
            if (variantObj && parseFloat(variantObj.conv_factor) > 0) {
                return 1 / parseFloat(variantObj.conv_factor);
            }
            return 1;
        }
        return 1;
    }

    function calculateExtraRow($tr) {
        const qtyStr = ($tr.find('.extra-qty-input').val() || '').toString().trim();
        const rawQty = parseFloat(qtyStr) || 0;
        const price = parseFloat($tr.find('.extra-price-input').val()) || 0;
        const disc = parseFloat($tr.find('.extra-disc-input').val()) || 0;
        const sizeMode = ($tr.find('.extra-size-mode').val() || '').toLowerCase();
        const u = ($tr.find('.extra-unit-hidden').val() || '').toLowerCase();
        const isPcsUnit = ['pcs', 'pc', 'piece', 'pieces'].includes(u);

        let realQty = rawQty;
        let looseQty = 0;
        let amount = 0;

        if ((sizeMode === 'by_cartons' || sizeMode === 'by_box' || sizeMode === 'by_size') && !isPcsUnit) {
            const packQty = parseFloat($tr.find('.extra-pack-qty').val()) || 1;
            if (qtyStr.includes('.')) {
                const parts = qtyStr.split('.');
                const boxes = parseInt(parts[0]) || 0;
                const loose = parseInt(parts[1]) || 0;
                realQty = boxes;
                looseQty = loose;
                const piecePrice = packQty > 0 ? (price / packQty) : price;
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
        if (amount < 0) amount = 0;

        $tr.find('.extra-real-qty').val(realQty);
        $tr.find('.extra-real-loose').val(looseQty);
        $tr.find('.extra-amount-display').val(amount.toFixed(2));
        updateExtraTotals();
    }

    function updateExtraTotals() {
        let count = 0;
        let grandTotal = 0;
        $('#extraDcItemsBody tr.extra-dc-item-row').each(function() {
            const $row = $(this);
            const total = parseFloat($row.find('.extra-amount-display').val()) || 0;
            count++;
            grandTotal += total;
        });

        if (count > 0) {
            $('#extraDcItemsWrap').show();
            $('#extraItemsBadge').show();
            $('#extraItemsCount').text(count);
            $('#extraItemsTotal').text(grandTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        } else {
            $('#extraDcItemsWrap').hide();
            $('#extraItemsBadge').hide();
        }
    }

    function initExtraProductSelect2($el) {
        $el.select2({
            placeholder: 'Select Product...',
            allowClear: true,
            width: '100%',
            ajax: {
                url: '{{ route("products.ajax.search") }}',
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return { term: params.term, page: params.page || 1 };
                },
                processResults: function(data, params) {
                    params.page = params.page || 1;
                    const filtered = (data.results || []).filter(item => !item.is_set);
                    return {
                        results: filtered,
                        pagination: { more: data.pagination && data.pagination.more }
                    };
                },
                cache: true
            },
            minimumInputLength: 0,
            escapeMarkup: function(m) { return m; },
            templateResult: function(repo) {
                if (repo.loading) return repo.text;
                const stock = repo.stock !== undefined ? repo.stock : 0;
                const sku = repo.sku || 'N/A';
                const stockVal = parseFloat(repo.stock_pieces !== undefined ? repo.stock_pieces : repo.stock) || 0;
                const badgeClass = stockVal > 0 ? 'bg-success' : 'bg-danger';
                return $(`
                    <div class="clearfix py-1">
                        <div class="float-start">
                            <div class="fw-bold">${repo.name || repo.text}</div>
                            <small class="text-muted">SKU: ${sku}</small>
                        </div>
                        <div class="float-end text-end">
                            <span class="badge ${badgeClass} rounded-pill px-2 py-1" style="font-size:0.75rem;">Total: ${stock}</span>
                        </div>
                    </div>
                `);
            },
            templateSelection: function(repo) {
                return repo.name || repo.text;
            }
        });
    }

    function addExtraDcItemRow() {
        const idx = extraRowIdx++;
        const headerWhId = $('#warehouseSelect').val() || {{ (int) $defaultHeaderWhId }};
        const html = `
            <tr class="extra-dc-item-row">
                <td>
                    <select class="form-select extra-product-select" style="width: 100%;">
                        <option value="">Select Product...</option>
                    </select>
                    <input type="hidden" name="new_items[${idx}][product_id]" class="extra-product-id" value="">
                    <input type="hidden" name="new_items[${idx}][color]" class="extra-variant-data" value="">
                    <input type="hidden" name="new_items[${idx}][size_mode]" class="extra-size-mode" value="">
                    <input type="hidden" name="new_items[${idx}][disp_factor]" class="extra-disp-factor" value="1">
                    <input type="hidden" name="new_items[${idx}][unit]" class="extra-unit-hidden" value="Pcs">
                    <input type="hidden" class="extra-pack-qty" value="1">
                </td>
                <td>
                    <input type="text" class="form-control extra-sku-hidden text-center bg-light font-monospace" readonly placeholder="—" tabindex="-1">
                </td>
                <td class="col-wh">
                    <div class="d-flex align-items-center gap-1">
                        <select class="form-select form-select-sm row-warehouse-select fw-semibold" name="new_items[${idx}][warehouse_id]" style="font-size:0.75rem; flex: 1; min-width: 0;">
                            ${extraWarehouseOptionsHtml}
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-split-wh px-1 py-0" title="Deliver from Multiple Locations (Shop & Warehouse)" style="height: 36px; min-width: 28px;">
                            <i class="fas fa-boxes" style="font-size: 0.72rem;"></i>
                        </button>
                    </div>
                    <input type="hidden" class="warehouse-breakdown-input" name="new_items[${idx}][warehouse_breakdown]" value="">
                    <div class="mwh-applied-badge-wrap mt-1" style="display: none;"></div>
                    <div class="wh-stock-hint text-muted mt-1" style="font-size: 0.65rem; line-height: 1.2; display: none; cursor: pointer;" title="Click to split across warehouses"></div>
                </td>
                <td>
                    <input type="text" class="form-control extra-stock-display text-center bg-light" readonly tabindex="-1">
                </td>
                <td>
                    <input type="text" class="form-control extra-qty-input text-center fw-bold" value="1">
                    <input type="hidden" name="new_items[${idx}][qty]" class="extra-real-qty" value="1">
                    <input type="hidden" name="new_items[${idx}][loose_qty]" class="extra-real-loose" value="0">
                </td>
                <td>
                    <input type="text" name="new_items[${idx}][description]" class="form-control" placeholder="Description">
                </td>
                <td>
                    <input type="number" step="any" min="0" name="new_items[${idx}][price]" class="form-control extra-price-input text-end fw-bold" value="0">
                </td>
                <td>
                    <input type="number" step="any" min="0" name="new_items[${idx}][discount_percent]" class="form-control extra-disc-input text-center" value="0">
                </td>
                <td>
                    <input type="text" class="form-control extra-amount-display text-end bg-light fw-bold text-primary" value="0.00" readonly tabindex="-1">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-circle btn-remove-extra-item" style="width: 28px; height: 28px; padding: 0;" title="Remove Row">
                        <i class="fas fa-times"></i>
                    </button>
                </td>
            </tr>
        `;

        const $row = $(html);
        $row.find('.row-warehouse-select').val(headerWhId);
        $('#extraDcItemsBody').append($row);
        calculateExtraRow($row);

        const $sel = $row.find('.extra-product-select');
        initExtraProductSelect2($sel);
        setTimeout(() => $sel.select2('open'), 50);
    }

    $('#btnAddExtraDcItem').on('click', function() {
        addExtraDcItemRow();
    });

    $(document).on('click', '.btn-remove-extra-item', function() {
        $(this).closest('tr').remove();
        updateExtraTotals();
    });

    $(document).on('keyup change', '.extra-qty-input, .extra-price-input, .extra-disc-input', function() {
        calculateExtraRow($(this).closest('tr'));
    });

    $(document).on('select2:select', '.extra-dc-item-row .extra-product-select', function(e) {
        const $row = $(this).closest('tr');
        const data = e.params.data || {};
        const val = data.id;

        $row.removeData('product_warehouses');
        clearRowBreakdown($row);
        $row.find('.wh-stock-hint').html('').hide();

        const sku = data.sku || data.item_code || '';
        $row.find('.extra-sku-hidden').val(sku);
        $row.find('.extra-size-mode').val(data.size_mode || 'by_pieces');
        $row.find('.extra-pack-qty').val(data.pieces_per_box || 1);

        const unitName = data.unit_name || 'Pcs';
        $row.find('.extra-unit-hidden').val(unitName);

        let realId = val;
        let variantB64 = '';
        let variantObj = null;

        if (val && typeof val === 'string' && val.includes('|variant|')) {
            const parts = val.split('|variant|');
            realId = parts[0];
            variantB64 = parts[1] || '';
            try { variantObj = JSON.parse(atob(variantB64)); } catch (err) { variantObj = null; }
        }

        $row.find('.extra-product-id').val(realId || '');
        $row.find('.extra-variant-data').val(variantB64);
        $row.find('.extra-disp-factor').val(computeExtraDispFactor(data, variantObj));
        $row.find('.extra-stock-display').val(data.stock !== undefined ? data.stock : 0);

        const initialPrice = (variantObj && parseFloat(variantObj.sale_price) > 0)
            ? parseFloat(variantObj.sale_price)
            : (parseFloat(data.retail_price) || 0);
        $row.find('.extra-price-input').val(initialPrice);
        calculateExtraRow($row);

        if (realId) {
            $.get('{{ route("get-price") }}', { product_id: realId, customer_id: saleCustomerId }, function(res) {
                if (res) {
                    const hasVariantSalePrice = variantObj && parseFloat(variantObj.sale_price) > 0;
                    if (!hasVariantSalePrice && res.retail_price !== undefined && parseFloat(res.retail_price) > 0) {
                        $row.find('.extra-price-input').val(res.retail_price);
                        calculateExtraRow($row);
                    }
                }
            });
            loadWarehousesForExtraRow($row, realId, $row.find('.row-warehouse-select').val() || $('#warehouseSelect').val());
        }
    });

    $(document).on('select2:clear', '.extra-dc-item-row .extra-product-select', function() {
        const $row = $(this).closest('tr');
        $row.find('.extra-product-id, .extra-variant-data, .warehouse-breakdown-input, .extra-sku-hidden, .extra-stock-display').val('');
        $row.find('.wh-stock-hint').html('').hide();
        $row.find('.extra-price-input').val(0);
        $row.find('.extra-unit-hidden').val('Pcs');
        calculateExtraRow($row);
    });

    // Deliver All / Clear All buttons
    $('#btnDeliverAll').on('click', function() {
        $('.dc-qty-input:not(:disabled)').each(function() {
            const maxVal = $(this).attr('max');
            if (maxVal !== undefined && parseFloat(maxVal) > 0) {
                $(this).val(maxVal).trigger('input').trigger('change');
            }
        });
    });

    $('#btnClearDeliverAll').on('click', function() {
        $('.dc-qty-input:not(:disabled)').each(function() {
            $(this).val('').trigger('input').trigger('change');
        });
    });

    // Clean empty extra rows and validate quantities on submit
    $('#createDcForm').on('submit', function(e) {
        let hasValidDelivery = false;
        $('.dc-qty-input').each(function() {
            if ((parseFloat($(this).val()) || 0) > 0) {
                hasValidDelivery = true;
                return false;
            }
        });

        let invalidExtra = false;
        $('#extraDcItemsBody tr.extra-dc-item-row').each(function() {
            const $row = $(this);
            const pid = $row.find('.extra-product-id').val();
            if (!pid) {
                $row.remove();
                return;
            }
            calculateExtraRow($row);
            const q = parseFloat($row.find('.extra-real-qty').val()) || 0;
            const l = parseFloat($row.find('.extra-real-loose').val()) || 0;
            if (q <= 0 && l <= 0) {
                invalidExtra = true;
                return false;
            }
            hasValidDelivery = true;
        });

        if (invalidExtra) {
            e.preventDefault();
            $(this).find('[data-confirm="true"]').data('confirmed', '').prop('disabled', false);
            Swal.fire({ icon: 'warning', title: 'Invalid Quantity', text: 'Har newly added item ki quantity 0 se zyada honi chahiye.' });
            return false;
        }

        if (!hasValidDelivery) {
            e.preventDefault();
            $(this).find('[data-confirm="true"]').data('confirmed', '').prop('disabled', false);
            Swal.fire({ icon: 'warning', title: 'No Items Selected', text: 'Kam az kam kisi ek order item ki delivery quantity enter karein ya New Item add karein.' });
            return false;
        }
    });
});
</script>
@endsection
