<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\WarehouseStock;
use App\Models\StockMovement;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SaleReturnController extends Controller
{
    public function showReturnForm($id)
    {
        $sale = Sale::with(['customer_relation', 'items.product.brand', 'returns.items'])->findOrFail($id);
        $accounts = Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)->orderBy('title')->get();
        
        // Calculate already returned quantities
        $pastReturns = SaleReturn::where('sale_id', $id)
            ->where(function ($q) {
                $q->whereIn('status', ['posted', 'approved', 'completed', 'returned'])
                  ->orWhereNull('status');
            })
            ->with('items')
            ->get();
        
        $returnedQtyMap = [];
        foreach ($pastReturns as $sr) {
            foreach ($sr->items as $srItem) {
                if (!empty($srItem->product_set_id)) {
                    $key = 'SET_' . $srItem->product_set_id;
                } elseif ($srItem->is_manual) {
                    $key = 'MANUAL_' . strtolower(trim($srItem->product_name));
                } else {
                    $key = $srItem->product_id . '_' . ($srItem->color ?? '');
                }
                if (!isset($returnedQtyMap[$key])) {
                    $returnedQtyMap[$key] = 0;
                }
                $returnedQtyMap[$key] += $srItem->qty;
            }
        }
        
        // Format sale items with complete product data
        $sale->items->each(function ($item) use ($returnedQtyMap) {
            $product = $item->product;

            $isSet = !empty($item->product_set_id);
            $set = null;
            if ($isSet) {
                $set = $item->productSet ?: \App\Models\ProductSet::find($item->product_set_id);
            }
            if (!$set && empty($item->product_id)) {
                if (!empty($item->product_name)) {
                    $set = \App\Models\ProductSet::where('name', $item->product_name)->first();
                }
                if (!$set && !empty($item->item_description) && preg_match('/\[(SET-[^\]]+)\]/', $item->item_description, $matches)) {
                    $set = \App\Models\ProductSet::where('code', $matches[1])->first();
                }
                if ($set) {
                    $isSet = true;
                    $item->product_set_id = $set->id;
                }
            }

            if ($isSet && $set) {
                $key = 'SET_' . $set->id;
            } elseif ($item->is_manual) {
                $key = 'MANUAL_' . strtolower(trim($item->product_name));
            } else {
                $key = $item->product_id . '_' . ($item->color ?? '');
            }
            $alreadyReturned = $returnedQtyMap[$key] ?? 0;

            if ($isSet && $set) {
                $item->is_set = true;
                $item->product_set_id = $set->id;
                $item->size_val = '-';
                $item->color_val = '-';
                $item->item_name = '[SET] ' . $set->name;
                $item->item_code = $set->code;
                $item->brand = 'SET';
                $item->unit = 'Set';
                $item->pieces_per_box = 1;
                $item->size_mode = 'std';
                $item->qty = (float)($item->total_pieces > 0 ? $item->total_pieces : ($item->qty > 0 ? $item->qty : 1));
                $item->original_qty = $item->qty;
                $item->returned_qty = $alreadyReturned;
                $item->max_returnable = max(0, $item->qty - $alreadyReturned);
                $item->price = (!empty($item->price_per_piece) && $item->price_per_piece > 0) 
                    ? $item->price_per_piece 
                    : ($item->price ?? $item->per_price ?? 0);
                $item->discount = $item->discount_amount ?? $item->discount ?? $item->per_discount ?? 0;
                $item->discount_per_unit = ($item->original_qty > 0 && $item->discount > 0) ? round((float)$item->discount / (float)$item->original_qty, 4) : 0;
                return;
            }
            
            // Extract variant information from sale item color field
            $variant = [];
            if (!empty($item->color)) {
                $b64Decoded = base64_decode($item->color, true);
                if ($b64Decoded !== false) {
                    $json = json_decode($b64Decoded, true);
                    if (is_array($json)) {
                        $variant = $json;
                    }
                }
                if (empty($variant)) {
                    $json = json_decode($item->color, true);
                    if (is_array($json)) {
                        $variant = $json;
                    }
                }
            }

            $sizeStr = $variant['size'] ?? ($variant['size_val'] ?? '-');
            $colorStr = $variant['color'] ?? ($variant['color_val'] ?? '-');

            $item->size_val = $sizeStr;
            $item->color_val = $colorStr;

            // Add product details
            $item->item_name = $product ? ($product->product_name ?? $product->item_name ?? 'Unknown') : ($item->product_name ?? 'Unknown');
            $item->item_code = $product ? ($product->product_code ?? $product->item_code ?? '') : '';

            // Fix brand - get name from relationship safely
            if ($product && $product->brand && is_object($product->brand)) {
                $item->brand = $product->brand->name ?? '';
            } elseif ($product) {
                $item->brand = $product->brand_name ?? '';
            } else {
                $item->brand = '';
            }
            
            // Resolve live variant and accurate pieces_per_box
            $liveVariant = null;
            if ($product && !empty($product->color)) {
                $prodVariants = json_decode($product->color, true);
                if (is_array($prodVariants)) {
                    if (!empty($variant['barcode'])) {
                        $liveVariant = collect($prodVariants)->firstWhere('barcode', $variant['barcode']);
                    }
                    if (!$liveVariant && !empty($variant['name'])) {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $n1 = strtolower(trim($v['name'] ?? ''));
                            $n2 = strtolower(trim($variant['name'] ?? ''));
                            return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                        });
                    }
                    if (!$liveVariant && !empty($variant['size']) && $variant['size'] !== '-') {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $s1 = strtolower(trim($v['size'] ?? ''));
                            $s2 = strtolower(trim($variant['size'] ?? ''));
                            return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                        });
                    }
                    if (!$liveVariant && count($prodVariants) === 1) {
                        $liveVariant = $prodVariants[0];
                    }
                }
            }

            // Update item_code and item_name with variant info if available
            if ($liveVariant && !empty($liveVariant['barcode'])) {
                $item->item_code = $liveVariant['barcode'];
            } elseif (!empty($variant['barcode'])) {
                $item->item_code = $variant['barcode'];
            }
            
            if ($liveVariant && !empty($liveVariant['name']) && strcasecmp(trim($liveVariant['name']), $item->item_name) !== 0) {
                if (stripos(trim($liveVariant['name']), $item->item_name) !== false) {
                    $item->item_name = trim($liveVariant['name']);
                } else {
                    $item->item_name = $item->item_name . ' — ' . trim($liveVariant['name']);
                }
            } elseif (!empty($variant['name']) && strcasecmp(trim($variant['name']), $item->item_name) !== 0) {
                if (stripos(trim($variant['name']), $item->item_name) !== false) {
                    $item->item_name = trim($variant['name']);
                } else {
                    $item->item_name = $item->item_name . ' — ' . trim($variant['name']);
                }
            }

            $ppb = 1;
            if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                $ppb = (float)$liveVariant['conv_factor'];
            } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                $ppb = (float)$liveVariant['pieces_per_box'];
            } elseif (!empty($variant['conv_factor']) && (float)$variant['conv_factor'] > 0) {
                $ppb = (float)$variant['conv_factor'];
            } elseif (!empty($variant['pieces_per_box']) && (float)$variant['pieces_per_box'] > 0) {
                $ppb = (float)$variant['pieces_per_box'];
            } elseif (!empty($variant['size']) && is_numeric($variant['size']) && (float)$variant['size'] > 0) {
                $ppb = (float)$variant['size'];
            } elseif ($product && (float)$product->pieces_per_box > 0) {
                $ppb = (float)$product->pieces_per_box;
            } elseif (!empty($item->pieces_per_box) && (float)$item->pieces_per_box > 0) {
                $ppb = (float)$item->pieces_per_box;
            }

            if ($ppb <= 0) $ppb = 1;
            $item->pieces_per_box = $ppb;
            
            $item->size_mode = $product->size_mode ?? 'by_pieces';
            $item->pieces_per_m2 = $product->m2_of_box ?? 0;
            $item->unit = $item->unit ?? 'pc';
            
            // Infer unit for weight-based and meter-based products based on price ratios
            if (in_array($item->size_mode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
                $basePricePerUnit = ($item->total_pieces > 0) ? ($item->total / $item->total_pieces) : 0;
                $storedPrice = (float) $item->price;

                if ($storedPrice > 0 && $basePricePerUnit > 0) {
                    $ratio = round($storedPrice / $basePricePerUnit, 4);
                    if (abs($ratio - $ppb) < 0.001) {
                        $item->unit = 'pcs';
                    } elseif ($item->size_mode === 'by_feet' && abs($ratio - (1 / 12)) < 0.001) {
                        $item->unit = 'in';
                    } elseif (abs($ratio - 0.001) < 0.0001) {
                        $item->unit = ($item->size_mode === 'by_meter') ? 'mm' : 'gm';
                    } elseif (abs($ratio - 1) < 0.001) {
                        $item->unit = ($item->size_mode === 'by_meter') ? 'mtr' : (($item->size_mode === 'by_feet') ? 'ft' : 'kg');
                    }
                }
            }
            
            // Quantity calculations
            $item->qty = ($item->total_pieces > 0) ? $item->total_pieces : ($item->qty ?? 0);
            $item->original_qty = $item->qty;
            $item->returned_qty = $alreadyReturned;
            $item->max_returnable = max(0, $item->qty - $alreadyReturned);

            // Convert to pieces or grams/mm for display if sold in those units (for weight/meter products)
            if (in_array($item->size_mode, ['by_kg', 'by_gm', 'by_meter', 'by_feet'])) {
                $saleUnit = strtolower($item->unit);
                if (in_array($saleUnit, ['pcs', 'pc', 'piece', 'pieces'])) {
                    if ($ppb > 0) {
                        $item->qty = $item->qty / $ppb;
                        $item->original_qty = $item->original_qty / $ppb;
                        $item->returned_qty = $item->returned_qty / $ppb;
                        $item->max_returnable = $item->max_returnable / $ppb;
                    }
                } elseif (in_array($saleUnit, ['gm', 'mm'])) {
                    $item->qty = $item->qty * 1000;
                    $item->original_qty = $item->original_qty * 1000;
                    $item->returned_qty = $item->returned_qty * 1000;
                    $item->max_returnable = $item->max_returnable * 1000;
                } elseif (in_array($saleUnit, ['in', 'inch', 'inches'])) {
                    $item->qty = $item->qty * 12;
                    $item->original_qty = $item->original_qty * 12;
                    $item->returned_qty = $item->returned_qty * 12;
                    $item->max_returnable = $item->max_returnable * 12;
                }
            }
            
            // Pricing: use actual sale price (price_per_piece from POS/Sale), not product master price
            $item->price = (!empty($item->price_per_piece) && $item->price_per_piece > 0) 
                ? $item->price_per_piece 
                : ($item->price ?? $item->per_price ?? 0);
            $item->discount = $item->discount_amount ?? $item->discount ?? $item->per_discount ?? 0;
            $item->discount_per_unit = ($item->original_qty > 0 && $item->discount > 0) ? round((float)$item->discount / (float)$item->original_qty, 4) : 0;
        });

        $invoiceSummary = [
            'original_net' => (float) $sale->total_net,
            'previously_returned' => (float) $pastReturns->sum('net_amount'),
            'remaining_net_before' => $sale->effective_net,
            'already_paid' => $sale->net_paid,
            'previously_refunded' => $sale->refunded_amount,
            'current_due' => $sale->due_amount,
            'is_walkin' => $sale->is_walkin,
        ];
        
        return view('admin_panel.sale.sale_return.create', compact('sale', 'accounts', 'returnedQtyMap', 'invoiceSummary'));
    }

    /**
     * Process the sale return
     */
    public function processSaleReturn(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'nullable|exists:sales,id',
            'customer_id' => 'nullable',
            'warehouse_id' => 'required|exists:warehouses,id',
            'return_date' => 'required|date',
            'product_id' => 'required|array',
            'product_id.*' => 'nullable',
            'product_set_id' => 'nullable|array',
            'product_set_id.*' => 'nullable',
            'is_set' => 'nullable|array',
            'is_set.*' => 'nullable',
            'color' => 'nullable|array',
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:0',
            'price' => 'required|array',
            'price.*' => 'required|numeric|min:0',
            'item_disc' => 'nullable|array',
            'extra_discount' => 'nullable|numeric|min:0',
            'return_reason' => 'nullable|string',
            'payment_account_id' => 'nullable|array',
            'payment_amount' => 'nullable|array',
        ]);

        DB::beginTransaction();

        try {
            // Generate Return Invoice Number
            $nextInvoice = \App\Models\InvoiceSeries::generateNextNo('SR');
            \App\Models\InvoiceSeries::incrementCounterForInvoice($nextInvoice);

            // Resolve Customer ID (fallback to Walking Customer if empty/null)
            $customerId = $validated['customer_id'] ?? null;
            if (!$customerId) {
                $walkingCustomer = \App\Models\Customer::where('customer_type', 'Walking Customer')->first();
                if ($walkingCustomer) {
                    $customerId = $walkingCustomer->id;
                } else {
                    $walkingCustomer = \App\Models\Customer::create([
                        'customer_id' => 'CUST-WALK',
                        'customer_name' => 'Walking Customer',
                        'customer_type' => 'Walking Customer',
                        'mobile' => '-',
                        'status' => 'active',
                        'opening_balance' => 0,
                    ]);
                    $customerId = $walkingCustomer->id;
                }
            }

            // Validate that at least one item has return quantity > 0
            $hasItems = false;
            foreach ($request->qty as $idx => $qVal) {
                $qty = (float) $qVal;
                if ($qty > 0) {
                    $hasItems = true;
                    break;
                }
            }
            if (!$hasItems) {
                throw new \Exception("Please enter a return quantity for at least one item.");
            }

            // Create Sale Return Header
            $return = SaleReturn::create([
                'sale_id' => $validated['sale_id'] ?? null,
                'return_invoice' => $nextInvoice,
                'customer_id' => $customerId,
                'warehouse_id' => $validated['warehouse_id'],
                'return_date' => $validated['return_date'],
                'remarks' => $validated['return_reason'] ?? null,
                'status' => 'posted',
            ]);

            $sale = $validated['sale_id'] ? Sale::find($validated['sale_id']) : null;
            $now = Carbon::now();
            $movements = [];
            $subtotal = 0;
            $totalItemDiscount = 0;

            // Process Each Return Item
            foreach ($request->product_id as $idx => $productId) {
                $qty = (float) $request->qty[$idx]; // Total pieces
                if ($qty <= 0) continue;

                $price = (float) $request->price[$idx];
                $itemDisc = (float) ($request->item_disc[$idx] ?? 0);

                $isSet = (!empty($request->is_set[$idx]) && $request->is_set[$idx] == '1')
                    || !empty($request->product_set_id[$idx])
                    || (is_string($productId) && str_starts_with($productId, 'set_'));
                $setId = !empty($request->product_set_id[$idx]) 
                    ? $request->product_set_id[$idx] 
                    : ((is_string($productId) && str_starts_with($productId, 'set_')) ? str_replace('set_', '', $productId) : null);

                if ($isSet) {
                    $set = \App\Models\ProductSet::with('items.product')->find($setId);
                    $setName = $set ? $set->name : 'Product Set';
                    $lineGross = round($qty * $price, 2);
                    $effectiveDisc = min($lineGross, max(0, $itemDisc));
                    $lineTotal = round($lineGross - $effectiveDisc, 2);

                    SaleReturnItem::create([
                        'sale_return_id' => $return->id,
                        'product_id' => null,
                        'product_set_id' => $setId,
                        'product_name' => $setName,
                        'color' => null,
                        'warehouse_id' => $validated['warehouse_id'],
                        'qty' => $qty,
                        'boxes' => $qty,
                        'loose_pieces' => 0,
                        'price' => $price,
                        'item_discount' => $effectiveDisc,
                        'unit' => 'Set',
                        'line_total' => $lineTotal,
                    ]);

                    if ($set && $set->items) {
                        foreach ($set->items as $setItem) {
                            $p = $setItem->product;
                            if (!$p) continue;

                            $pMode = $p->size_mode ?? '';
                            $itemSetQty = (float)$setItem->quantity * $qty;
                            $qtyAdd = $itemSetQty;

                            if ($pMode === 'by_kg' || $pMode === 'by_gm') {
                                $conv = (float)($setItem->conv_factor > 0 ? $setItem->conv_factor : 0);
                                $wpp = (float)($setItem->weight_per_piece > 0 ? $setItem->weight_per_piece : 0);
                                $unit = strtolower(trim($setItem->variant_unit ?? ''));

                                if ($unit === 'gm' || $unit === 'g') {
                                    $qtyAdd = $itemSetQty / 1000.0;
                                } elseif (in_array($unit, ['pcs', 'pc', 'piece', 'pieces']) || ($conv > 0 && $conv != 1) || $wpp > 0) {
                                    if ($conv > 0 && $conv != 1) {
                                        $qtyAdd = $itemSetQty * $conv;
                                    } elseif ($wpp > 0) {
                                        $qtyAdd = $itemSetQty * ($wpp / 1000.0);
                                    }
                                } else {
                                    $qtyAdd = $itemSetQty;
                                }
                            } elseif ($pMode === 'by_meter' || $pMode === 'by_feet') {
                                $conv = (float)($setItem->conv_factor > 0 ? $setItem->conv_factor : 1);
                                $qtyAdd = $itemSetQty * ($conv > 0 ? $conv : 1);
                            }

                            $ppb = $p->pieces_per_box > 0 ? $p->pieces_per_box : 1;
                            $stock = WarehouseStock::where('warehouse_id', $validated['warehouse_id'])
                                ->where('product_id', $p->id)
                                ->lockForUpdate()
                                ->first();

                            if ($stock) {
                                $stock->total_pieces += $qtyAdd;
                                $stock->quantity = round($stock->total_pieces / $ppb, 2);
                                $stock->save();
                            } else {
                                WarehouseStock::create([
                                    'warehouse_id' => $validated['warehouse_id'],
                                    'product_id' => $p->id,
                                    'total_pieces' => $qtyAdd,
                                    'quantity' => round($qtyAdd / $ppb, 2),
                                    'price' => 0
                                ]);
                            }

                            $movements[] = [
                                'product_id' => $p->id,
                                'type' => 'in',
                                'qty' => $qtyAdd,
                                'ref_type' => 'SALE_RETURN',
                                'ref_id' => $return->id,
                                'note' => "Return #{$nextInvoice} (Set: {$set->name} x{$qty})",
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    $subtotal += $lineGross;
                    $totalItemDiscount += $effectiveDisc;
                    continue;
                }

                // Get product for PPB and size_mode calculation
                $product = Product::find($productId);
                $sizeMode = $product->size_mode ?? 'by_pieces';
                $ppm2 = $product->m2_of_box ?? 0;

                $rColor = $request->color[$idx] ?? null;
                $vData = [];
                if (!empty($rColor)) {
                    $b64 = base64_decode($rColor, true);
                    $vData = ($b64 !== false) ? json_decode($b64, true) : json_decode($rColor, true);
                    if (!is_array($vData)) $vData = [];
                }

                $liveVariant = null;
                if ($product && !empty($product->color)) {
                    $prodVariants = json_decode($product->color, true);
                    if (is_array($prodVariants)) {
                        if (!empty($vData['barcode'])) {
                            $liveVariant = collect($prodVariants)->firstWhere('barcode', $vData['barcode']);
                        }
                        if (!$liveVariant && !empty($vData['name'])) {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $n1 = strtolower(trim($v['name'] ?? ''));
                                $n2 = strtolower(trim($vData['name'] ?? ''));
                                return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                            });
                        }
                        if (!$liveVariant && !empty($vData['size']) && $vData['size'] !== '-') {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $s1 = strtolower(trim($v['size'] ?? ''));
                                $s2 = strtolower(trim($vData['size'] ?? ''));
                                return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                            });
                        }
                        if (!$liveVariant && count($prodVariants) === 1) {
                            $liveVariant = $prodVariants[0];
                        }
                    }
                }

                $ppb = 1;
                if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                    $ppb = (float)$liveVariant['conv_factor'];
                } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                    $ppb = (float)$liveVariant['pieces_per_box'];
                } elseif (!empty($vData['conv_factor']) && (float)$vData['conv_factor'] > 0) {
                    $ppb = (float)$vData['conv_factor'];
                } elseif (!empty($vData['pieces_per_box']) && (float)$vData['pieces_per_box'] > 0) {
                    $ppb = (float)$vData['pieces_per_box'];
                } elseif (!empty($vData['weight_per_piece']) && (float)$vData['weight_per_piece'] > 0) {
                    $ppb = ($sizeMode === 'by_feet') ? ((float)$vData['weight_per_piece'] / 12.0) : ((float)$vData['weight_per_piece'] / 1000.0);
                } elseif ($product && (float)$product->pieces_per_box > 0) {
                    $ppb = (float)$product->pieces_per_box;
                }

                if ($ppb <= 0) $ppb = 1;

                $saleUnit = strtolower($request->unit[$idx] ?? '');
                $variantUnit = strtolower($liveVariant['unit'] ?? $vData['unit'] ?? '');
                $variantName = strtolower($liveVariant['name'] ?? $vData['name'] ?? '');

                $isWeightMode = in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet']);
                $isPcsUnit = in_array($saleUnit, ['pcs', 'pc', 'piece', 'pieces']) 
                    || in_array($variantUnit, ['pcs', 'pc', 'piece', 'pieces'])
                    || str_contains($variantName, '(pcs)');

                $inputQty = $qty;
                $itemDisplayUnit = 'pc';

                if ($isWeightMode) {
                    $lineGross = round($inputQty * $price, 2);
                    if ($isPcsUnit) {
                        $stockQty = $inputQty * $ppb;
                        $itemDisplayUnit = 'pcs';
                        $boxes = 0;
                        $loosePieces = 0;
                    } elseif ($saleUnit === 'in' || $saleUnit === 'inch' || $saleUnit === 'inches') {
                        $stockQty = $inputQty / 12;
                        $itemDisplayUnit = 'in';
                        $boxes = 0;
                        $loosePieces = 0;
                    } elseif ($saleUnit === 'gm' || $saleUnit === 'mm') {
                        $stockQty = $inputQty / 1000;
                        $itemDisplayUnit = ($sizeMode === 'by_meter') ? 'mm' : 'gm';
                        $boxes = 0;
                        $loosePieces = 0;
                    } else {
                        $stockQty = $inputQty;
                        $itemDisplayUnit = ($sizeMode === 'by_meter') ? 'mtr' : (($sizeMode === 'by_feet') ? 'ft' : 'kg');
                        $boxes = 0;
                        $loosePieces = 0;
                    }
                } elseif ($sizeMode === 'by_size') {
                    $stockQty = $inputQty;
                    $lineGross = round($ppm2 * $inputQty * $price, 2);
                    $itemDisplayUnit = $saleUnit ?: 'pc';
                    $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                    $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                } elseif ($sizeMode === 'by_cartons' || $sizeMode === 'by_carton') {
                    $lineGross = round($inputQty * $price, 2);
                    if ($saleUnit === 'pcs' || $saleUnit === 'pc') {
                        $stockQty = $inputQty;
                        $itemDisplayUnit = 'pcs';
                        $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                        $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                    } else {
                        $stockQty = $inputQty * $ppb;
                        $itemDisplayUnit = 'ctn';
                        $boxes = floor($inputQty);
                        $loosePieces = fmod((float)$inputQty, 1) * $ppb;
                    }
                } else {
                    $stockQty = $inputQty;
                    $lineGross = round($inputQty * $price, 2);
                    $itemDisplayUnit = $saleUnit ?: 'pc';
                    $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                    $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                }

                $effectiveDisc = min($lineGross, max(0, $itemDisc));
                $lineTotal = round($lineGross - $effectiveDisc, 2);

                // Create Return Item
                SaleReturnItem::create([
                    'sale_return_id' => $return->id,
                    'product_id' => $productId,
                    'color' => $request->color[$idx] ?? null,
                    'warehouse_id' => $validated['warehouse_id'],
                    'qty' => $inputQty,
                    'boxes' => $boxes + ($ppb > 0 ? ($loosePieces / $ppb) : 0),
                    'loose_pieces' => $loosePieces,
                    'price' => $price,
                    'item_discount' => $effectiveDisc,
                    'unit' => $itemDisplayUnit,
                    'line_total' => $lineTotal,
                ]);

                // Update Stock (INCREMENT - goods coming back)
                $stock = WarehouseStock::where('warehouse_id', $validated['warehouse_id'])
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    // Use total_pieces as primary source of truth to avoid losing loose pieces, fallback only if zero
                    $currentTotalPieces = $stock->total_pieces;
                    if ($currentTotalPieces == 0 && $stock->quantity > 0) {
                        $currentTotalPieces = $stock->quantity * $ppb;
                    }
                    $newTotalPieces = $currentTotalPieces + $stockQty;
                    // For kg/gm products, quantity (approx boxes) equals total_pieces in KG.
                    $qtyDiv = (in_array($sizeMode, ['by_kg', 'by_gm', 'by_feet', 'by_meter', 'by_pieces']) || $ppb <= 1) ? 1 : $ppb;
                    $stock->total_pieces = $newTotalPieces;
                    $stock->quantity = $newTotalPieces / $qtyDiv;
                    $stock->save();
                } else {
                    // Create new stock entry
                    $qtyDiv = (in_array($sizeMode, ['by_kg', 'by_gm', 'by_feet', 'by_meter', 'by_pieces']) || $ppb <= 1) ? 1 : $ppb;
                    WarehouseStock::create([
                        'warehouse_id' => $validated['warehouse_id'],
                        'product_id' => $productId,
                        'total_pieces' => $stockQty,
                        'quantity' => $stockQty / $qtyDiv,
                        'price' => 0
                    ]);
                }

                // Stock Movement (IN - goods returned to warehouse)
                $movements[] = [
                    'product_id' => $productId,
                    'type' => 'in',
                    'qty' => $stockQty,
                    'ref_type' => 'SALE_RETURN',
                    'ref_id' => $return->id,
                    'note' => "Return #{$nextInvoice}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $subtotal += $lineGross;
                $totalItemDiscount += $effectiveDisc;
            }

            // Bulk Insert Stock Movements
            if (!empty($movements)) {
                DB::table('stock_movements')->insert($movements);
            }

            $extraDiscount = max(0, (float) ($request->extra_discount ?? 0));
            $netAmount = max(0, round(($subtotal - $totalItemDiscount) - $extraDiscount, 2));

            // Handle Refund Payment (Payment Voucher)
            $totalPaid = 0;
            if (!empty($request->payment_account_id)) {
                // Calculate total refund amount submitted
                $tempTotalPaid = 0;
                foreach ($request->payment_amount as $pAmt) {
                    $tempTotalPaid += (float)$pAmt;
                }
                
                if ($tempTotalPaid > $netAmount + 0.01) {
                    throw new \Exception("Refund amount cannot exceed the Net Return Amount of " . number_format($netAmount, 2));
                }

                $voucherService = app(\App\Services\VoucherService::class);
                $arId = app(\App\Services\BalanceService::class)->getAccountsReceivableId();

                foreach ($request->payment_account_id as $idx => $accId) {
                    $amt = (float) ($request->payment_amount[$idx] ?? 0);
                    if ($accId && $amt > 0) {
                        $totalPaid += $amt;
                        
                        // Create Payment Voucher via Service
                        $voucherData = [
                            'voucher_type' => \App\Models\VoucherMaster::TYPE_PAYMENT,
                            'date' => $validated['return_date'],
                            'status' => \App\Models\VoucherMaster::STATUS_POSTED,
                            'party_type' => \App\Models\Customer::class,
                            'party_id' => $customerId,
                            'remarks' => "Refund for Return #{$nextInvoice}",
                        ];

                        $lines = [
                            [
                                'account_id' => $accId, 
                                'debit' => 0,
                                'credit' => $amt,
                                'narration' => 'Cash Refund Paid'
                            ],
                            [
                                'account_id' => $arId, 
                                'debit' => $amt,
                                'credit' => 0,
                                'narration' => 'Refund to Customer'
                            ]
                        ];

                        $voucherService->createVoucher($voucherData, $lines, auth()->id());
                    }
                }
            }

            // Update Return Totals
            $return->update([
                'bill_amount' => $subtotal,
                'item_discount' => $totalItemDiscount,
                'extra_discount' => $extraDiscount,
                'net_amount' => $netAmount,
                'paid' => $totalPaid,
                'balance' => max(0, round($netAmount - $totalPaid, 2)),
            ]);

            // Sync returned summary columns and status on parent Sale
            if ($sale) {
                $sale->syncReturnSummary();
            }

            // Create Journal Voucher (Credit Note)
            $transactionService = app(\App\Services\TransactionService::class);
            if (method_exists($transactionService, 'createSaleReturnVoucher')) {
                $transactionService->createSaleReturnVoucher($return);
            }

            // Sync legacy CustomerLedger & Customer.previous_balance for non-walkin customers
            if ($sale && $sale->customer_id) {
                $this->syncCustomerLedgerForReturn($return, $netAmount - $totalPaid, $sale);
            }

            DB::commit();

            $successMsg = "Sale return #{$nextInvoice} processed successfully (Rs. " . number_format($netAmount, 2) . ").";
            if ($sale) {
                $successMsg .= " Remaining invoice net: Rs. " . number_format($sale->effective_net, 2) . ", Remaining due: Rs. " . number_format($sale->due_amount, 2) . ".";
            }

            return redirect()->route('sale.return.index')->with('success', $successMsg);

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error processing return: ' . $e->getMessage());
        }
    }

    /**
     * Display all sale returns
     */
    public function saleReturnIndex()
    {
        $returns = SaleReturn::with(['customer', 'sale.returns'])->latest()->get();
        
        // Calculate updated financial details
        $returns->each(function ($return) {
            if ($return->sale) {
                $sale = $return->sale;
                
                $return->original_net_amount = (float) $sale->total_net;
                $return->total_returned = $sale->returned_amount;
                $return->new_net_amount = $sale->effective_net;
                $return->new_due_amount = $sale->due_amount;
                $return->return_credit = $sale->return_credit;
            }
        });

        return view('admin_panel.sale.sale_return.index', compact('returns'));
    }

    /**
     * Show form to create a direct / standalone Sale Return (Full Page)
     */
    public function createDirectReturn()
    {
        $customers = Customer::where('status', 'active')->orderBy('customer_name')->get();
        if ($customers->isEmpty()) {
            $customers = Customer::orderBy('customer_name')->get();
        }
        $warehouses = Warehouse::all();
        $accounts = Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)->orderBy('title')->get();

        $nextInvoice = \App\Models\InvoiceSeries::generateNextNo('SR');

        return view('admin_panel.sale.sale_return.create_direct', compact('customers', 'warehouses', 'accounts', 'nextInvoice'));
    }

    /**
     * Store direct sale return
     */
    public function storeDirectReturn(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'return_date' => 'required|date',
            'product_id' => 'required|array',
            'product_id.*' => 'nullable',
            'product_set_id' => 'nullable|array',
            'product_set_id.*' => 'nullable',
            'is_set' => 'nullable|array',
            'is_set.*' => 'nullable',
            'color' => 'nullable|array',
            'unit' => 'nullable|array',
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:0.001',
            'price' => 'required|array',
            'price.*' => 'required|numeric|min:0',
            'item_disc' => 'nullable|array',
            'extra_discount' => 'nullable|numeric|min:0',
            'return_reason' => 'nullable|string',
            'refund_type' => 'nullable|string',
            'payment_account_id' => 'nullable|array',
            'payment_amount' => 'nullable|array',
        ]);

        DB::beginTransaction();

        try {
            $hasItems = false;
            foreach ($request->product_id as $idx => $pId) {
                if ((float)($request->qty[$idx] ?? 0) > 0) {
                    $hasItems = true;
                    break;
                }
            }
            if (!$hasItems) {
                throw new \Exception("Please enter a return quantity for at least one item.");
            }

            // Generate Next Invoice Series
            $nextInvoice = $request->invoice_no ?: \App\Models\InvoiceSeries::generateNextNo('SR');
            \App\Models\InvoiceSeries::incrementCounterForInvoice($nextInvoice);

            $return = SaleReturn::create([
                'sale_id' => null,
                'return_invoice' => $nextInvoice,
                'customer_id' => $validated['customer_id'],
                'warehouse_id' => $validated['warehouse_id'],
                'return_date' => $validated['return_date'],
                'remarks' => $validated['return_reason'] ?? 'Direct Sale Return',
                'status' => 'posted',
            ]);

            $now = Carbon::now();
            $movements = [];
            $subtotal = 0;
            $totalItemDiscount = 0;

            foreach ($request->product_id as $idx => $productId) {
                $qty = (float) $request->qty[$idx];
                if ($qty <= 0) continue;

                $price = (float) $request->price[$idx];
                $itemDisc = (float) ($request->item_disc[$idx] ?? 0);

                $isSet = (!empty($request->is_set[$idx]) && $request->is_set[$idx] == '1')
                    || !empty($request->product_set_id[$idx])
                    || (is_string($productId) && str_starts_with($productId, 'set_'));
                $setId = !empty($request->product_set_id[$idx]) 
                    ? $request->product_set_id[$idx] 
                    : ((is_string($productId) && str_starts_with($productId, 'set_')) ? str_replace('set_', '', $productId) : null);

                if ($isSet) {
                    $set = \App\Models\ProductSet::with('items.product')->find($setId);
                    $setName = $set ? $set->name : 'Product Set';
                    $lineGross = round($qty * $price, 2);
                    $effectiveDisc = min($lineGross, max(0, $itemDisc));
                    $lineTotal = round($lineGross - $effectiveDisc, 2);

                    SaleReturnItem::create([
                        'sale_return_id' => $return->id,
                        'product_id' => null,
                        'product_set_id' => $setId,
                        'product_name' => $setName,
                        'color' => null,
                        'warehouse_id' => $validated['warehouse_id'],
                        'qty' => $qty,
                        'boxes' => $qty,
                        'loose_pieces' => 0,
                        'price' => $price,
                        'item_discount' => $effectiveDisc,
                        'unit' => 'Set',
                        'line_total' => $lineTotal,
                    ]);

                    if ($set && $set->items) {
                        foreach ($set->items as $setItem) {
                            $p = $setItem->product;
                            if (!$p) continue;

                            $pMode = $p->size_mode ?? '';
                            $itemSetQty = (float)$setItem->quantity * $qty;
                            $qtyAdd = $itemSetQty;

                            if ($pMode === 'by_kg' || $pMode === 'by_gm') {
                                $conv = (float)($setItem->conv_factor > 0 ? $setItem->conv_factor : 0);
                                $wpp = (float)($setItem->weight_per_piece > 0 ? $setItem->weight_per_piece : 0);
                                $unit = strtolower(trim($setItem->variant_unit ?? ''));

                                if ($unit === 'gm' || $unit === 'g') {
                                    $qtyAdd = $itemSetQty / 1000.0;
                                } elseif (in_array($unit, ['pcs', 'pc', 'piece', 'pieces']) || ($conv > 0 && $conv != 1) || $wpp > 0) {
                                    if ($conv > 0 && $conv != 1) {
                                        $qtyAdd = $itemSetQty * $conv;
                                    } elseif ($wpp > 0) {
                                        $qtyAdd = $itemSetQty * ($wpp / 1000.0);
                                    }
                                } else {
                                    $qtyAdd = $itemSetQty;
                                }
                            } elseif ($pMode === 'by_meter' || $pMode === 'by_feet') {
                                $conv = (float)($setItem->conv_factor > 0 ? $setItem->conv_factor : 1);
                                $qtyAdd = $itemSetQty * ($conv > 0 ? $conv : 1);
                            }

                            $ppb = $p->pieces_per_box > 0 ? $p->pieces_per_box : 1;
                            $stock = WarehouseStock::where('warehouse_id', $validated['warehouse_id'])
                                ->where('product_id', $p->id)
                                ->lockForUpdate()
                                ->first();

                            if ($stock) {
                                $stock->total_pieces += $qtyAdd;
                                $stock->quantity = round($stock->total_pieces / $ppb, 2);
                                $stock->save();
                            } else {
                                WarehouseStock::create([
                                    'warehouse_id' => $validated['warehouse_id'],
                                    'product_id' => $p->id,
                                    'total_pieces' => $qtyAdd,
                                    'quantity' => round($qtyAdd / $ppb, 2),
                                    'price' => 0
                                ]);
                            }

                            $movements[] = [
                                'product_id' => $p->id,
                                'type' => 'in',
                                'qty' => $qtyAdd,
                                'ref_type' => 'SALE_RETURN',
                                'ref_id' => $return->id,
                                'note' => "Return #{$nextInvoice} (Set: {$set->name} x{$qty})",
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    $subtotal += $lineGross;
                    $totalItemDiscount += $effectiveDisc;
                    continue;
                }

                $product = Product::find($productId);
                $sizeMode = $product->size_mode ?? 'by_pieces';
                $ppm2 = $product->m2_of_box ?? 0;

                $rColor = $request->color[$idx] ?? null;
                $vData = [];
                if (!empty($rColor)) {
                    $b64 = base64_decode($rColor, true);
                    $vData = ($b64 !== false) ? json_decode($b64, true) : json_decode($rColor, true);
                    if (!is_array($vData)) $vData = [];
                }

                $liveVariant = null;
                if ($product && !empty($product->color)) {
                    $prodVariants = json_decode($product->color, true);
                    if (is_array($prodVariants)) {
                        if (!empty($vData['barcode'])) {
                            $liveVariant = collect($prodVariants)->firstWhere('barcode', $vData['barcode']);
                        }
                        if (!$liveVariant && !empty($vData['name'])) {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $n1 = strtolower(trim($v['name'] ?? ''));
                                $n2 = strtolower(trim($vData['name'] ?? ''));
                                return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                            });
                        }
                        if (!$liveVariant && !empty($vData['size']) && $vData['size'] !== '-') {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $s1 = strtolower(trim($v['size'] ?? ''));
                                $s2 = strtolower(trim($vData['size'] ?? ''));
                                return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                            });
                        }
                        if (!$liveVariant && count($prodVariants) === 1) {
                            $liveVariant = $prodVariants[0];
                        }
                    }
                }

                $ppb = 1;
                if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                    $ppb = (float)$liveVariant['conv_factor'];
                } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                    $ppb = (float)$liveVariant['pieces_per_box'];
                } elseif (!empty($vData['conv_factor']) && (float)$vData['conv_factor'] > 0) {
                    $ppb = (float)$vData['conv_factor'];
                } elseif (!empty($vData['pieces_per_box']) && (float)$vData['pieces_per_box'] > 0) {
                    $ppb = (float)$vData['pieces_per_box'];
                } elseif (!empty($vData['weight_per_piece']) && (float)$vData['weight_per_piece'] > 0) {
                    $ppb = ($sizeMode === 'by_feet') ? ((float)$vData['weight_per_piece'] / 12.0) : ((float)$vData['weight_per_piece'] / 1000.0);
                } elseif ($product && (float)$product->pieces_per_box > 0) {
                    $ppb = (float)$product->pieces_per_box;
                }

                if ($ppb <= 0) $ppb = 1;

                $saleUnit = strtolower($request->unit[$idx] ?? '');
                $variantUnit = strtolower($liveVariant['unit'] ?? $vData['unit'] ?? '');
                $variantName = strtolower($liveVariant['name'] ?? $vData['name'] ?? '');

                $isWeightMode = in_array($sizeMode, ['by_kg', 'by_gm', 'by_meter', 'by_feet']);
                $isPcsUnit = in_array($saleUnit, ['pcs', 'pc', 'piece', 'pieces']) 
                    || in_array($variantUnit, ['pcs', 'pc', 'piece', 'pieces'])
                    || str_contains($variantName, '(pcs)');

                $inputQty = $qty;
                $itemDisplayUnit = 'pc';

                if ($isWeightMode) {
                    $lineGross = round($inputQty * $price, 2);
                    if ($isPcsUnit) {
                        // Returned in pieces for a weight/meter product: stock in warehouse is in KG/Meters
                        $stockQty = $inputQty * $ppb;
                        $itemDisplayUnit = 'pcs';
                        $boxes = 0;
                        $loosePieces = 0;
                    } elseif ($saleUnit === 'in' || $saleUnit === 'inch' || $saleUnit === 'inches') {
                        $stockQty = $inputQty / 12;
                        $itemDisplayUnit = 'in';
                        $boxes = 0;
                        $loosePieces = 0;
                    } elseif ($saleUnit === 'gm' || $saleUnit === 'mm') {
                        $stockQty = $inputQty / 1000;
                        $itemDisplayUnit = ($sizeMode === 'by_meter') ? 'mm' : 'gm';
                        $boxes = 0;
                        $loosePieces = 0;
                    } else {
                        $stockQty = $inputQty;
                        $itemDisplayUnit = ($sizeMode === 'by_meter') ? 'mtr' : (($sizeMode === 'by_feet') ? 'ft' : 'kg');
                        $boxes = 0;
                        $loosePieces = 0;
                    }
                } elseif ($sizeMode === 'by_size') {
                    $stockQty = $inputQty;
                    $lineGross = round($ppm2 * $inputQty * $price, 2);
                    $itemDisplayUnit = $saleUnit ?: 'pc';
                    $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                    $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                } elseif ($sizeMode === 'by_cartons' || $sizeMode === 'by_carton') {
                    $lineGross = round($inputQty * $price, 2);
                    if ($saleUnit === 'pcs' || $saleUnit === 'pc') {
                        $stockQty = $inputQty;
                        $itemDisplayUnit = 'pcs';
                        $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                        $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                    } else {
                        $stockQty = $inputQty * $ppb;
                        $itemDisplayUnit = 'ctn';
                        $boxes = floor($inputQty);
                        $loosePieces = fmod((float)$inputQty, 1) * $ppb;
                    }
                } else {
                    $stockQty = $inputQty;
                    $lineGross = round($inputQty * $price, 2);
                    $itemDisplayUnit = $saleUnit ?: 'pc';
                    $boxes = floor($inputQty / ($ppb > 0 ? $ppb : 1));
                    $loosePieces = fmod((float)$inputQty, (float)($ppb > 0 ? $ppb : 1));
                }

                $effectiveDisc = min($lineGross, max(0, $itemDisc));
                $lineTotal = round($lineGross - $effectiveDisc, 2);

                SaleReturnItem::create([
                    'sale_return_id' => $return->id,
                    'product_id' => $productId,
                    'color' => $request->color[$idx] ?? null,
                    'warehouse_id' => $validated['warehouse_id'],
                    'qty' => $inputQty,
                    'boxes' => $boxes + ($ppb > 0 ? ($loosePieces / $ppb) : 0),
                    'loose_pieces' => $loosePieces,
                    'price' => $price,
                    'item_discount' => $effectiveDisc,
                    'unit' => $itemDisplayUnit,
                    'line_total' => $lineTotal,
                ]);

                // Update Stock (INCREMENT - goods returned into warehouse)
                $stock = WarehouseStock::where('warehouse_id', $validated['warehouse_id'])
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                $qtyDiv = ($isWeightMode || in_array($sizeMode, ['by_feet', 'by_meter', 'by_pieces']) || $ppb <= 1) ? 1 : $ppb;

                if ($stock) {
                    $currentTotalPieces = $stock->total_pieces;
                    if ($currentTotalPieces == 0 && $stock->quantity > 0) {
                        $currentTotalPieces = $stock->quantity * $ppb;
                    }
                    $newTotalPieces = $currentTotalPieces + $stockQty;
                    $stock->total_pieces = $newTotalPieces;
                    $stock->quantity = $newTotalPieces / $qtyDiv;
                    $stock->save();
                } else {
                    WarehouseStock::create([
                        'warehouse_id' => $validated['warehouse_id'],
                        'product_id' => $productId,
                        'total_pieces' => $stockQty,
                        'quantity' => $stockQty / $qtyDiv,
                        'price' => 0
                    ]);
                }

                // Movement Record
                $movements[] = [
                    'product_id' => $productId,
                    'type' => 'in',
                    'qty' => $stockQty,
                    'ref_type' => 'SALE_RETURN',
                    'ref_id' => $return->id,
                    'note' => "Return #{$nextInvoice}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $subtotal += $lineGross;
                $totalItemDiscount += $effectiveDisc;
            }

            if (!empty($movements)) {
                DB::table('stock_movements')->insert($movements);
            }

            $extraDiscount = max(0, (float) ($request->extra_discount ?? 0));
            $netAmount = max(0, round(($subtotal - $totalItemDiscount) - $extraDiscount, 2));

            // Direct returns purely adjust customer balance in ledger (Credit Note)
            $return->update([
                'bill_amount' => $subtotal,
                'item_discount' => $totalItemDiscount,
                'extra_discount' => $extraDiscount,
                'net_amount' => $netAmount,
                'paid' => 0,
                'balance' => $netAmount,
            ]);

            // Create Journal Voucher (Credit Note) -> Credits Customer Ledger!
            $transactionService = app(\App\Services\TransactionService::class);
            if (method_exists($transactionService, 'createSaleReturnVoucher')) {
                $transactionService->createSaleReturnVoucher($return);
            }

            $this->syncCustomerLedgerForReturn($return, $netAmount, null);

            DB::commit();

            return redirect()->route('sale.return.index')->with('success', "Sale return #{$nextInvoice} created successfully. Stock increased and Rs. " . number_format($netAmount, 2) . " credited to customer ledger.");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Error creating return: ' . $e->getMessage());
        }
    }

    /**
     * View a specific sale return
     */
    public function viewReturn($id)
    {
        $return = SaleReturn::with(['customer', 'sale.returns', 'warehouse', 'items.product'])->findOrFail($id);
        return view('admin_panel.sale.sale_return.show', compact('return'));
    }

    /**
     * Keep legacy CustomerLedger and Customer.previous_balance aligned with posted return vouchers.
     */
    private function syncCustomerLedgerForReturn(SaleReturn $return, float $creditDelta, ?Sale $sale): void
    {
        $customerId = $sale ? $sale->customer_id : $return->customer_id;
        if (!$customerId || abs($creditDelta) < 0.001) {
            return;
        }

        $balanceService = app(\App\Services\BalanceService::class);
        $newBalance = $balanceService->getCustomerBalance($customerId);
        $prevBalance = round($newBalance + $creditDelta, 2);

        \App\Models\CustomerLedger::create([
            'customer_id' => $customerId,
            'admin_or_user_id' => auth()->id() ?? 1,
            'previous_balance' => $prevBalance,
            'opening_balance' => 0,
            'closing_balance' => $newBalance,
            'description' => "Sale Return #{$return->return_invoice}" . ($sale ? " (Invoice #{$sale->invoice_no})" : ''),
        ]);

        Customer::where('id', $customerId)->update([
            'previous_balance' => $newBalance,
        ]);
    }
}
