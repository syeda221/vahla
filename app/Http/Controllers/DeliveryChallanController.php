<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\DeliveryChallan;
use App\Models\DeliveryChallanItem;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DeliveryChallanController extends Controller
{
    /**
     * Check once per request whether delivery_challan_items has warehouse_breakdown.
     */
    private static ?bool $hasBreakdownCol = null;

    private static function hasWarehouseBreakdownColumn(): bool
    {
        if (self::$hasBreakdownCol === null) {
            self::$hasBreakdownCol = Schema::hasColumn('delivery_challan_items', 'warehouse_breakdown');
        }
        return self::$hasBreakdownCol;
    }

    /**
     * Adjust stock for a single warehouse/product pair under row lock.
     */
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
            ]);
        }
    }

    /**
     * Parse non-empty multi-warehouse allocations from JSON or array.
     */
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
    public function index($saleId)
    {
        $sale = Sale::findOrFail($saleId);
        $challans = DeliveryChallan::with('items.product')->where('sale_id', $saleId)->get();

        return view('admin_panel.sale.delivery_challan.list', compact('sale', 'challans'));
    }

    /**
     * Resolve display quantity conversion factor and unit label for a SaleItem.
     */
    private function resolveSaleItemDisplayUnit($item): array
    {
        $variant = [];
        if (!empty($item->color)) {
            $b64 = base64_decode($item->color, true);
            if ($b64 !== false) $variant = json_decode($b64, true) ?: [];
            if (empty($variant)) $variant = json_decode($item->color, true) ?: [];
        }
        $sizeMode = $item->size_mode ?? optional($item->product)->size_mode ?? 'by_size';
        $vUnit = strtolower($variant['unit'] ?? optional(optional($item->product)->unit)->name ?? '');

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
        if (in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
            if (in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces'])) {
                $wtConv = (float)($variant['conv_factor'] ?? $item->pieces_per_box ?? 1);
                if ($wtConv <= 0) $wtConv = 1;
                $dispQtyFactor = 1 / $wtConv;
            } elseif (in_array($vUnit, ['in', 'inch', 'inches'])) {
                $dispQtyFactor = 12;
            } elseif (in_array($vUnit, ['gm', 'g', 'mm'])) {
                $dispQtyFactor = 1000;
            }
        }

        return [
            'factor' => $dispQtyFactor,
            'unit' => $vUnit,
            'size_mode' => $sizeMode,
            'variant' => $variant,
        ];
    }

    public function create($saleId)
    {
        if (auth()->check() && !auth()->user()->can('delivery_challans.create')) {
            abort(403, 'Unauthorized: You do not have permission to create Delivery Challans.');
        }

        $sale = Sale::with('items.product')->findOrFail($saleId);

        if ($sale->sale_type !== 'sales_order') {
            return redirect()->back()->with('error', 'Delivery Challans can only be created for Sales Orders.');
        }

        if ($sale->delivery_status === 'delivered') {
            return redirect()->back()->with('error', 'This order is already fully delivered.');
        }

        $warehouses = Warehouse::orderByRaw('is_shop DESC, id ASC')->get();
        $mainStoreId = Warehouse::where('warehouse_name', 'like', '%Main Store%')->value('id') ?? ($warehouses->first()->id ?? 1);

        $productIds = $sale->items->pluck('product_id')->filter()->unique()->values();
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

        return view('admin_panel.sale.delivery_challan.create', compact('sale', 'warehouses', 'mainStoreId', 'productWhStocks'));
    }

    public function store(Request $request, $saleId)
    {
        if (auth()->check() && !auth()->user()->can('delivery_challans.create')) {
            abort(403, 'Unauthorized: You do not have permission to create Delivery Challans.');
        }

        $sale = Sale::with('items.product')->findOrFail($saleId);

        if ($sale->sale_type !== 'sales_order') {
            return redirect()->back()->with('error', 'Invalid sale type.');
        }

        $quantities = $request->input('dc_qty', []);
        
        // Filter out items with 0 or empty qty
        $deliveries = array_filter($quantities, function($qty) {
            return is_numeric($qty) && $qty > 0;
        });

        $rawNewItems = $request->input('new_items', []);
        $validNewItems = [];
        if (is_array($rawNewItems)) {
            foreach ($rawNewItems as $ni) {
                $qVal = is_numeric($ni['qty'] ?? null) ? (float) $ni['qty'] : 0;
                $lVal = is_numeric($ni['loose_qty'] ?? null) ? (float) $ni['loose_qty'] : 0;
                if (!empty($ni['product_id']) && ($qVal > 0 || $lVal > 0)) {
                    $validNewItems[] = $ni;
                }
            }
        }

        if (empty($deliveries) && empty($validNewItems)) {
            return redirect()->back()->with('error', 'Please provide valid quantities to deliver or add a new item.');
        }

        $headerWhId = (int) ($request->input('header_warehouse_id') ?: 0);
        $dcWarehouseIds = $request->input('dc_warehouse_id', []);
        $dcBreakdowns = $request->input('dc_warehouse_breakdown', []);

        DB::beginTransaction();
        try {
            // Validate all quantities first
            foreach ($deliveries as $itemId => $qty) {
                $item = $sale->items->where('id', $itemId)->first();
                if (!$item) {
                    throw new \Exception('Invalid sale item selected.');
                }

                $unitInfo = $this->resolveSaleItemDisplayUnit($item);
                $dispQtyFactor = $unitInfo['factor'];
                $vUnit = $unitInfo['unit'];

                $deliveryQtyBase = $qty / $dispQtyFactor;
                
                $remaining = $item->remaining_qty;
                // Add a tiny epsilon for float comparison
                if ($deliveryQtyBase > $remaining + 0.0001) {
                    throw new \Exception("Cannot deliver {$qty} {$vUnit} of {$item->product_name}. Only " . ($remaining * $dispQtyFactor) . " remaining.");
                }
            }

            // Create DC (continue global -DCxxx sequence across all Sale Order DCs)
            $lastSoDc = DeliveryChallan::whereNotNull('sale_id')
                ->where('dc_number', 'like', '%-DC%')
                ->orderBy('id', 'desc')
                ->first();

            if ($lastSoDc && preg_match('/-DC(\d+)$/i', $lastSoDc->dc_number, $m)) {
                $dcCount = (int) $m[1] + 1;
            } else {
                $dcCount = DeliveryChallan::whereNotNull('sale_id')->count() + 1;
            }

            $baseNo = $sale->invoice_no ?: (($sale->sale_type === 'sales_order' ? 'SO-' : ($sale->sale_type === 'quotation' ? 'QUO-' : '#')) . str_pad($sale->id, 4, '0', STR_PAD_LEFT));

            $isAlreadyInvoiced = ($sale->sale_type === 'direct_sale' || $sale->sale_status === 'posted') ? 1 : 0;
            $dc = DeliveryChallan::create([
                'sale_id' => $saleId,
                'customer_id' => $sale->customer_id,
                'dc_number' => $request->input('dc_number') ?: ($baseNo . '-DC' . str_pad($dcCount, 3, '0', STR_PAD_LEFT)),
                'dc_date' => $request->input('dc_date') ?: now()->format('Y-m-d'),
                'status' => 'confirmed', // We confirm it immediately as per plan
                'is_invoiced' => $isAlreadyInvoiced,
                'invoice_id' => $isAlreadyInvoiced ? $sale->id : null,
                'remarks' => $request->input('remarks') ?: $request->input('comment'),
                'comment' => $request->input('comment') ?: $request->input('remarks'),
                'created_by' => auth()->id()
            ]);

            $hasBreakdownCol = self::hasWarehouseBreakdownColumn();
            $warehouseNames = Warehouse::pluck('warehouse_name', 'id');

            foreach ($sale->items as $item) {
                if (isset($deliveries[$item->id])) {
                    $deliveryQtyInput = (float) $deliveries[$item->id];
                    $unitInfo = $this->resolveSaleItemDisplayUnit($item);
                    $dispQtyFactor = $unitInfo['factor'];
                    $deliveryQty = $deliveryQtyInput / $dispQtyFactor;

                    $warehouseId = (int) ($dcWarehouseIds[$item->id] ?? ($headerWhId ?: ($item->warehouse_id ?? 1)));
                    if ($warehouseId <= 0) $warehouseId = 1;

                    $breakdown = $this->parseWarehouseBreakdown($dcBreakdowns[$item->id] ?? null);
                    if (count($breakdown) > 0) {
                        $warehouseId = (int) ($breakdown[0]['wh_id'] ?? $breakdown[0]['warehouse_id'] ?? $warehouseId);
                    }

                    $this->dispatchDeliveryLine(
                        $dc,
                        $baseNo,
                        $item->id,
                        $item->product,
                        $deliveryQty,
                        $deliveryQtyInput,
                        $dispQtyFactor,
                        $warehouseId,
                        $breakdown,
                        $item->color,
                        (float) $item->price,
                        $item->description ?? null,
                        $hasBreakdownCol,
                        $warehouseNames
                    );

                    // Update Sale Item
                    $item->delivered_qty += $deliveryQty;
                    $item->save();
                }
            }

            // Process newly added items (attach to both the Sales Order SaleItems and this Delivery Challan)
            $addedBillAmount = 0;
            $addedTotalPieces = 0;
            foreach ($validNewItems as $ni) {
                $resolved = $this->resolveNewOrderDcItem($ni, $headerWhId);
                if (!$resolved) {
                    continue;
                }

                $newSaleItem = new SaleItem($resolved['sale_item']);
                $newSaleItem->sale_id = $sale->id;
                $newSaleItem->product_name = $resolved['product_name'];
                $newSaleItem->size_mode = $resolved['size_mode'];
                $newSaleItem->save();

                $this->dispatchDeliveryLine(
                    $dc,
                    $baseNo,
                    $newSaleItem->id,
                    $resolved['product'],
                    $resolved['base_qty'],
                    $resolved['dc_boxes'],
                    $resolved['disp_factor'],
                    $resolved['warehouse_id'],
                    $resolved['breakdown'],
                    $resolved['sale_item']['color'],
                    $resolved['sale_item']['price'],
                    $resolved['sale_item']['description'],
                    $hasBreakdownCol,
                    $warehouseNames
                );

                $addedBillAmount += $resolved['sale_item']['total'];
                $addedTotalPieces += $resolved['base_qty'];
            }

            if ($addedBillAmount > 0 || $addedTotalPieces > 0) {
                $sale->total_bill_amount = round((float) $sale->total_bill_amount + $addedBillAmount, 2);
                $sale->total_items = (float) $sale->total_items + $addedTotalPieces;
                if ($sale->overall_discount_type === 'percent' && (float) $sale->overall_discount_value > 0) {
                    $sale->total_extradiscount = round(($sale->total_bill_amount * (float) $sale->overall_discount_value) / 100, 2);
                }
                $sale->total_net = max(0, round(
                    ($sale->total_bill_amount - (float) ($sale->total_extradiscount ?? 0))
                    + (float) ($sale->shipping_charges ?? 0)
                    + (float) ($sale->cutting_charges ?? 0),
                    2
                ));
                $sale->save();
            }

            $sale->recalculateDeliveryStatus();

            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $filename = time() . '_' . $file->getClientOriginalName();
                $file->move(public_path('uploads/attachments'), $filename);
                $dc->attachment = $filename;
                $dc->save();
            }

            DB::commit();

            $targetRoute = 'sale.index';
            if ($sale->sale_type === 'quotation') {
                $targetRoute = 'quotations.index';
            } elseif ($sale->sale_type === 'sales_order') {
                $targetRoute = 'sales_orders.index';
            }
            return redirect()->route($targetRoute)->with('success', 'Delivery Challan created successfully and stock deducted.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Delivery Challan Error: ' . $e->getMessage());
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Deduct warehouse stock, log stock_movements, and persist DeliveryChallanItem row(s).
     */
    private function dispatchDeliveryLine(
        DeliveryChallan $dc,
        string $baseNo,
        int $saleItemId,
        ?Product $product,
        float $deliveryQtyBase,
        float $dcBoxesInput,
        float $dispQtyFactor,
        int $warehouseId,
        array $breakdown,
        $color,
        float $price,
        ?string $description,
        bool $hasBreakdownCol,
        $warehouseNames
    ): void {
        $productId = $product ? $product->id : null;

        if ($productId) {
            $ppb = $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;

            if (count($breakdown) > 1) {
                $sumAllocInput = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
                foreach ($breakdown as $alloc) {
                    $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $warehouseId);
                    $allocInputQty = (float) ($alloc['qty'] ?? 0);
                    if ($allocWhId <= 0 || $allocInputQty <= 0) {
                        continue;
                    }

                    $allocBaseQty = $sumAllocInput > 0
                        ? ($deliveryQtyBase * ($allocInputQty / $sumAllocInput))
                        : ($allocInputQty / $dispQtyFactor);

                    $this->adjustWarehouseStock($allocWhId, $productId, -$allocBaseQty, $ppb);

                    $whLabel = $warehouseNames[$allocWhId] ?? ("Warehouse #{$allocWhId}");
                    StockMovement::create([
                        'product_id' => $productId,
                        'type' => 'out',
                        'qty' => -$allocBaseQty,
                        'ref_type' => 'DELIVERY_CHALLAN',
                        'ref_id' => $dc->id,
                        'note' => "DC #{$dc->dc_number} for Sale #{$baseNo} ({$whLabel})",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } else {
                $this->adjustWarehouseStock($warehouseId, $productId, -$deliveryQtyBase, $ppb);

                $whLabel = $warehouseNames[$warehouseId] ?? ("Warehouse #{$warehouseId}");
                StockMovement::create([
                    'product_id' => $productId,
                    'type' => 'out',
                    'qty' => -$deliveryQtyBase,
                    'ref_type' => 'DELIVERY_CHALLAN',
                    'ref_id' => $dc->id,
                    'note' => "DC #{$dc->dc_number} for Sale #{$baseNo} ({$whLabel})",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (count($breakdown) > 1 && !$hasBreakdownCol) {
            $sumAllocInput = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
            foreach ($breakdown as $alloc) {
                $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $warehouseId);
                $allocInputQty = (float) ($alloc['qty'] ?? 0);
                if ($allocWhId <= 0 || $allocInputQty <= 0) {
                    continue;
                }

                $allocBaseQty = $sumAllocInput > 0
                    ? ($deliveryQtyBase * ($allocInputQty / $sumAllocInput))
                    : ($allocInputQty / $dispQtyFactor);

                DeliveryChallanItem::create([
                    'delivery_challan_id' => $dc->id,
                    'sale_item_id' => $saleItemId,
                    'product_id' => $productId,
                    'color' => $color,
                    'warehouse_id' => $allocWhId,
                    'delivered_qty' => $allocBaseQty,
                    'boxes' => $dcBoxesInput > 0 ? $allocInputQty : 0,
                    'loose_pieces' => 0,
                    'price' => $price,
                    'description' => $description,
                ]);
            }
        } else {
            $dcItemPayload = [
                'delivery_challan_id' => $dc->id,
                'sale_item_id' => $saleItemId,
                'product_id' => $productId,
                'color' => $color,
                'warehouse_id' => $warehouseId,
                'delivered_qty' => $deliveryQtyBase,
                'boxes' => $dcBoxesInput,
                'loose_pieces' => 0,
                'price' => $price,
                'description' => $description,
            ];
            if ($hasBreakdownCol) {
                $dcItemPayload['warehouse_breakdown'] = count($breakdown) > 1 ? json_encode($breakdown) : null;
            }
            DeliveryChallanItem::create($dcItemPayload);
        }
    }

    /**
     * Resolve SaleItem and DC payload for a new item added on the create-dc page.
     */
    private function resolveNewOrderDcItem(array $ni, int $headerWhId): ?array
    {
        $product = Product::with('unit')->find((int) ($ni['product_id'] ?? 0));
        if (!$product) {
            return null;
        }

        $displayQty = max(0, (float) ($ni['qty'] ?? 0));
        $looseQty = max(0, (float) ($ni['loose_qty'] ?? 0));
        if ($displayQty <= 0 && $looseQty <= 0) {
            return null;
        }

        $rate = max(0, (float) ($ni['price'] ?? 0));
        $ppb = (float) ($product->pieces_per_box > 0 ? $product->pieces_per_box : 1);
        $sizeMode = $product->size_mode ?? ($ni['size_mode'] ?? 'by_pieces');
        $colorRaw = $ni['color'] ?? null;

        $variant = [];
        if (!empty($colorRaw)) {
            $b64 = base64_decode((string) $colorRaw, true);
            $decoded = $b64 !== false ? json_decode($b64, true) : null;
            if (!is_array($decoded)) {
                $decoded = is_string($colorRaw) ? json_decode($colorRaw, true) : $colorRaw;
            }
            if (is_array($decoded)) {
                $variant = $decoded;
            }
        }

        $vUnit = strtolower(trim($variant['unit'] ?? $ni['unit'] ?? optional($product->unit)->name ?? ''));
        $isPcsUnit = in_array($vUnit, ['pcs', 'pc', 'piece', 'pieces']);
        $dispFactor = 1.0;
        $dcBoxes = 0.0;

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
                $dispFactor = (float) ($ni['disp_factor'] ?? 1);
                if ($dispFactor <= 0) {
                    $dispFactor = 1;
                }
            }
            $baseQty = $displayQty / $dispFactor;
            $storedQty = $displayQty;
            $lineGross = round($displayQty * $rate, 2);
        } elseif (in_array($sizeMode, ['by_cartons', 'by_box', 'by_size'])) {
            if ($isPcsUnit) {
                $baseQty = $displayQty + $looseQty;
                $storedQty = $ppb > 0 ? ($baseQty / $ppb) : $baseQty;
                $dcBoxes = 0.0;
                $lineGross = round($baseQty * $rate, 2);
            } else {
                $baseQty = ($displayQty * $ppb) + $looseQty;
                $storedQty = $ppb > 0 ? ($baseQty / $ppb) : $baseQty;
                $dcBoxes = $storedQty;
                $piecePrice = $ppb > 0 ? ($rate / $ppb) : $rate;
                $lineGross = round(($displayQty * $rate) + ($looseQty * $piecePrice), 2);
            }
        } else {
            $baseQty = $displayQty + $looseQty;
            $storedQty = $baseQty;
            $dcBoxes = $baseQty;
            $lineGross = round($baseQty * $rate, 2);
        }

        if (isset($ni['discount_percent']) && $ni['discount_percent'] !== '' && $ni['discount_percent'] !== null) {
            $discountPercent = max(0, min(100, (float) $ni['discount_percent']));
            $discountAmt = round(($lineGross * $discountPercent) / 100, 2);
            $discountType = 'percent';
        } else {
            $discountAmt = max(0, (float) ($ni['discount_amount'] ?? 0));
            $discountPercent = $lineGross > 0 ? round((min($lineGross, $discountAmt) / $lineGross) * 100, 4) : 0;
            $discountType = 'pkr';
        }
        $lineTotal = max(0, round($lineGross - $discountAmt, 2));

        $whId = (int) ($ni['warehouse_id'] ?? ($headerWhId ?: 1));
        if ($whId <= 0) {
            $whId = 1;
        }
        $breakdown = $this->parseWarehouseBreakdown($ni['warehouse_breakdown'] ?? null);
        if (count($breakdown) > 0) {
            $whId = (int) ($breakdown[0]['wh_id'] ?? $breakdown[0]['warehouse_id'] ?? $whId);
        }

        return [
            'product' => $product,
            'product_name' => $product->item_name,
            'size_mode' => $sizeMode,
            'base_qty' => $baseQty,
            'dc_boxes' => $dcBoxes,
            'disp_factor' => $dispFactor,
            'warehouse_id' => $whId,
            'breakdown' => $breakdown,
            'sale_item' => [
                'warehouse_id' => $whId,
                'warehouse_breakdown' => count($breakdown) > 1 ? json_encode($breakdown) : null,
                'product_id' => $product->id,
                'brand_id' => $product->brand_id,
                'unit_id' => $product->unit_id,
                'qty' => $storedQty,
                'total_pieces' => $baseQty,
                'loose_pieces' => $looseQty,
                'price' => $rate,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmt,
                'discount_type' => $discountType,
                'total' => $lineTotal,
                'color' => $colorRaw,
                'description' => $ni['description'] ?? null,
                'delivered_qty' => $baseQty,
            ],
        ];
    }

    public function print($id)
    {
        if (auth()->check() && !auth()->user()->can('delivery_challans.print') && !auth()->user()->can('direct_dc.print')) {
            abort(403, 'Unauthorized action. You do not have permission to print delivery challans.');
        }

        $dc = DeliveryChallan::with(['sale.customer_relation', 'items.product'])->findOrFail($id);
        return view('admin_panel.sale.delivery_challan.print', compact('dc'));
    }

    public function generateInvoiceForDc($id)
    {
        if (auth()->check() && !auth()->user()->can('delivery_challans.generate_invoice')) {
            abort(403, 'Unauthorized: You do not have permission to generate invoices for Delivery Challans.');
        }

        $dc = DeliveryChallan::with(['items.product', 'sale.customer_relation', 'customer'])->findOrFail($id);

        if ($dc->is_invoiced) {
            return redirect()->back()->with('error', 'This Delivery Challan has already been invoiced.');
        }

        if ($dc->items->isEmpty()) {
            return redirect()->back()->with('error', 'This Delivery Challan has no items to invoice.');
        }

        DB::beginTransaction();
        try {
            $customerId = $dc->customer_id ?: optional($dc->sale)->customer_id;
            if (!$customerId) {
                throw new \Exception('No customer associated with this Delivery Challan.');
            }

            $sale = new Sale();
            $sale->customer_id = $customerId;
            $sale->sale_type = 'direct_sale';
            $sale->sale_status = 'posted';
            $sale->delivery_status = 'delivered';
            
            // Allow backdating invoice if sale_date is provided
            if (request()->filled('sale_date')) {
                $sale->created_at = \Carbon\Carbon::parse(request('sale_date'))->format('Y-m-d H:i:s');
            }
            $invoiceDate = $sale->created_at ? $sale->created_at->format('Y-m-d') : now()->format('Y-m-d');

            $chosenPrefix = request('prefix');
            $activePrefix = !empty($chosenPrefix) ? strtoupper(trim($chosenPrefix)) : 'INV';
            $invInput = request('invoice_no') ?: request('Invoice_no');
            
            if ($invInput) {
                $generatedNo = \App\Models\InvoiceSeries::normalizeNumber($invInput, $activePrefix);
            } else {
                $generatedNo = \App\Models\InvoiceSeries::generateNextNo($activePrefix);
            }
            $sale->invoice_no = $generatedNo;
            $sale->parent_quotation_id = $dc->sale_id;
            
            $ref = $dc->reference_no;
            if (empty($ref) && $dc->sale) {
                $ref = $dc->sale->reference;
            }
            $sale->reference = $ref ?: null;

            $totalBillAmount = 0;
            $totalItems = 0;
            $saleItemsData = [];

            foreach ($dc->items as $dcItem) {
                $qty = (float) $dcItem->delivered_qty;
                $price = (float) ($dcItem->price > 0 ? $dcItem->price : optional($dcItem->saleItem)->price ?? 0);
                $lineTotal = $qty * $price;

                $saleItemsData[] = [
                    'product_id' => $dcItem->product_id,
                    'warehouse_id' => $dcItem->warehouse_id ?? 1,
                    'warehouse_breakdown' => $dcItem->warehouse_breakdown ?? null,
                    'color' => $dcItem->color,
                    'description' => $dcItem->description,
                    'product_name' => optional($dcItem->product)->item_name ?? 'Product #' . $dcItem->product_id,
                    'qty' => $qty,
                    'total_pieces' => $qty,
                    'price' => $price,
                    'discount_percent' => 0,
                    'discount_amount' => 0,
                    'total' => $lineTotal,
                    'delivered_qty' => $qty,
                ];

                $totalBillAmount += $lineTotal;
                $totalItems += $qty;
            }

            $sale->total_bill_amount = $totalBillAmount;
            $sale->total_net = $totalBillAmount;
            $sale->total_items = $totalItems;
            $sale->cash = 0;
            $sale->change = 0;
            $sale->save();

            \App\Models\InvoiceSeries::incrementCounterForInvoice($generatedNo);

            foreach ($saleItemsData as $siData) {
                $saleItem = new \App\Models\SaleItem($siData);
                $saleItem->sale_id = $sale->id;
                $saleItem->save();
            }

            if (!$dc->sale_id) {
                $dc->sale_id = $sale->id;
            }
            $dc->invoice_id = $sale->id;
            $dc->is_invoiced = 1;
            $dc->save();

            $balanceService = app(\App\Services\BalanceService::class);
            $custForVoucher = \App\Models\Customer::find($customerId);
            if ($custForVoucher) {
                $balanceService->createSaleVoucher(
                    $custForVoucher,
                    $sale->total_net,
                    $sale->invoice_no,
                    $invoiceDate
                );

                $ledger = \App\Models\CustomerLedger::where('customer_id', $custForVoucher->id)->latest('id')->first();
                $prev_bal = $ledger ? $ledger->closing_balance : ($custForVoucher->previous_balance ?? 0);
                $new_bal = $prev_bal + $sale->total_net;

                \App\Models\CustomerLedger::create([
                    'customer_id' => $custForVoucher->id,
                    'admin_or_user_id' => auth()->id() ?? 1,
                    'description' => 'Sale Invoice #'.$sale->invoice_no . ' (DC #' . $dc->dc_number . ')',
                    'previous_balance' => $prev_bal,
                    'closing_balance' => $new_bal,
                    'opening_balance' => 0,
                ]);

                $custForVoucher->previous_balance = $new_bal;
                $custForVoucher->save();
            }

            if ($dc->sale_id) {
                $parentSale = Sale::find($dc->sale_id);
                if ($parentSale) {
                    $parentSale->recalculateDeliveryStatus();
                    $uninvoicedDcsCount = DeliveryChallan::where('sale_id', $parentSale->id)->where('is_invoiced', 0)->count();
                    if ($parentSale->delivery_status === 'delivered' && $uninvoicedDcsCount === 0) {
                        $parentSale->sale_status = 'posted';
                        $parentSale->save();
                    }
                }
            }

            DB::commit();
            return redirect()->back()->with('success', "Invoice {$sale->invoice_no} generated successfully for Delivery Challan {$dc->dc_number}!");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error generating invoice: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        if (auth()->check() && !auth()->user()->can('delivery_challans.delete') && !auth()->user()->can('direct_dc.delete')) {
            $msg = 'Unauthorized: You do not have permission to delete Delivery Challans.';
            return request()->ajax() || request()->wantsJson() 
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : redirect()->back()->with('error', $msg);
        }

        $dc = DeliveryChallan::with(['items.product', 'sale.items'])->findOrFail($id);

        // 1. Invoiced Check
        $isInvoiced = $dc->is_invoiced == 1 
            || !empty($dc->invoice_id) 
            || ($dc->sale && in_array($dc->sale->sale_status, ['posted', 'returned']));

        if ($isInvoiced) {
            $msg = 'Cannot delete! An invoice has already been generated for this Delivery Challan.';
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        DB::beginTransaction();
        try {
            // 2. Stock Rollback (Restore stock that was deducted by this DC)
            foreach ($dc->items as $item) {
                $warehouseId = $item->warehouse_id ?? 1;
                $productId = $item->product_id;

                if ($productId) {
                    $product = $item->product;
                    $productMode = $product ? $product->size_mode : 'by_pieces';
                    $ppb = (float) ($product && $product->pieces_per_box > 0 ? $product->pieces_per_box : 1);
                    if ($ppb <= 0) $ppb = 1;

                    $qty = (float) ($item->boxes ?? 0);
                    $loose = (float) ($item->loose_pieces ?? 0);

                    if ($item->sale_item_id && $item->delivered_qty > 0) {
                        $totalPieces = (float) $item->delivered_qty;
                    } elseif ($productMode === 'by_kg' || $productMode === 'by_gm' || $productMode === 'by_meter' || $productMode === 'by_feet') {
                        $totalPieces = ($productMode === 'by_feet') ? ($qty + ($loose / 12)) : ($qty + ($loose / 1000));
                        if ($item->color) {
                            try {
                                $decoded = base64_decode($item->color, true);
                                $vData = $decoded !== false ? json_decode($decoded, true) : null;
                                if (!is_array($vData)) {
                                    $vData = is_string($item->color) ? json_decode($item->color, true) : $item->color;
                                }
                                if (is_array($vData) && isset($vData['conv_factor']) && (float)$vData['conv_factor'] > 0) {
                                    $totalPieces = $totalPieces * (float)$vData['conv_factor'];
                                }
                            } catch (\Exception $e) {}
                        }
                    } elseif ($productMode === 'by_cartons' || $productMode === 'by_size') {
                        $totalPieces = ($qty * $ppb) + $loose;
                    } else {
                        $totalPieces = $item->delivered_qty > 0 ? (float)$item->delivered_qty : $qty;
                    }

                    // Restore stock in WarehouseStock (supporting multi-warehouse breakdown)
                    $breakdown = $this->parseWarehouseBreakdown($item->warehouse_breakdown ?? null);
                    if (count($breakdown) > 1) {
                        $sumAlloc = array_sum(array_map(fn($a) => (float) ($a['qty'] ?? 0), $breakdown));
                        foreach ($breakdown as $alloc) {
                            $allocWhId = (int) ($alloc['wh_id'] ?? $alloc['warehouse_id'] ?? $warehouseId);
                            $allocQty = (float) ($alloc['qty'] ?? 0);
                            if ($allocWhId <= 0 || $allocQty <= 0) continue;
                            $restorePieces = $sumAlloc > 0 ? ($totalPieces * ($allocQty / $sumAlloc)) : $allocQty;
                            $this->adjustWarehouseStock($allocWhId, $productId, $restorePieces, $ppb);
                        }
                    } else {
                        $this->adjustWarehouseStock($warehouseId, $productId, $totalPieces, $ppb);
                    }
                }
            }

            // 3. Delete related stock movements
            StockMovement::where('ref_id', $dc->id)
                ->whereIn('ref_type', ['DELIVERY_CHALLAN', 'direct_dc', 'dc', 'DIRECT_DELIVERY_CHALLAN'])
                ->delete();

            // 4. Update linked Sales Order delivery status
            $parentSaleId = $dc->sale_id;
            
            // Delete DC items & DC record
            $dc->items()->delete();
            $dc->delete();

            if ($parentSaleId) {
                $parentSale = Sale::with('items')->find($parentSaleId);
                if ($parentSale) {
                    // Recalculate remaining delivery status (sets to pending if all DCs deleted, or partial)
                    $parentSale->recalculateDeliveryStatus();
                }
            }

            DB::commit();

            $msg = "Delivery Challan #{$dc->dc_number} deleted and warehouse stock restored successfully.";
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }
            return redirect()->back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            $msg = 'Error deleting Delivery Challan: ' . $e->getMessage();
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 500);
            }
            return redirect()->back()->with('error', $msg);
        }
    }
}
