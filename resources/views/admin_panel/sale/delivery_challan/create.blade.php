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
                    <form action="{{ route('sales.store_dc', $sale->id) }}" method="POST" enctype="multipart/form-data" onkeydown="return event.key != 'Enter';">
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
                                        <th style="width: 170px;">Deliver Now</th>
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
    });

    // Row warehouse change updates stock badge & clears split
    $(document).on('change', '.row-warehouse-select', function() {
        const $row = $(this).closest('.dc-item-row');
        clearRowBreakdown($row);
        refreshRowStockBadge($row);
    });

    // Open Multi-Warehouse Allocation Modal
    $(document).on('click', '.btn-split-wh, .wh-stock-hint, .mwh-applied-badge', function() {
        const $row = $(this).closest('.dc-item-row');
        const pid = $row.data('product-id');
        if (!pid) return;
        const remaining = parseFloat($row.data('remaining')) || 0;
        if (remaining <= 0) return;

        $activeDcRow = $row;
        const prodName = $row.data('product-name') || 'Product';
        const prodCode = $row.data('product-code') || '—';
        const price = parseFloat($row.data('price')) || 0;
        const dispUnit = $row.data('disp-unit') || 'Pcs';
        const currentQty = parseFloat($row.find('.dc-qty-input').val()) || 0;
        const currentWhId = $row.find('.row-warehouse-select').val();
        const warehouses = $row.data('warehouses') || [];

        let existingBreakdown = null;
        const rawBd = $row.find('.warehouse-breakdown-input').val();
        if (rawBd) {
            try { existingBreakdown = JSON.parse(rawBd); } catch (e) {}
        }

        const needed = currentQty > 0 ? Math.min(currentQty, remaining) : remaining;
        $('#mwhProductName').text(prodName);
        $('#mwhProductCode').text(prodCode);
        $('#mwhProductMeta').text(`Rate: Rs. ${price.toLocaleString('en-US', {minimumFractionDigits: 2})} | Remaining: ${formatQtyDisplay(remaining)} ${dispUnit}`);
        $('#mwhTotalQty').val(needed).attr('max', remaining);
        $('#mwhUnitLabel').text(dispUnit.toUpperCase());

        let html = '';
        const sortedWhs = [...warehouses].sort((a, b) => (b.is_shop || 0) - (a.is_shop || 0));
        sortedWhs.forEach(function(wh, idx) {
            const isShop = wh.is_shop == 1;
            const icon = isShop ? '🏪' : '🏢';
            const typeBadge = isShop
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle px-1" style="font-size: 0.65rem;">SHOP / STORE</span>'
                : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-1" style="font-size: 0.65rem;">GODOWN / WH</span>';
            const stockVal = parseFloat(wh.stock) || 0;
            const stockBadge = `<span class="badge ${stockVal > 0 ? 'bg-success' : 'bg-danger'} text-white fw-bold px-2 py-1" style="font-size: 0.78rem;">${formatQtyDisplay(stockVal)} ${dispUnit}</span>`;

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
        const maxRemaining = parseFloat($activeDcRow.data('remaining')) || 0;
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
        if (totalAllocated > maxRemaining + 0.0001) {
            Swal.fire({ icon: 'error', title: 'Exceeds Remaining', text: `Total allocated (${formatQtyDisplay(totalAllocated)}) remaining quantity (${formatQtyDisplay(maxRemaining)}) se zyada nahi ho sakti.` });
            return;
        }

        const firstAlloc = allocations[0];
        $activeDcRow.find('.row-warehouse-select').val(firstAlloc.wh_id);
        $activeDcRow.find('.dc-qty-input').val(formatQtyDisplay(totalAllocated));
        refreshRowStockBadge($activeDcRow);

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
});
</script>
@endsection
