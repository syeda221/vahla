<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\DeliveryChallan;
use App\Models\DeliveryChallanItem;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DirectDCController extends Controller
{
    private static ?bool $hasBreakdownCol = null;

    private static function hasWarehouseBreakdownColumn(): bool
    {
        if (self::$hasBreakdownCol === null) {
            self::$hasBreakdownCol = Schema::hasColumn('delivery_challan_items', 'warehouse_breakdown');
        }
        return self::$hasBreakdownCol;
    }

    private function parseWarehouseBreakdown($raw): array
    {
        if (empty($raw) || $raw === 'null' || $raw === '[]') {
            return [];
        }
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_filter($decoded, function ($alloc) {
            $whId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? 0);
            $qty = (float) ($alloc['qty'] ?? 0);
            return $whId > 0 && $qty > 0;
        }));
    }

    private function computeTotalPiecesForDirectDc(?Product $product, float $qty, float $loose, $colorVal): float
    {
        if (!$product) {
            return $qty;
        }
        $ppb = $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;
        $productMode = $product->size_mode;

        if ($productMode === 'by_kg' || $productMode === 'by_gm' || $productMode === 'by_meter' || $productMode === 'by_feet') {
            $totalPieces = ($productMode === 'by_feet') ? ($qty + ($loose / 12)) : ($qty + ($loose / 1000));
            if ($colorVal) {
                try {
                    $decoded = base64_decode($colorVal, true);
                    $vData = $decoded !== false ? json_decode($decoded, true) : null;
                    if (!is_array($vData)) {
                        $vData = is_string($colorVal) ? json_decode($colorVal, true) : $colorVal;
                    }
                    if (is_array($vData) && isset($vData['conv_factor']) && (float) $vData['conv_factor'] > 0) {
                        $totalPieces = $totalPieces * (float) $vData['conv_factor'];
                    }
                } catch (\Exception $e) {}
            }
            return (float) $totalPieces;
        }

        if ($productMode === 'by_cartons' || $productMode === 'by_box' || $productMode === 'by_size') {
            return (float) (($qty * $ppb) + $loose);
        }

        return $qty;
    }

    private function adjustWarehouseStock(int $warehouseId, int $productId, float $deltaPieces, float $ppb): void
    {
        $ppbSafe = $ppb > 0 ? $ppb : 1;
        $stock = WarehouseStock::where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            $stock->total_pieces += $deltaPieces;
            $stock->quantity = $stock->total_pieces / $ppbSafe;
            $stock->save();
        } else {
            WarehouseStock::create([
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'total_pieces' => $deltaPieces,
                'quantity' => $deltaPieces / $ppbSafe,
                'price' => 0,
            ]);
        }
    }
    public function index(Request $request)
    {
        $query = DeliveryChallan::with(['customer', 'items.product', 'sale.customer_relation', 'sale.items.product', 'sale.deliveryChallans', 'invoice']);

        // Filter by Reference Number / Order Number
        $ref = trim($request->input('reference') ?? $request->input('ref_no') ?? '');
        if ($ref !== '') {
            $query->where(function($q) use ($ref) {
                $q->where('reference_no', 'like', "%{$ref}%")
                  ->orWhere('remarks', 'like', "%{$ref}%")
                  ->orWhere('comment', 'like', "%{$ref}%")
                  ->orWhere('dc_number', 'like', "%{$ref}%")
                  ->orWhereHas('sale', function($sq) use ($ref) {
                      $sq->where('reference', 'like', "%{$ref}%")
                        ->orWhere('comment', 'like', "%{$ref}%")
                        ->orWhere('invoice_no', 'like', "%{$ref}%");
                  });
            });
        }

        // Filter by Product Name / Code
        $prod = trim($request->input('product_name') ?? $request->input('product') ?? '');
        if ($prod !== '') {
            $words = array_values(array_filter(explode(' ', $prod)));
            if (count($words) > 1) {
                $query->where(function($q) use ($words) {
                    foreach ($words as $w) {
                        $q->whereHas('items', function($iq) use ($w) {
                            $iq->where('description', 'like', "%{$w}%")
                               ->orWhere('color', 'like', "%{$w}%")
                               ->orWhereHas('product', function($pq) use ($w) {
                                   $pq->where('item_name', 'like', "%{$w}%")
                                      ->orWhere('item_code', 'like', "%{$w}%");
                               });
                        });
                    }
                });
            } else {
                $query->whereHas('items', function($iq) use ($prod) {
                    $iq->where('description', 'like', "%{$prod}%")
                       ->orWhere('color', 'like', "%{$prod}%")
                       ->orWhereHas('product', function($pq) use ($prod) {
                           $pq->where('item_name', 'like', "%{$prod}%")
                              ->orWhere('item_code', 'like', "%{$prod}%");
                       });
                });
            }
        }

        // Filter by Customer
        if ($request->filled('customer_id')) {
            $query->where(function($q) use ($request) {
                $q->where('customer_id', $request->customer_id)
                  ->orWhereHas('sale', function($sq) use ($request) {
                      $sq->where('customer_id', $request->customer_id);
                  });
            });
        }

        // Filter by DC Number
        if ($request->filled('dc_number')) {
            $dcNum = trim($request->dc_number);
            $query->where('dc_number', 'like', "%{$dcNum}%");
        }

        // Helper for date parsing
        $parseDate = function ($dateStr) {
            if (empty($dateStr)) return null;
            $dateStr = trim($dateStr);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) return $dateStr;
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $dateStr, $m)) {
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            try {
                return \Carbon\Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Exception $e) {
                return $dateStr;
            }
        };

        if ($request->filled('from_date')) {
            $fromDate = $parseDate($request->from_date);
            if ($fromDate) $query->whereDate('dc_date', '>=', $fromDate);
        }
        if ($request->filled('to_date')) {
            $toDate = $parseDate($request->to_date);
            if ($toDate) $query->whereDate('dc_date', '<=', $toDate);
        }

        $challans = $query->orderBy('id', 'desc')->get();
        $customers = Customer::orderBy('customer_name')->get();

        return view('admin_panel.direct_dc.index', compact('challans', 'customers'));
    }

    /**
     * Persist Direct DC line items and deduct stock per selected warehouse / split breakdown.
     */
    private function processDirectDcLineItems(DeliveryChallan $dc, Request $request, array $validated, bool $isUpdate = false): array
    {
        $defaultWarehouseId = (int) $validated['warehouse_id'];
        $rowWarehouseIds = $request->input('row_warehouse_id', []);
        $rowBreakdowns = $request->input('warehouse_breakdown', []);
        $warehouseNames = Warehouse::pluck('warehouse_name', 'id');
        $hasBreakdownCol = self::hasWarehouseBreakdownColumn();
        $srMovements = [];
        $now = now();

        foreach ($validated['product_id'] as $index => $productId) {
            $qty = (float) $validated['qty'][$index];
            $loose = isset($validated['loose_qty'][$index]) ? (float) $validated['loose_qty'][$index] : 0;
            $price = (float) $validated['price'][$index];

            if ($qty <= 0 && $loose <= 0) {
                continue;
            }

            $product = Product::find($productId);
            $ppb = $product && $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;
            $mainQty = $qty + ($loose / $ppb);
            $colorVal = $validated['color'][$index] ?? null;

            $itemWhId = (int) ($rowWarehouseIds[$index] ?? $defaultWarehouseId);
            if ($itemWhId <= 0) {
                $itemWhId = $defaultWarehouseId;
            }

            $breakdown = $this->parseWarehouseBreakdown($rowBreakdowns[$index] ?? null);
            if (count($breakdown) > 0) {
                $itemWhId = (int) ($breakdown[0]['wh_id'] ?? $breakdown[0]['warehouse_id'] ?? $itemWhId);
            }

            $saleItemId = null;
            if ($isUpdate && $dc->sale_id) {
                $saleItem = \App\Models\SaleItem::where('sale_id', $dc->sale_id)
                    ->where('product_id', $productId)
                    ->first();
                if ($saleItem) {
                    $saleItemId = $saleItem->id;
                }
            }

            $totalPieces = $this->computeTotalPiecesForDirectDc($product, $qty, $loose, $colorVal);
            $notePrefix = $isUpdate ? 'Direct DC Out (Update): ' : 'Direct DC Out: ';

            if (count($breakdown) > 1) {
                $sumAlloc = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
                foreach ($breakdown as $alloc) {
                    $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $itemWhId);
                    $allocQty = (float) ($alloc['qty'] ?? 0);
                    if ($allocWhId <= 0 || $allocQty <= 0) {
                        continue;
                    }
                    $allocPieces = $sumAlloc > 0 ? ($totalPieces * ($allocQty / $sumAlloc)) : $allocQty;
                    $this->adjustWarehouseStock($allocWhId, (int) $productId, -$allocPieces, $ppb);

                    $whLabel = $warehouseNames[$allocWhId] ?? ("Warehouse #{$allocWhId}");
                    $srMovements[] = [
                        'product_id' => $productId,
                        'type' => 'out',
                        'qty' => -$allocPieces,
                        'ref_type' => 'direct_dc',
                        'ref_id' => $dc->id,
                        'note' => "{$notePrefix}{$dc->dc_number} ({$whLabel})",
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if (!$hasBreakdownCol) {
                        $ratio = $sumAlloc > 0 ? ($allocQty / $sumAlloc) : 1;
                        DeliveryChallanItem::create([
                            'delivery_challan_id' => $dc->id,
                            'sale_item_id' => $saleItemId,
                            'product_id' => $productId,
                            'description' => $request->description[$index] ?? null,
                            'color' => $colorVal,
                            'warehouse_id' => $allocWhId,
                            'delivered_qty' => $mainQty * $ratio,
                            'price' => $price,
                            'boxes' => $qty * $ratio,
                            'loose_pieces' => $loose * $ratio,
                        ]);
                    }
                }
            } else {
                $this->adjustWarehouseStock($itemWhId, (int) $productId, -$totalPieces, $ppb);

                $whLabel = $warehouseNames[$itemWhId] ?? ("Warehouse #{$itemWhId}");
                $srMovements[] = [
                    'product_id' => $productId,
                    'type' => 'out',
                    'qty' => -$totalPieces,
                    'ref_type' => 'direct_dc',
                    'ref_id' => $dc->id,
                    'note' => "{$notePrefix}{$dc->dc_number} ({$whLabel})",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (count($breakdown) <= 1 || $hasBreakdownCol) {
                $itemData = [
                    'delivery_challan_id' => $dc->id,
                    'sale_item_id' => $saleItemId,
                    'product_id' => $productId,
                    'description' => $request->description[$index] ?? null,
                    'color' => $colorVal,
                    'warehouse_id' => $itemWhId,
                    'delivered_qty' => $mainQty,
                    'price' => $price,
                    'boxes' => $qty,
                    'loose_pieces' => $loose,
                ];
                if ($hasBreakdownCol) {
                    $itemData['warehouse_breakdown'] = count($breakdown) > 1 ? json_encode($breakdown) : null;
                }
                DeliveryChallanItem::create($itemData);
            }
        }

        return $srMovements;
    }

    public function create()
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.create')) {
            abort(403, 'Unauthorized: You do not have permission to create Direct Delivery Challans.');
        }

        $customers = Customer::orderBy('customer_name')->get();
        $mainStoreId = Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? 1;
        $warehouses = Warehouse::orderByRaw("CASE WHEN id = {$mainStoreId} THEN 0 ELSE 1 END, is_shop DESC, id ASC")->get();
        $products = Product::where('is_active', true)->orderBy('item_code', 'asc')->get();
        
        $lastDC = DeliveryChallan::where('dc_number', 'like', 'DDC-%')->latest('id')->first();
        $dcCount = $lastDC ? (int) preg_replace('/[^0-9]/', '', $lastDC->dc_number) : 0;
        $nextDcNumber = 'DDC-' . str_pad($dcCount + 1, 4, '0', STR_PAD_LEFT);

        return view('admin_panel.direct_dc.create', compact('customers', 'warehouses', 'mainStoreId', 'products', 'nextDcNumber'));
    }

    public function store(Request $request)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.create')) {
            abort(403, 'Unauthorized: You do not have permission to create Direct Delivery Challans.');
        }

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'dc_date' => 'required|date',
            'dc_number' => 'required|unique:delivery_challans,dc_number',
            'reference_no' => 'nullable|string',
            'product_id' => 'required|array',
            'product_id.*' => 'required|exists:products,id',
            'qty' => 'required|array',
            'loose_qty' => 'nullable|array',
            'description' => 'nullable|array',
            'color' => 'nullable|array',
            'price' => 'required|array',
            'warehouse_id' => 'required|exists:warehouses,id',
            'row_warehouse_id' => 'nullable|array',
            'row_warehouse_id.*' => 'nullable|exists:warehouses,id',
            'warehouse_breakdown' => 'nullable|array',
            'remarks' => 'nullable|string'
        ]);

        DB::beginTransaction();
        try {
            $dc = DeliveryChallan::create([
                'sale_id' => null,
                'customer_id' => $validated['customer_id'],
                'dc_number' => $validated['dc_number'],
                'reference_no' => $validated['reference_no'] ?? null,
                'dc_date' => $validated['dc_date'],
                'status' => 'confirmed',
                'is_invoiced' => 0,
                'remarks' => $validated['remarks'] ?? ($request->comment ?? null),
                'comment' => $request->comment ?? ($validated['remarks'] ?? null),
                'created_by' => auth()->id()
            ]);

            \App\Models\InvoiceSeries::incrementCounterForInvoice($validated['dc_number']);

            $srMovements = $this->processDirectDcLineItems($dc, $request, $validated, false);

            if (!empty($srMovements)) {
                DB::table('stock_movements')->insert($srMovements);
            }

            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $filename = time() . '_' . $file->getClientOriginalName();
                $file->move(public_path('uploads/attachments'), $filename);
                $dc->attachment = $filename;
                $dc->save();
            }

            DB::commit();
            return redirect()->route('direct-dc.index')->with('success', 'Direct Delivery Challan created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error creating Direct DC: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.edit')) {
            abort(403, 'Unauthorized: You do not have permission to edit Direct Delivery Challans.');
        }

        $dc = DeliveryChallan::with(['items.product', 'customer', 'sale.customer_relation'])->findOrFail($id);
        if ($dc->is_invoiced) {
            return redirect()->route('direct-dc.index')->with('error', 'Cannot edit an invoiced DC.');
        }

        $customers = Customer::orderBy('customer_name')->get();
        $mainStoreId = Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? 1;
        $warehouses = Warehouse::orderByRaw("CASE WHEN id = {$mainStoreId} THEN 0 ELSE 1 END, is_shop DESC, id ASC")->get();
        $products = Product::where('is_active', true)->orderBy('item_code', 'asc')->get();

        $productIds = $dc->items->pluck('product_id')->filter()->unique()->values();
        $productWhStocks = [];
        if ($productIds->isNotEmpty()) {
            $stockRows = WarehouseStock::whereIn('product_id', $productIds)
                ->groupBy('product_id', 'warehouse_id')
                ->selectRaw('product_id, warehouse_id, SUM(total_pieces) as total_pieces')
                ->get();
            foreach ($stockRows as $sr) {
                $productWhStocks[$sr->product_id][$sr->warehouse_id] = (float) $sr->total_pieces;
            }
        }

        return view('admin_panel.direct_dc.edit', compact('dc', 'customers', 'warehouses', 'mainStoreId', 'products', 'productWhStocks'));
    }

    public function update(Request $request, $id)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.edit')) {
            abort(403, 'Unauthorized: You do not have permission to edit Direct Delivery Challans.');
        }

        $dc = DeliveryChallan::with('items')->findOrFail($id);
        if ($dc->is_invoiced) {
            return redirect()->route('direct-dc.index')->with('error', 'Cannot edit an invoiced DC.');
        }

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'dc_date' => 'required|date',
            'reference_no' => 'nullable|string',
            'product_id' => 'required|array',
            'product_id.*' => 'required|exists:products,id',
            'qty' => 'required|array',
            'loose_qty' => 'nullable|array',
            'description' => 'nullable|array',
            'color' => 'nullable|array',
            'price' => 'required|array',
            'warehouse_id' => 'required|exists:warehouses,id',
            'row_warehouse_id' => 'nullable|array',
            'row_warehouse_id.*' => 'nullable|exists:warehouses,id',
            'warehouse_breakdown' => 'nullable|array',
            'remarks' => 'nullable|string'
        ]);

        DB::beginTransaction();
        try {
            $dc->update([
                'customer_id' => $validated['customer_id'],
                'dc_date' => $validated['dc_date'],
                'reference_no' => $validated['reference_no'] ?? null,
                'remarks' => $validated['remarks'] ?? ($request->comment ?? null),
                'comment' => $request->comment ?? ($validated['remarks'] ?? null)
            ]);

            $srMovements = [];

            // Restore all stock from existing items (including multi-warehouse breakdown), then apply new items
            foreach ($dc->items as $item) {
                $ppb = $item->product ? ($item->product->pieces_per_box > 0 ? $item->product->pieces_per_box : 1) : 1;
                $totalPieces = $this->computeTotalPiecesForDirectDc(
                    $item->product,
                    (float) $item->boxes,
                    (float) $item->loose_pieces,
                    $item->color
                );

                $breakdown = $this->parseWarehouseBreakdown($item->warehouse_breakdown ?? null);
                if (count($breakdown) > 1) {
                    $sumAlloc = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
                    foreach ($breakdown as $alloc) {
                        $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $item->warehouse_id);
                        $allocQty = (float) ($alloc['qty'] ?? 0);
                        if ($allocWhId <= 0 || $allocQty <= 0) continue;
                        $restorePieces = $sumAlloc > 0 ? ($totalPieces * ($allocQty / $sumAlloc)) : $allocQty;
                        $this->adjustWarehouseStock($allocWhId, (int) $item->product_id, $restorePieces, $ppb);
                    }
                } else {
                    $this->adjustWarehouseStock((int) ($item->warehouse_id ?: 1), (int) $item->product_id, $totalPieces, $ppb);
                }

                $srMovements[] = [
                    'product_id' => $item->product_id,
                    'type' => 'in',
                    'qty' => $totalPieces,
                    'ref_type' => 'direct_dc',
                    'ref_id' => $dc->id,
                    'note' => 'DC Edit Revert: ' . $dc->dc_number,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $item->delete();
            }

            $outMovements = $this->processDirectDcLineItems($dc, $request, $validated, true);
            $srMovements = array_merge($srMovements, $outMovements);

            if (!empty($srMovements)) {
                DB::table('stock_movements')->insert($srMovements);
            }

            if ($dc->sale_id) {
                $sale = Sale::find($dc->sale_id);
                if ($sale) {
                    $sale->recalculateDeliveryStatus();
                }
            }
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $filename = time() . '_' . $file->getClientOriginalName();
                $file->move(public_path('uploads/attachments'), $filename);
                $dc->attachment = $filename;
                $dc->save();
            }

            DB::commit();
            return redirect()->route('direct-dc.index')->with('success', 'Direct Delivery Challan updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error updating Direct DC: ' . $e->getMessage());
        }
    }

    private function getItemDisplayData($item)
    {
        $product = $item->product;
        $variant = [];
        $colorData = $item->color;
        if (!empty($colorData)) {
            $b64 = base64_decode($colorData, true);
            if ($b64 !== false) $variant = json_decode($b64, true) ?: [];
            if (empty($variant)) $variant = json_decode($colorData, true) ?: [];
        }

        $sizeMode = optional($product)->size_mode ?? 'by_size';
        $vUnit = strtolower($variant['unit'] ?? optional(optional($product)->unit)->name ?? '');

        $dispQtyFactor = 1;
        $unitName = 'Pcs';

        if (in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
            if (in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces'])) {
                $unitName = 'Pcs';
                $wtConv = (float)($variant['conv_factor'] ?? optional($product)->pieces_per_box ?? 1);
                if ($wtConv <= 0) $wtConv = 1;
                $dispQtyFactor = 1 / $wtConv;
            } elseif (in_array($vUnit, ['in', 'inch', 'inches'])) {
                $unitName = 'In';
                $dispQtyFactor = 12;
            } elseif (in_array($vUnit, ['mm', 'millimeter', 'millimeters'])) {
                $unitName = 'Mm';
                $dispQtyFactor = 1000;
            } elseif (in_array($vUnit, ['gm', 'g'])) {
                $unitName = 'Gm';
                $dispQtyFactor = 1000;
            } else {
                $unitName = ($sizeMode === 'by_meter') ? 'Meter' : (($sizeMode === 'by_feet') ? 'Feet' : 'Kg');
                $dispQtyFactor = 1;
            }
        } elseif ($sizeMode === 'by_cartons') {
            $unitName = 'Ctn';
        } elseif ($sizeMode === 'by_boxes') {
            $unitName = 'Box';
        } else {
            $unitName = optional(optional($product)->unit)->name ?: 'Pcs';
        }

        if ((float)$item->boxes > 0) {
            $displayQty = (float)$item->boxes + ((float)$item->loose_pieces / (optional($product)->pieces_per_box > 0 ? $product->pieces_per_box : 1));
        } elseif ($item->sale_item_id && (float)$item->delivered_qty > 0) {
            $displayQty = (float)$item->delivered_qty * $dispQtyFactor;
        } else {
            $displayQty = (float)$item->delivered_qty;
        }

        $rate = (float)($item->price > 0 ? $item->price : optional($item->saleItem)->price ?? 0);
        $amount = round($displayQty * $rate, 2);

        return [
            'display_qty' => $displayQty,
            'unit' => $unitName,
            'rate' => $rate,
            'amount' => $amount,
            'disp_factor' => $dispQtyFactor,
            'conv_factor' => (float)($variant['conv_factor'] ?? 1),
            'size_mode' => $sizeMode,
        ];
    }

    public function consolidatePreview(Request $request)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.consolidate') && !auth()->user()->can('delivery_challans.generate_invoice')) {
            abort(403, 'Unauthorized: You do not have permission to consolidate Delivery Challans.');
        }

        $dcIds = $request->input('dc_ids');
        if (empty($dcIds) || !is_array($dcIds)) {
            if ($request->query('dc_ids')) {
                $dcIds = is_array($request->query('dc_ids')) ? $request->query('dc_ids') : explode(',', $request->query('dc_ids'));
            } elseif (session('consolidate_dc_ids')) {
                $dcIds = session('consolidate_dc_ids');
            } else {
                return redirect()->route('direct-dc.index')->with('error', 'No DCs selected. Please select Delivery Challan(s) to consolidate.');
            }
        }

        // Cache selected DC IDs in session to support page reload / refresh
        session(['consolidate_dc_ids' => $dcIds]);

        $dcs = DeliveryChallan::with(['items.product', 'items.saleItem', 'customer', 'sale.customer_relation'])->whereIn('id', $dcIds)->get();
        if ($dcs->isEmpty()) {
            return redirect()->route('direct-dc.index')->with('error', 'Selected DCs not found.');
        }

        $firstDc = $dcs->first();
        $customerId = $firstDc->customer_id ?: optional($firstDc->sale)->customer_id;

        foreach ($dcs as $dc) {
            $dcCustomerId = $dc->customer_id ?: optional($dc->sale)->customer_id;
            if ($dcCustomerId != $customerId) {
                return redirect()->route('direct-dc.index')->with('error', 'Only DCs from the SAME customer can be consolidated together.');
            }
            if ($dc->is_invoiced) {
                return redirect()->route('direct-dc.index')->with('error', "DC {$dc->dc_number} is already invoiced.");
            }
        }

        $distinctSaleIds = $dcs->pluck('sale_id')->filter()->unique();
        if ($distinctSaleIds->count() > 1) {
            $soNumbers = Sale::whereIn('id', $distinctSaleIds)->pluck('invoice_no')->filter()->implode(', ');
            return redirect()->route('direct-dc.index')->with('error', "Different Sales Orders (" . ($soNumbers ?: 'Multiple SOs') . ") ki Delivery Challans ko aik sath consolidate nahi kiya ja sakta! Sirf aik hi Sales Order ki DCs select karein.");
        }

        $hasSalesOrder = $dcs->contains(function($d) { return !empty($d->sale_id); });
        $hasDirectDc = $dcs->contains(function($d) { return empty($d->sale_id); });
        if ($hasSalesOrder && $hasDirectDc) {
            return redirect()->route('direct-dc.index')->with('error', "Direct Delivery Challan aur Sales Order ki Delivery Challan ko aik sath consolidate nahi kiya ja sakta.");
        }

        $customer = $firstDc->customer ?: (optional($firstDc->sale)->customer_relation ?: Customer::find($customerId));
        
        // Keep each DC item as its own row (matching how it was created in Delivery Challan)
        $mergedItems = [];
        foreach ($dcs as $dc) {
            foreach ($dc->items as $item) {
                $itemData = $this->getItemDisplayData($item);
                $mergedItems[] = [
                    'dc_item_id' => $item->id,
                    'dc_id' => $dc->id,
                    'dc_number' => $dc->dc_number,
                    'product' => $item->product,
                    'product_id' => $item->product_id,
                    'warehouse_id' => $item->warehouse_id,
                    'color' => $item->color,
                    'description' => $item->description,
                    'price' => $itemData['rate'],
                    'unit' => $itemData['unit'],
                    'display_qty' => $itemData['display_qty'],
                    'delivered_qty' => $itemData['display_qty'],
                    'amount' => $itemData['amount'],
                    'disp_factor' => $itemData['disp_factor'],
                    'size_mode' => $itemData['size_mode'],
                ];
            }
        }

        $exclude = ['PO', 'PINV', 'DC', 'DDC', 'GRN', 'DGRN', 'SR', 'PRET', 'QUO', 'SO', 'SQ', 'INVSLE'];
        $dbSeries = \App\Models\InvoiceSeries::whereNotIn('prefix', $exclude)->orderByRaw("CASE WHEN prefix = 'INV' THEN 0 ELSE 1 END, is_default DESC, id ASC")->get();
        $standardDefs = \App\Models\InvoiceSeries::standardDefinitions();
        $seriesList = [];
        foreach ($dbSeries as $s) {
            $label = $standardDefs[$s->prefix]['name'] ?? ($s->prefix . ' Invoice');
            $seriesList[$s->prefix] = [
                'label' => $label,
                'next_no' => \App\Models\InvoiceSeries::generateNextNo($s->prefix)
            ];
        }
        
        // Fallback if table is empty
        if (empty($seriesList)) {
            $seriesList = [
                'INV' => ['label' => 'Standard Invoice', 'next_no' => \App\Models\InvoiceSeries::generateNextNo('INV')],
                'TAX' => ['label' => 'Tax Invoice', 'next_no' => \App\Models\InvoiceSeries::generateNextNo('TAX')],
                'CO'  => ['label' => 'Company Invoice', 'next_no' => \App\Models\InvoiceSeries::generateNextNo('CO')],
            ];
        }

        $mainStoreId = Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? 1;
        $warehouses = Warehouse::orderByRaw("CASE WHEN id = {$mainStoreId} THEN 0 ELSE 1 END, is_shop DESC, id ASC")->get();

        return view('admin_panel.direct_dc.consolidate_preview', compact('dcs', 'customer', 'mergedItems', 'dcIds', 'customerId', 'seriesList', 'warehouses', 'mainStoreId'));
    }

    public function consolidateIndex()
    {
        $customers = Customer::orderBy('customer_name')->get();
        return view('admin_panel.direct_dc.consolidate', compact('customers'));
    }

    public function fetchCustomerDCs($customerId)
    {
        $dcs = DeliveryChallan::with(['items.product', 'items.saleItem'])
            ->where(function($q) use ($customerId) {
                $q->where('customer_id', $customerId)
                  ->orWhereHas('sale', function($sq) use ($customerId) {
                      $sq->where('customer_id', $customerId);
                  });
            })
            ->where('is_invoiced', 0)
            ->get();
            
        // Map to simpler format for frontend
        $data = $dcs->map(function($dc) {
            $total = $dc->items->sum(function($item) {
                $itemData = $this->getItemDisplayData($item);
                return $itemData['amount'];
            });
            return [
                'id' => $dc->id,
                'dc_number' => $dc->dc_number,
                'dc_date' => \Carbon\Carbon::parse($dc->dc_date)->format('d M, Y'),
                'items_count' => $dc->items->count(),
                'total_amount' => number_format($total, 2, '.', '')
            ];
        });
        
        return response()->json($data);
    }

    public function consolidateStore(Request $request)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.consolidate') && !auth()->user()->can('delivery_challans.generate_invoice')) {
            abort(403, 'Unauthorized: You do not have permission to consolidate Delivery Challans.');
        }

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'dc_ids' => 'required|array',
            'dc_ids.*' => 'required|exists:delivery_challans,id',
            'prefix' => 'nullable|string|max:20',
            'sale_date' => 'nullable|date',
        ]);

        DB::beginTransaction();
        try {
            $dcs = DeliveryChallan::with(['items.product', 'items.saleItem', 'sale'])
                ->whereIn('id', $validated['dc_ids'])
                ->where(function($q) use ($validated) {
                    $q->where('customer_id', $validated['customer_id'])
                      ->orWhereHas('sale', function($sq) use ($validated) {
                          $sq->where('customer_id', $validated['customer_id']);
                      });
                })
                ->where('is_invoiced', 0)
                ->get();
                
            if ($dcs->isEmpty()) {
                return redirect()->back()->with('error', 'No valid un-invoiced DCs selected.');
            }

            $distinctSaleIds = $dcs->pluck('sale_id')->filter()->unique();
            if ($distinctSaleIds->count() > 1) {
                $soNumbers = Sale::whereIn('id', $distinctSaleIds)->pluck('invoice_no')->filter()->implode(', ');
                return redirect()->route('direct-dc.index')->with('error', "Different Sales Orders (" . ($soNumbers ?: 'Multiple SOs') . ") ki Delivery Challans ko aik sath consolidate nahi kiya ja sakta! Sirf aik hi Sales Order ki DCs select karein.");
            }

            $hasSalesOrder = $dcs->contains(function($d) { return !empty($d->sale_id); });
            $hasDirectDc = $dcs->contains(function($d) { return empty($d->sale_id); });
            if ($hasSalesOrder && $hasDirectDc) {
                return redirect()->route('direct-dc.index')->with('error', "Direct Delivery Challan aur Sales Order ki Delivery Challan ko aik sath consolidate nahi kiya ja sakta.");
            }

            // Create Master Sale Invoice
            $sale = new Sale();
            $sale->customer_id = $validated['customer_id'];
            $sale->sale_type = 'direct_sale';
            $sale->sale_status = 'posted';
            $sale->delivery_status = 'delivered'; // already delivered
            
            $refs = [];
            foreach($dcs as $dc) {
                if (!empty($dc->reference_no)) {
                    $refs[] = $dc->reference_no;
                } elseif ($dc->sale && !empty($dc->sale->reference)) {
                    $refs[] = $dc->sale->reference;
                }
            }
            $refs = array_unique($refs);
            if (!empty($refs)) {
                $sale->reference = implode(', ', $refs);
            } else {
                $sale->reference = null;
            }
            
            
            // Allow backdating invoice if sale_date is provided
            if ($request->filled('sale_date')) {
                $sale->created_at = \Carbon\Carbon::parse($request->sale_date)->format('Y-m-d H:i:s');
            }
            $invoiceDate = $sale->created_at ? $sale->created_at->format('Y-m-d') : now()->format('Y-m-d');

            // Assign Invoice Number according to user input or selected prefix
            $chosenPrefix = $request->input('prefix');
            $prefix = !empty($chosenPrefix) ? strtoupper(trim($chosenPrefix)) : 'INV';
            $invInput = $request->input('invoice_no') ?: $request->input('Invoice_no');

            if ($invInput) {
                $sale->invoice_no = \App\Models\InvoiceSeries::normalizeNumber($invInput, $prefix);
            } else {
                $sale->invoice_no = \App\Models\InvoiceSeries::generateNextNo($prefix);
            }

            if (Sale::where('invoice_no', $sale->invoice_no)->exists()) {
                throw new \Exception("Invoice Number '{$sale->invoice_no}' already exists. Please use a unique invoice number.");
            }
            \App\Models\InvoiceSeries::incrementCounterForInvoice($sale->invoice_no);

            // Collect items and aggregate totals
            $totalBillAmount = 0;
            $totalPieces = 0;
            $saleItemsData = [];
            $newStockDeductions = [];

            $inputItems = $request->input('items');
            if (!$inputItems || !is_array($inputItems)) {
                $inputItems = [];
                foreach ($dcs as $dc) {
                    foreach ($dc->items as $item) {
                        $itemData = $this->getItemDisplayData($item);
                        $inputItems[] = [
                            'is_new' => 0,
                            'dc_item_id' => $item->id,
                            'product_id' => $item->product_id,
                            'warehouse_id' => $item->warehouse_id,
                            'display_qty' => $itemData['display_qty'],
                            'price' => $itemData['rate'],
                            'discount_amount' => 0,
                            'color' => $item->color,
                            'description' => $item->description,
                            'disp_factor' => $itemData['disp_factor'],
                            'size_mode' => $itemData['size_mode'],
                        ];
                    }
                }
            }

            foreach ($inputItems as $mi) {
                $isNewItem = !empty($mi['is_new']) && (string) $mi['is_new'] === '1';
                $displayQty = max(0, (float) ($mi['display_qty'] ?? 0));
                $looseQty = max(0, (float) ($mi['loose_qty'] ?? 0));
                if ($displayQty <= 0 && (!$isNewItem || $looseQty <= 0)) {
                    continue;
                }

                $rate = max(0, (float) ($mi['price'] ?? 0));

                if ($isNewItem) {
                    $resolved = $this->resolveNewConsolidationItem($mi, $displayQty, $looseQty, $rate);
                    if (!$resolved) {
                        continue;
                    }
                    $resolved['sale_item']['_is_new_for_dc'] = true;
                    $resolved['sale_item']['_dc_display_qty'] = $resolved['dc_display_qty'];
                    $saleItemsData[] = $resolved['sale_item'];
                    $newStockDeductions[] = $resolved['stock_deduction'];
                    $totalBillAmount += $resolved['sale_item']['total'];
                    $totalPieces += $resolved['dc_display_qty'];
                    continue;
                }

                $discountAmt = max(0, (float) ($mi['discount_amount'] ?? 0));
                $lineGross = round($displayQty * $rate, 2);
                $lineTotal = max(0, round($lineGross - $discountAmt, 2));
                $discountPercent = $lineGross > 0 ? round((min($lineGross, $discountAmt) / $lineGross) * 100, 4) : 0;

                if (empty($mi['product_id'])) {
                    continue;
                }

                $product = Product::find($mi['product_id']);
                $sizeMode = $product ? $product->size_mode : ($mi['size_mode'] ?? 'by_size');
                $dispFactor = (float) ($mi['disp_factor'] ?? 1);
                if ($dispFactor <= 0) {
                    $dispFactor = 1;
                }

                // For by_kg / by_gm / by_meter / by_feet, qty in sale_items is stored in base unit (Kg / Meter / Feet)
                if ($product && in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
                    $storedQty = $displayQty / $dispFactor;
                } else {
                    $storedQty = $displayQty;
                }

                $saleItemsData[] = [
                    'product_id' => $mi['product_id'],
                    'product_set_id' => null,
                    'warehouse_id' => $mi['warehouse_id'] ?? 1,
                    'warehouse_breakdown' => null,
                    'brand_id' => optional($product)->brand_id,
                    'unit_id' => optional($product)->unit_id,
                    'size_mode' => $sizeMode,
                    'color' => $mi['color'] ?? null,
                    'description' => $mi['description'] ?? null,
                    'product_name' => optional($product)->item_name ?? 'Product #' . $mi['product_id'],
                    'qty' => $storedQty,
                    'total_pieces' => $storedQty,
                    'loose_pieces' => 0,
                    'price' => $rate,
                    'discount_amount' => $discountAmt,
                    'discount_percent' => $discountPercent,
                    'discount_type' => 'pkr',
                    'total' => $lineTotal,
                    'delivered_qty' => $storedQty,
                ];

                $totalBillAmount += $lineTotal;
                $totalPieces += $displayQty;
            }

            if (empty($saleItemsData)) {
                throw new \Exception('Cannot generate an invoice with zero valid items.');
            }

            $firstOriginalSaleId = $dcs->pluck('sale_id')->filter()->first();
            if ($firstOriginalSaleId) {
                $sale->parent_quotation_id = $firstOriginalSaleId;
                if (empty($sale->reference)) {
                    $origSale = \App\Models\Sale::find($firstOriginalSaleId);
                    if ($origSale && !empty($origSale->reference)) {
                        $sale->reference = $origSale->reference;
                    }
                }
            }

            $sale->total_bill_amount = $totalBillAmount;
            $sale->total_net = $totalBillAmount;
            $sale->total_items = $totalPieces;
            $sale->cash = 0;
            $sale->change = 0;
            $sale->save();

            $targetDirectDc = !$hasSalesOrder ? $dcs->first() : null;
            $hasDcBreakdownCol = $targetDirectDc ? self::hasWarehouseBreakdownColumn() : false;

            // Create Sale Items (assign non-fillable fields explicitly so snapshots persist)
            foreach ($saleItemsData as $si) {
                $productName = $si['product_name'] ?? null;
                $sizeModeVal = $si['size_mode'] ?? null;
                $isNewForDc = !empty($si['_is_new_for_dc']);
                $dcDisplayQty = (float) ($si['_dc_display_qty'] ?? ($si['qty'] ?? 0));
                unset($si['product_name'], $si['size_mode'], $si['_is_new_for_dc'], $si['_dc_display_qty']);

                $saleItem = new \App\Models\SaleItem($si);
                $saleItem->sale_id = $sale->id;
                $saleItem->product_name = $productName;
                $saleItem->size_mode = $sizeModeVal;
                $saleItem->save();

                // Mirror newly added items onto the Direct DC so /direct-dc item count, product list, and DC print stay in sync
                // (Skip for Sales Order DCs so SO delivery status and SO DC reporting are not distorted)
                if ($targetDirectDc && $isNewForDc) {
                    $dcItemData = [
                        'delivery_challan_id' => $targetDirectDc->id,
                        'sale_item_id' => $saleItem->id,
                        'product_id' => $saleItem->product_id,
                        'description' => $saleItem->product_id
                            ? $saleItem->description
                            : trim(($productName ?? 'Item') . ($saleItem->description ? ' ' . $saleItem->description : '')),
                        'color' => $saleItem->color,
                        'warehouse_id' => $saleItem->warehouse_id,
                        'delivered_qty' => $dcDisplayQty,
                        'price' => $saleItem->price,
                        'boxes' => $dcDisplayQty,
                        'loose_pieces' => 0,
                    ];
                    if ($hasDcBreakdownCol) {
                        $dcItemData['warehouse_breakdown'] = $saleItem->warehouse_breakdown;
                    }
                    DeliveryChallanItem::create($dcItemData);
                }
            }

            // Deduct warehouse stock ONLY for newly added items (DC items were already deducted on DC creation)
            if (!empty($newStockDeductions)) {
                $this->deductStockForNewConsolidationItems($sale, $newStockDeductions);
            }

            // Update DCs
            foreach ($dcs as $dc) {
                $originalSaleId = $dc->sale_id;
                if (!$dc->sale_id) {
                    $dc->sale_id = $sale->id;
                }
                if (!$dc->customer_id) {
                    $dc->customer_id = $validated['customer_id'];
                }
                $dc->invoice_id = $sale->id;
                $dc->is_invoiced = 1;
                $dc->save();

                if ($originalSaleId && $originalSaleId != $sale->id) {
                    $parentSale = Sale::find($originalSaleId);
                    if ($parentSale) {
                        $parentSale->recalculateDeliveryStatus();
                        $uninvoicedDcsCount = DeliveryChallan::where('sale_id', $parentSale->id)->where('is_invoiced', 0)->count();
                        if ($parentSale->delivery_status === 'delivered' && $uninvoicedDcsCount === 0) {
                            $parentSale->sale_status = 'posted';
                            $parentSale->save();
                        }
                    }
                }
            }

            // Post Ledger
            $balanceService = app(\App\Services\BalanceService::class);
            $custForVoucher = Customer::find($validated['customer_id']);
            if ($custForVoucher) {
                // 1. New Professional Ledger
                $balanceService->createSaleVoucher(
                    $custForVoucher,
                    $sale->total_net,
                    $sale->invoice_no,
                    $invoiceDate
                );
                
                // 2. Legacy CustomerLedger
                $ledger = \App\Models\CustomerLedger::where('customer_id', $custForVoucher->id)->latest('id')->first();
                $prev_bal = $ledger ? $ledger->closing_balance : ($custForVoucher->previous_balance ?? 0);
                $new_bal = $prev_bal + $sale->total_net;
                
                \App\Models\CustomerLedger::create([
                    'customer_id' => $custForVoucher->id,
                    'admin_or_user_id' => auth()->id() ?? 1,
                    'description' => 'Sale Invoice #'.$sale->invoice_no,
                    'previous_balance' => $prev_bal,
                    'closing_balance' => $new_bal,
                    'opening_balance' => 0,
                ]);
                
                // 3. Update Customer Master
                $custForVoucher->previous_balance = $new_bal;
                $custForVoucher->save();
            }

            DB::commit();
            session()->forget('consolidate_dc_ids');
            return redirect()->route('sale.index')->with('success', 'DCs successfully consolidated into Invoice: ' . $sale->invoice_no);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Consolidation failed: ' . $e->getMessage());
        }
    }

    /**
     * Decode a base64 or JSON variant payload from the item color field.
     */
    private function decodeVariantPayload($rawColor): array
    {
        if (empty($rawColor)) {
            return [];
        }
        $b64 = base64_decode((string) $rawColor, true);
        if ($b64 !== false) {
            $decoded = json_decode($b64, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        $decoded = is_string($rawColor) ? json_decode($rawColor, true) : $rawColor;
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Build SaleItem payload and stock-deduction descriptor for an item added during DC consolidation.
     */
    private function resolveNewConsolidationItem(
        array $mi,
        float $displayQty,
        float $looseQty,
        float $rate
    ): ?array {
        $whId = (int) ($mi['warehouse_id'] ?? 1);
        if ($whId <= 0) {
            $whId = 1;
        }

        $computeDiscount = function (float $lineGross) use ($mi): array {
            if (isset($mi['discount_percent']) && $mi['discount_percent'] !== '' && $mi['discount_percent'] !== null) {
                $pct = max(0, min(100, (float) $mi['discount_percent']));
                $amt = round(($lineGross * $pct) / 100, 2);
                $type = 'percent';
            } else {
                $amt = max(0, (float) ($mi['discount_amount'] ?? 0));
                $pct = $lineGross > 0 ? round((min($lineGross, $amt) / $lineGross) * 100, 4) : 0;
                $type = 'pkr';
            }
            $total = max(0, round($lineGross - $amt, 2));
            return [$amt, $pct, $type, $total];
        };

        // Handle Product Set items
        if (!empty($mi['product_set_id'])) {
            $set = \App\Models\ProductSet::with('items.product')->find((int) $mi['product_set_id']);
            if (!$set) {
                return null;
            }
            $setQty = $displayQty + $looseQty;
            $lineGross = round($setQty * $rate, 2);
            [$discountAmt, $discountPercent, $discountType, $lineTotal] = $computeDiscount($lineGross);

            return [
                'dc_display_qty' => $setQty,
                'sale_item' => [
                    'product_id' => null,
                    'product_set_id' => $set->id,
                    'warehouse_id' => $whId,
                    'warehouse_breakdown' => null,
                    'brand_id' => null,
                    'unit_id' => null,
                    'size_mode' => 'std',
                    'color' => null,
                    'description' => $mi['description'] ?? ($set->code ? "[{$set->code}]" : null),
                    'product_name' => $set->name,
                    'qty' => $setQty,
                    'total_pieces' => $setQty,
                    'loose_pieces' => 0,
                    'price' => $rate,
                    'discount_amount' => $discountAmt,
                    'discount_percent' => $discountPercent,
                    'discount_type' => $discountType,
                    'total' => $lineTotal,
                    'delivered_qty' => $setQty,
                ],
                'stock_deduction' => [
                    'is_set' => true,
                    'set' => $set,
                    'set_count' => $setQty,
                    'warehouse_id' => $whId,
                ],
            ];
        }

        if (empty($mi['product_id'])) {
            return null;
        }

        $product = Product::with('unit')->find((int) $mi['product_id']);
        if (!$product) {
            return null;
        }

        $ppb = (float) ($product->pieces_per_box > 0 ? $product->pieces_per_box : 1);
        $sizeMode = $product->size_mode ?? ($mi['size_mode'] ?? 'by_pieces');
        $variant = $this->decodeVariantPayload($mi['color'] ?? null);
        $vUnit = strtolower(trim($variant['unit'] ?? $mi['unit'] ?? optional($product->unit)->name ?? ''));
        $isPcsUnit = in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces']);

        if (in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
            if ($isPcsUnit) {
                $wtConv = (float) ($variant['conv_factor'] ?? $ppb);
                if ($wtConv <= 0) {
                    $wtConv = 1;
                }
                $dispFactor = 1 / $wtConv;
            } elseif (in_array($vUnit, ['in', 'inch', 'inches'])) {
                $dispFactor = 12;
            } elseif (in_array($vUnit, ['mm', 'millimeter', 'millimeters', 'gm', 'g'])) {
                $dispFactor = 1000;
            } elseif (!empty($variant['conv_factor']) && (float) $variant['conv_factor'] > 0) {
                $dispFactor = 1 / (float) $variant['conv_factor'];
            } else {
                $dispFactor = (float) ($mi['disp_factor'] ?? 1);
                if ($dispFactor <= 0) {
                    $dispFactor = 1;
                }
            }
            $stockPieces = $displayQty / $dispFactor;
            $storedQty = $displayQty;
            $dcDisplayQty = $displayQty;
            $lineGross = round($displayQty * $rate, 2);
        } elseif (in_array($sizeMode, ['by_cartons', 'by_box', 'by_size'])) {
            if ($isPcsUnit) {
                $stockPieces = $displayQty + $looseQty;
                $storedQty = $ppb > 0 ? ($stockPieces / $ppb) : $stockPieces;
                $dcDisplayQty = $stockPieces;
                $lineGross = round($stockPieces * $rate, 2);
            } else {
                $stockPieces = ($displayQty * $ppb) + $looseQty;
                $storedQty = $ppb > 0 ? ($stockPieces / $ppb) : $stockPieces;
                $dcDisplayQty = $storedQty;
                $piecePrice = $ppb > 0 ? ($rate / $ppb) : $rate;
                $lineGross = round(($displayQty * $rate) + ($looseQty * $piecePrice), 2);
            }
        } else {
            $stockPieces = $displayQty + $looseQty;
            $storedQty = $stockPieces;
            $dcDisplayQty = $stockPieces;
            $lineGross = round($stockPieces * $rate, 2);
        }

        [$discountAmt, $discountPercent, $discountType, $lineTotal] = $computeDiscount($lineGross);

        $breakdown = $this->parseWarehouseBreakdown($mi['warehouse_breakdown'] ?? null);
        if (count($breakdown) > 0) {
            $whId = (int) ($breakdown[0]['wh_id'] ?? $breakdown[0]['warehouse_id'] ?? $whId);
        }

        return [
            'dc_display_qty' => $dcDisplayQty,
            'sale_item' => [
                'product_id' => $product->id,
                'product_set_id' => null,
                'warehouse_id' => $whId,
                'warehouse_breakdown' => count($breakdown) > 1 ? json_encode($breakdown) : null,
                'brand_id' => $product->brand_id,
                'unit_id' => $product->unit_id,
                'size_mode' => $sizeMode,
                'color' => $mi['color'] ?? null,
                'description' => $mi['description'] ?? null,
                'product_name' => $product->item_name,
                'qty' => $storedQty,
                'total_pieces' => $stockPieces,
                'loose_pieces' => $looseQty,
                'price' => $rate,
                'discount_amount' => $discountAmt,
                'discount_percent' => $discountPercent,
                'discount_type' => $discountType,
                'total' => $lineTotal,
                'delivered_qty' => $stockPieces,
            ],
            'stock_deduction' => [
                'is_set' => false,
                'product_id' => $product->id,
                'ppb' => $ppb,
                'stock_pieces' => $stockPieces,
                'warehouse_id' => $whId,
                'breakdown' => $breakdown,
            ],
        ];
    }

    /**
     * Deduct WarehouseStock and log stock_movements for items newly added during DC consolidation.
     */
    private function deductStockForNewConsolidationItems(Sale $sale, array $deductions): void
    {
        $warehouseNames = Warehouse::pluck('warehouse_name', 'id');
        $movements = [];
        $now = now();

        foreach ($deductions as $ded) {
            if (!empty($ded['is_set'])) {
                $set = $ded['set'];
                $setCount = (float) $ded['set_count'];
                $targetWhId = (int) $ded['warehouse_id'];

                foreach ($set->items as $setItem) {
                    $p = $setItem->product;
                    if (!$p) {
                        continue;
                    }
                    $pMode = $p->size_mode ?? '';
                    $itemSetQty = (float) $setItem->quantity * $setCount;
                    $qtyDeduct = $itemSetQty;

                    if ($pMode === 'by_kg' || $pMode === 'by_gm') {
                        $conv = (float) ($setItem->conv_factor > 0 ? $setItem->conv_factor : 0);
                        $wpp = (float) ($setItem->weight_per_piece > 0 ? $setItem->weight_per_piece : 0);
                        $unit = strtolower(trim($setItem->variant_unit ?? ''));
                        if ($unit === 'gm' || $unit === 'g') {
                            $qtyDeduct = $itemSetQty / 1000.0;
                        } elseif (in_array($unit, ['pcs', 'pc', 'piece', 'pieces']) || ($conv > 0 && $conv != 1) || $wpp > 0) {
                            if ($conv > 0 && $conv != 1) {
                                $qtyDeduct = $itemSetQty * $conv;
                            } elseif ($wpp > 0) {
                                $qtyDeduct = $itemSetQty * ($wpp / 1000.0);
                            }
                        }
                    } elseif ($pMode === 'by_meter' || $pMode === 'by_feet') {
                        $conv = (float) ($setItem->conv_factor > 0 ? $setItem->conv_factor : 1);
                        $qtyDeduct = $itemSetQty * ($conv > 0 ? $conv : 1);
                    }

                    $pPpb = (float) ($p->pieces_per_box > 0 ? $p->pieces_per_box : 1);
                    $this->adjustWarehouseStock($targetWhId, (int) $p->id, -$qtyDeduct, $pPpb);
                    $movements[] = [
                        'product_id' => $p->id,
                        'type' => 'out',
                        'qty' => -$qtyDeduct,
                        'ref_type' => 'sale',
                        'ref_id' => $sale->id,
                        'note' => 'Sale Posted #' . $sale->invoice_no . ' (Set: ' . $set->name . ' x' . $setCount . ')',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                continue;
            }

            $productId = (int) $ded['product_id'];
            $ppb = (float) $ded['ppb'];
            $stockPieces = (float) $ded['stock_pieces'];
            $whId = (int) $ded['warehouse_id'];
            $breakdown = $ded['breakdown'] ?? [];

            if (count($breakdown) > 1) {
                $sumAlloc = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
                foreach ($breakdown as $alloc) {
                    $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $whId);
                    $allocQty = (float) ($alloc['qty'] ?? 0);
                    if ($allocWhId <= 0 || $allocQty <= 0) {
                        continue;
                    }
                    $allocPieces = $sumAlloc > 0 ? ($stockPieces * ($allocQty / $sumAlloc)) : $allocQty;
                    $this->adjustWarehouseStock($allocWhId, $productId, -$allocPieces, $ppb);
                    $whLabel = $warehouseNames[$allocWhId] ?? "Warehouse #{$allocWhId}";
                    $movements[] = [
                        'product_id' => $productId,
                        'type' => 'out',
                        'qty' => -$allocPieces,
                        'ref_type' => 'sale',
                        'ref_id' => $sale->id,
                        'note' => "Sale Posted #{$sale->invoice_no} ({$whLabel})",
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            } else {
                $this->adjustWarehouseStock($whId, $productId, -$stockPieces, $ppb);
                $whLabel = $warehouseNames[$whId] ?? "Warehouse #{$whId}";
                $movements[] = [
                    'product_id' => $productId,
                    'type' => 'out',
                    'qty' => -$stockPieces,
                    'ref_type' => 'sale',
                    'ref_id' => $sale->id,
                    'note' => "Sale Posted #{$sale->invoice_no} ({$whLabel})",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($movements)) {
            DB::table('stock_movements')->insert($movements);
        }
    }

    /**
     * Revert an orphaned invoiced Delivery Challan (whose linked invoice was deleted) back to un-invoiced.
     */
    public function uninvoice($id)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.consolidate') && !auth()->user()->can('delivery_challans.generate_invoice') && !auth()->user()->can('direct_dc.edit')) {
            $msg = 'Unauthorized: You do not have permission to un-invoice Delivery Challans.';
            return request()->ajax() || request()->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : redirect()->back()->with('error', $msg);
        }

        $dc = DeliveryChallan::with(['sale', 'invoice'])->findOrFail($id);

        $liveInvoice = null;
        if ($dc->invoice) {
            $liveInvoice = $dc->invoice;
        } elseif ($dc->sale && $dc->sale->sale_type !== 'sales_order' && $dc->sale->sale_type !== 'quotation') {
            $liveInvoice = $dc->sale;
        } elseif ($dc->sale && $dc->sale->sale_type === 'sales_order' && $dc->sale->sale_status === 'posted' && (empty($dc->invoice_id) || (int) $dc->invoice_id === (int) $dc->sale_id)) {
            $liveInvoice = $dc->sale;
        }

        if ($liveInvoice) {
            $invLabel = $liveInvoice->invoice_no ?: ('#' . $liveInvoice->id);
            $msg = "Cannot un-invoice {$dc->dc_number}! Linked Invoice ({$invLabel}) still exists. Pehle /sale se us invoice ko delete karein.";
            return request()->ajax() || request()->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->back()->with('error', $msg);
        }

        DB::beginTransaction();
        try {
            if ($dc->sale_id && (!$dc->sale || $dc->sale->sale_type !== 'sales_order')) {
                $dc->sale_id = null;
            }
            $dc->is_invoiced = 0;
            $dc->invoice_id = null;
            $dc->save();

            if ($dc->sale_id) {
                $parentSo = Sale::find($dc->sale_id);
                if ($parentSo && $parentSo->sale_type === 'sales_order') {
                    if ($parentSo->sale_status === 'posted') {
                        $parentSo->sale_status = 'booked';
                        $parentSo->save();
                    }
                    $parentSo->recalculateDeliveryStatus();
                }
            }

            DB::commit();
            $msg = "DC {$dc->dc_number} successfully un-invoiced! Ab aap isay dubara consolidate / invoice kar sakte hain.";
            return request()->ajax() || request()->wantsJson()
                ? response()->json(['success' => true, 'message' => $msg])
                : redirect()->back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            $msg = 'Failed to un-invoice DC: ' . $e->getMessage();
            return request()->ajax() || request()->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 500)
                : redirect()->back()->with('error', $msg);
        }
    }

    public function destroy($id)
    {
        if (auth()->check() && !auth()->user()->can('direct_dc.delete')) {
            $msg = 'Unauthorized: You do not have permission to delete Direct Delivery Challans.';
            return request()->ajax() || request()->wantsJson() 
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : redirect()->back()->with('error', $msg);
        }

        return app(\App\Http\Controllers\DeliveryChallanController::class)->destroy($id);
    }
}
