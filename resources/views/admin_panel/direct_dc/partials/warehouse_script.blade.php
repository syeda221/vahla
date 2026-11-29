<script>
window.DirectDcWarehouse = (function($) {
    let $activeRow = null;

    function fmtNum(val) {
        const n = parseFloat(val) || 0;
        return n === Math.floor(n) ? String(n) : parseFloat(n.toFixed(3)).toString();
    }

    function getRowVariantMeta($row) {
        const sizeMode = ($row.find('.size-mode-hidden').val() || '').toLowerCase();
        const ppb = parseFloat($row.find('.pack-qty-hidden').val()) || 1;
        let convFactor = 0;
        let unit = '';
        const vdEncoded = $row.find('.variant-data-hidden').val();
        if (vdEncoded) {
            try {
                let vd;
                try { vd = JSON.parse(atob(vdEncoded)); } catch (e) { vd = JSON.parse(vdEncoded); }
                if (vd && typeof vd === 'object') {
                    unit = (vd.unit || '').toLowerCase();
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

    function computeWarehouseDisplayStock(wh, meta) {
        const rawBase = parseFloat(wh.stock) || 0;
        const sm = wh.size_mode || meta.sizeMode;
        const ppb = parseFloat(wh.ppb) || meta.ppb || 1;
        const u = meta.unit;

        if ((sm === 'by_cartons' || sm === 'by_box' || sm === 'by_size') && ppb > 1) {
            if (u === 'pcs' || u === 'pc') {
                return { val: rawBase, label: fmtNum(rawBase) + ' Pcs' };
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
                return { val: gm, label: fmtNum(gm) + ' Gm' };
            }
            if (u === 'mm') {
                const mm = rawBase * 1000;
                return { val: mm, label: fmtNum(mm) + ' mm' };
            }
            if (u === 'in' || u === 'inch' || u === 'inches') {
                const inches = rawBase * 12;
                return { val: inches, label: fmtNum(inches) + ' In' };
            }
            const unitTxt = sm === 'by_meter' ? 'Mtr' : (sm === 'by_feet' ? 'Ft' : 'Kg');
            return { val: rawBase, label: `${fmtNum(rawBase)} ${unitTxt}` };
        }

        return { val: rawBase, label: fmtNum(rawBase) };
    }

    function renderWarehouseState($row, warehouses, preferredWhId) {
        const sortedWhs = [...warehouses].sort((a, b) => (b.is_shop || 0) - (a.is_shop || 0));
        const meta = getRowVariantMeta($row);
        const $sel = $row.find('.row-warehouse-select');
        const currentSel = preferredWhId || $sel.val() || $('#warehouseSelect').val() || (sortedWhs[0] ? sortedWhs[0].warehouse_id : '');

        let optsHtml = '';
        let hintItems = [];
        let matched = null;

        sortedWhs.forEach(function(w) {
            const info = computeWarehouseDisplayStock(w, meta);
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
            const firstInfo = computeWarehouseDisplayStock(sortedWhs[0], meta);
            matched = { w: sortedWhs[0], info: firstInfo };
            $sel.val(sortedWhs[0].warehouse_id);
        }

        if (matched) {
            $row.find('.stock-display').val(matched.info.label);
        }

        if (sortedWhs.length > 1) {
            $row.find('.wh-stock-hint').html(hintItems.join(' | ')).show();
        } else {
            $row.find('.wh-stock-hint').hide();
        }
    }

    function loadWarehousesForRow($row, productId, preferredWhId) {
        if (!productId) return;
        const cached = $row.data('product_warehouses');
        if (cached && Array.isArray(cached) && cached.length > 0 && !preferredWhId) {
            renderWarehouseState($row, cached, $row.find('.row-warehouse-select').val());
            return;
        }
        $.get('{{ route('warehouses.get') }}', { product_id: productId })
            .done(function(warehouses) {
                const validWhs = Array.isArray(warehouses) ? warehouses : [];
                $row.data('product_warehouses', validWhs);
                renderWarehouseState($row, validWhs, preferredWhId);
            });
    }

    function clearBreakdown($row) {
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

    function renderSplitBadge($row, allocations) {
        if (!allocations || allocations.length <= 1) {
            $row.find('.mwh-applied-badge-wrap').html('').hide();
            return;
        }
        const badgesHtml = allocations.map(function(a) {
            const name = (a.wh_name || a.warehouse_name || ('WH #' + (a.wh_id || a.warehouse_id))).replace('WAREHOUSE', 'WH').trim();
            return `<span class="badge bg-primary text-white border me-1 px-1 py-0" style="font-size:0.65rem;">${name}: <b>${fmtNum(a.qty)}</b></span>`;
        }).join('');
        $row.find('.mwh-applied-badge-wrap').html(`
            <div class="mwh-applied-badge d-flex flex-wrap align-items-center gap-1 mt-1 p-1 bg-light rounded border border-primary-subtle" style="font-size:0.68rem; cursor:pointer;" title="Click to view/edit multi-location allocation">
                <span class="text-primary fw-bold"><i class="fas fa-boxes me-1"></i>Split:</span>
                ${badgesHtml}
            </div>
        `).show();
    }

    function updateMwhCalc() {
        const needed = parseFloat($('#mwhTotalQty').val()) || 0;
        let allocated = 0;
        $('.mwh-wh-input').each(function() {
            allocated += parseFloat($(this).val()) || 0;
        });
        const rem = needed - allocated;
        $('#mwhDispNeeded').text(fmtNum(needed));
        $('#mwhDispAllocated').text(fmtNum(allocated));
        $('#mwhDispRemaining').text(fmtNum(Math.max(0, rem)));

        const $badge = $('#mwhStatusBadge');
        if (allocated <= 0) {
            $badge.removeClass('bg-success bg-warning text-dark').addClass('bg-secondary text-white').text('Enter Quantities');
        } else if (Math.abs(rem) < 0.0001) {
            $badge.removeClass('bg-secondary bg-warning text-dark').addClass('bg-success text-white').text('Matched');
        } else {
            $badge.removeClass('bg-secondary bg-success').addClass('bg-warning text-dark').text('Allocated: ' + fmtNum(allocated));
        }
    }

    function openModalForRow($row) {
        const pid = $row.find('.product-id-hidden').val();
        if (!pid) {
            Swal.fire({ icon: 'warning', title: 'Select Product', text: 'Pehle is row mein product select karein.' });
            return;
        }
        $activeRow = $row;
        const prodText = $row.find('.product-select option:selected').text().trim() || 'Selected Product';
        const prodCode = $row.find('.item-code-display').val() || '—';
        const price = parseFloat($row.find('.price-input').val()) || 0;
        const currentQty = parseFloat($row.find('.display-qty-input').val()) || 0;
        const currentWhId = $row.find('.row-warehouse-select').val();
        const meta = getRowVariantMeta($row);
        const unitLabel = (meta.unit || (meta.sizeMode === 'by_kg' ? 'Kg' : (meta.sizeMode === 'by_cartons' ? 'Ctn' : 'Pcs'))).toUpperCase();

        $('#mwhProductName').text(prodText);
        $('#mwhProductCode').text(prodCode);
        $('#mwhProductMeta').text(`Rate: Rs. ${price.toLocaleString('en-US', {minimumFractionDigits: 2})} | Mode: ${unitLabel}`);
        $('#mwhTotalQty').val(currentQty > 0 ? currentQty : 1).removeAttr('max');
        $('#mwhUnitLabel').text(unitLabel);

        const renderRows = function(warehouses) {
            const sortedWhs = [...warehouses].sort((a, b) => (b.is_shop || 0) - (a.is_shop || 0));
            let existingBd = null;
            const rawBd = $row.find('.warehouse-breakdown-input').val();
            if (rawBd) {
                try { existingBd = JSON.parse(rawBd); } catch (e) {}
            }

            let html = '';
            sortedWhs.forEach(function(wh, idx) {
                const isShop = wh.is_shop == 1;
                const icon = isShop ? '🏪' : '🏢';
                const typeBadge = isShop
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle px-1" style="font-size: 0.65rem;">SHOP / STORE</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-1" style="font-size: 0.65rem;">GODOWN / WH</span>';
                const info = computeWarehouseDisplayStock(wh, meta);
                const stockBadge = `<span class="badge ${(parseFloat(wh.stock) || 0) > 0 ? 'bg-success' : 'bg-danger'} text-white fw-bold px-2 py-1" style="font-size: 0.78rem;">${info.label}</span>`;

                let initVal = '';
                if (existingBd && Array.isArray(existingBd)) {
                    const found = existingBd.find(a => (a.wh_id == wh.warehouse_id || a.warehouse_id == wh.warehouse_id));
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
                                   data-wh-stock="${info.val}"
                                   value="${initVal}"
                                   placeholder="0">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-xs btn-outline-secondary mwh-btn-max py-0 px-2" data-stock="${info.val}">Max</button>
                        </td>
                    </tr>
                `;
            });
            $('#mwhWarehousesBody').html(html);
            updateMwhCalc();
            showMwhModal();
        };

        const cached = $row.data('product_warehouses');
        if (cached && Array.isArray(cached) && cached.length > 0) {
            renderRows(cached);
        } else {
            $('#mwhWarehousesBody').html('<tr><td colspan="5" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin me-1"></i> Loading warehouses...</td></tr>');
            showMwhModal();
            $.get('{{ route('warehouses.get') }}', { product_id: pid })
                .done(function(warehouses) {
                    const validWhs = Array.isArray(warehouses) ? warehouses : [];
                    $row.data('product_warehouses', validWhs);
                    renderRows(validWhs);
                });
        }
    }

    function bindEvents(onQtyAppliedCallback) {
        // Header Dispatch Warehouse changes all rows
        $(document).on('change', '#warehouseSelect', function() {
            const newWhId = $(this).val();
            $('#itemsTable tbody tr').each(function() {
                const $row = $(this);
                clearBreakdown($row);
                $row.find('.row-warehouse-select').val(newWhId);
                const pid = $row.find('.product-id-hidden').val();
                if (pid) {
                    loadWarehousesForRow($row, pid, newWhId);
                }
            });
        });

        // Row warehouse dropdown changed
        $(document).on('change', '.row-warehouse-select', function() {
            const $row = $(this).closest('tr');
            const selWhId = $(this).val();
            clearBreakdown($row);
            const cached = $row.data('product_warehouses');
            if (cached && Array.isArray(cached)) {
                renderWarehouseState($row, cached, selWhId);
            } else {
                const pid = $row.find('.product-id-hidden').val();
                if (pid) loadWarehousesForRow($row, pid, selWhId);
            }
        });

        $(document).on('click', '.btn-split-wh, .wh-stock-hint, .mwh-applied-badge', function() {
            openModalForRow($(this).closest('tr'));
        });

        $(document).on('input', '.mwh-wh-input, #mwhTotalQty', updateMwhCalc);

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
            updateMwhCalc();
        });

        $(document).on('click', '#mwhBtnApply', function() {
            if (!$activeRow) {
                hideMwhModal();
                return;
            }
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
                Swal.fire({ icon: 'warning', title: 'Quantity Required', text: 'Kam az kam aik warehouse / location mein quantity enter karein.' });
                return;
            }

            const firstAlloc = allocations[0];
            const cached = $activeRow.data('product_warehouses');
            if (cached && Array.isArray(cached)) {
                renderWarehouseState($activeRow, cached, firstAlloc.wh_id);
            } else {
                $activeRow.find('.row-warehouse-select').val(firstAlloc.wh_id);
            }

            $activeRow.find('.display-qty-input').val(fmtNum(totalAllocated));
            if (allocations.length > 1) {
                $activeRow.find('.warehouse-breakdown-input').val(JSON.stringify(allocations));
                $activeRow.data('warehouse_breakdown', allocations);
                renderSplitBadge($activeRow, allocations);
            } else {
                clearBreakdown($activeRow);
            }

            if (typeof onQtyAppliedCallback === 'function') {
                onQtyAppliedCallback($activeRow);
            }
            hideMwhModal();
        });
    }

    return {
        loadWarehousesForRow,
        renderSplitBadge,
        bindEvents
    };
})(jQuery);
</script>
