<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Subcategory;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class ProductImportExportController extends Controller
{
    // ──────────────────────────────────────────────────────────
    //  TEMPLATE  –  blank CSV with simple product headers & examples
    // ──────────────────────────────────────────────────────────
    public function template()
    {
        $headers = $this->csvHeaders();

        $callback = function () use ($headers) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel opening
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            // Example 1: Pcs product
            fputcsv($handle, [
                '', 'Ceramic Mug', 'Crockery', 'Mugs', 'General',
                'by_pieces', '1', '50',
                '350', '320', '250',
                '0', '0', '5', '876543210001', '1',
            ]);

            // Example 2: Carton product (12 pcs/carton, 120 total pcs = 10 cartons)
            fputcsv($handle, [
                '', 'Ceramic Floor Tile', 'Tiles', 'Floor Tiles', 'Johnson',
                'by_cartons', '12', '120',
                '180', '170', '140',
                '0', '0', '10', '876543210002', '1',
            ]);

            // Example 3: Kg product
            fputcsv($handle, [
                '', 'Steel Wire', 'Hardware', 'Wires', 'General',
                'by_kg', '1', '25',
                '1000', '950', '700',
                '0', '0', '5', '876543210003', '1',
            ]);

            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products_template.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ]);
    }

    // ──────────────────────────────────────────────────────────
    //  EXPORT  –  all products as simple 1-row-per-product CSV
    // ──────────────────────────────────────────────────────────
    public function export(Request $request)
    {
        $query = Product::with([
            'category_relation',
            'sub_category_relation',
            'brand',
        ])->withSum('warehouseStocks', 'total_pieces')
          ->orderBy('id');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('item_name', 'like', "%{$s}%")
                  ->orWhere('item_code', 'like', "%{$s}%")
                  ->orWhere('barcode_path', 'like', "%{$s}%");
            });
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active' ? 1 : 0);
        }

        $products = $query->get();
        $headers  = $this->csvHeaders();

        $callback = function () use ($products, $headers) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($products as $p) {
                $sizeMode  = $p->size_mode ?? 'by_pieces';
                $pcsPerBox = $p->pieces_per_box > 0 ? (int) $p->pieces_per_box : 1;
                $stockPieces = (float) ($p->warehouse_stocks_sum_total_pieces ?? 0);

                // Fallback from legacy color JSON only if product-level prices are empty
                $baseVariant = null;
                if (!empty($p->color)) {
                    $parsed = is_string($p->color) ? json_decode($p->color, true) : $p->color;
                    if (is_array($parsed) && count($parsed) > 0 && is_array($parsed[0] ?? null)) {
                        $baseVariant = collect($parsed)->firstWhere('is_base_variant', 1) ?? $parsed[0];
                    }
                }

                $salePrice = (float) ($p->sale_price_per_piece ?: $p->sale_price_per_box ?: ($baseVariant['sale_price'] ?? 0));
                $wholesale = (float) ($p->wholesale_price ?: ($baseVariant['wholesale_price'] ?? 0));
                $purchPrice = (float) ($p->purchase_price_per_piece ?: ($baseVariant['purch_price'] ?? 0));
                $alertQty = !is_null($p->alert_carton_quantity) ? (int) $p->alert_carton_quantity : (int) ($baseVariant['alert'] ?? 0);
                $barcode = $p->barcode_path ?: ($baseVariant['barcode'] ?? '');

                fputcsv($handle, [
                    $p->item_code,
                    $p->item_name,
                    $p->category_relation->name ?? '',
                    $p->sub_category_relation->name ?? '',
                    $p->brand->name ?? '',
                    $sizeMode,
                    $pcsPerBox,
                    $stockPieces,
                    round($salePrice, 2),
                    round($wholesale, 2),
                    round($purchPrice, 2),
                    $p->sale_discount_percent ?? 0,
                    $p->purchase_discount_percent ?? 0,
                    $alertQty,
                    $barcode,
                    $p->is_active ? 1 : 0,
                ]);
            }

            fclose($handle);
        };

        $filename = 'products_export_' . now()->format('Y-m-d_H-i') . '.csv';

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ]);
    }

    // ──────────────────────────────────────────────────────────
    //  IMPORT STEP 1: VALIDATE & PREVIEW
    // ──────────────────────────────────────────────────────────
    public function importValidate(Request $request)
    {
        $request->validate([
            'csv_file'    => 'required|file|mimes:csv,txt|max:5120',
            'import_mode' => 'required|in:create,update_only',
        ]);

        $mode       = $request->input('import_mode');
        $autoCreate = $request->has('auto_create');

        $file   = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');

        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $headerRow = fgetcsv($handle);
        if (!$headerRow) {
            return redirect()->back()->with('error', 'CSV file is empty or invalid.');
        }

        $headerMap = [];
        foreach ($headerRow as $i => $col) {
            $headerMap[strtolower(trim($col))] = $i;
        }

        // Accepted column aliases (supports new simple template + legacy headers)
        $requiredCols = [
            'product_name' => ['product name', 'product_name', 'item_name', 'item name'],
            'sale_price'   => ['sale price', 'sale_price', 'sale_price_per_piece', 'variant sale price', 'variant_sale_price_per_piece'],
            'purch_price'  => ['purchase price', 'purch price', 'purchase_price', 'purchase_price_per_piece', 'variant purch price', 'variant purchase price', 'variant_purchase_price_per_piece'],
        ];

        foreach ($requiredCols as $possibleNames) {
            $found = false;
            foreach ($possibleNames as $pName) {
                if (isset($headerMap[$pName])) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return redirect()->back()->with('error', "Required column matching '{$possibleNames[0]}' not found. Please use the downloaded template.");
            }
        }

        $get = function (array $row, $possibleNames, $default = '') use ($headerMap) {
            if (!is_array($possibleNames)) {
                $possibleNames = [$possibleNames];
            }
            foreach ($possibleNames as $pName) {
                $key = strtolower(trim($pName));
                if (isset($headerMap[$key]) && isset($row[$headerMap[$key]])) {
                    return trim($row[$headerMap[$key]]);
                }
            }
            return $default;
        };

        $categories = Category::pluck('name', 'id')->map(fn ($name) => strtolower($name))->toArray();
        $brands     = Brand::pluck('name', 'id')->map(fn ($name) => strtolower($name))->toArray();

        $productsList = [];
        $errors       = [];
        $rowNum       = 1;
        $barcodesSeen = [];

        $masterDataToCreate = [
            'categories'    => [],
            'subcategories' => [],
            'brands'        => [],
        ];

        while (($row = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (empty(array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                continue;
            }

            $prodRef  = $get($row, ['item code', 'item_code', 'product reference', 'product_reference', 'id']);
            $prodName = $get($row, $requiredCols['product_name']);

            if (empty($prodRef)) {
                $prodRef = 'AUTO_GEN_' . $rowNum;
            }

            if (empty($prodName)) {
                $errors[] = ['row' => $rowNum, 'msg' => 'Product Name is required.'];
                continue;
            }

            $catName    = $get($row, ['category']);
            $subCatName = $get($row, ['sub category', 'sub_category']);
            $brandName  = $get($row, ['brand']);
            $barcode    = $get($row, ['barcode', 'barcode_path', 'variant barcode']);

            if (!empty($barcode)) {
                if (isset($barcodesSeen[$barcode])) {
                    $errors[] = ['row' => $rowNum, 'msg' => "Duplicate barcode '$barcode' found in CSV (Row " . $barcodesSeen[$barcode] . ').'];
                }
                $barcodesSeen[$barcode] = $rowNum;
            }

            if (!empty($catName) && !in_array(strtolower($catName), $categories)) {
                if ($autoCreate) {
                    if (!in_array($catName, $masterDataToCreate['categories'])) {
                        $masterDataToCreate['categories'][] = $catName;
                    }
                } else {
                    $errors[] = ['row' => $rowNum, 'msg' => "Category '$catName' does not exist."];
                }
            }

            if (!empty($brandName) && !in_array(strtolower($brandName), $brands)) {
                if ($autoCreate) {
                    if (!in_array($brandName, $masterDataToCreate['brands'])) {
                        $masterDataToCreate['brands'][] = $brandName;
                    }
                } else {
                    $errors[] = ['row' => $rowNum, 'msg' => "Brand '$brandName' does not exist."];
                }
            }

            $rawSizeMode = strtolower(trim($get($row, ['size mode', 'size_mode', 'unit', 'mode'], 'by_pieces')));
            $sizeMode    = match (true) {
                in_array($rawSizeMode, ['by_kg', 'kg', 'kgs', 'kilogram', 'kilograms'])        => 'by_kg',
                in_array($rawSizeMode, ['by_gm', 'gm', 'g', 'gram', 'grams'])                  => 'by_gm',
                in_array($rawSizeMode, ['by_ton', 'ton', 'tons'])                              => 'by_ton',
                in_array($rawSizeMode, ['by_cartons', 'by_carton', 'carton', 'cartons', 'ctn']) => 'by_cartons',
                in_array($rawSizeMode, ['by_bandal', 'bandal', 'bundal', 'bndl'])              => 'by_bandal',
                in_array($rawSizeMode, ['by_feet', 'ft', 'feet'])                              => 'by_feet',
                in_array($rawSizeMode, ['by_meter', 'meter', 'mtr', 'm'])                      => 'by_meter',
                default                                                                        => 'by_pieces',
            };

            $productsList[$prodRef] = [
                'row'            => $rowNum,
                'ref'            => $prodRef,
                'name'           => $prodName,
                'category'       => $catName,
                'sub_category'   => $subCatName,
                'brand'          => $brandName,
                'size_mode'      => $sizeMode,
                'pcs_per_carton' => max(1, (int) $get($row, ['pieces per box', 'pcs per box', 'pieces_per_box', 'pcs_per_carton'], 1)),
                'stock'          => max(0, (float) $get($row, ['stock', 'initial stock', 'total_pieces', 'variant stock', 'variant stock pieces', 'variant_stock', 'stock_total_pieces'], 0)),
                'sale_price'     => max(0, (float) $get($row, $requiredCols['sale_price'], 0)),
                'wholesale_price'=> max(0, (float) $get($row, ['wholesale price', 'wholesale_price', 'variant wholesale', 'variant wholesale price'], 0)),
                'purch_price'    => max(0, (float) $get($row, $requiredCols['purch_price'], 0)),
                'sale_discount'  => max(0, (float) $get($row, ['sale discount %', 'sale_discount_%', 'sale_discount_percent'], 0)),
                'purch_discount' => max(0, (float) $get($row, ['purchase discount %', 'purchase_discount_%', 'purchase_discount_percent'], 0)),
                'alert_qty'      => max(0, (int) $get($row, ['alert qty', 'alert', 'alert_carton_quantity', 'variant alert', 'variant_alert_qty'], 0)),
                'barcode'        => $barcode,
                'is_active'      => (int) $get($row, ['is active', 'is_active'], 1),
            ];
        }

        fclose($handle);

        $existingCodes    = Product::pluck('id', 'item_code')->toArray();
        $productsToCreate = 0;
        $productsToUpdate = 0;
        $ignored          = 0;
        $validPayload     = [];

        foreach ($productsList as $ref => $pData) {
            $isUpdate = isset($existingCodes[$ref]);
            if ($isUpdate) {
                $productsToUpdate++;
            } else {
                if ($mode === 'update_only') {
                    $ignored++;
                    continue;
                }
                $productsToCreate++;
            }
            $validPayload[$ref] = $pData;
        }

        Session::put('import_payload', [
            'mode'          => $mode,
            'auto_create'   => $autoCreate,
            'products'      => $validPayload,
            'master_data'   => $masterDataToCreate,
            'errors'        => $errors,
            'preview_stats' => [
                'products_create' => $productsToCreate,
                'products_update' => $productsToUpdate,
                'ignored'         => $ignored,
                'master_create'   => count($masterDataToCreate['categories']) + count($masterDataToCreate['brands']),
            ],
        ]);

        return redirect()->route('products.import.preview');
    }

    // ──────────────────────────────────────────────────────────
    //  IMPORT STEP 2: SHOW PREVIEW
    // ──────────────────────────────────────────────────────────
    public function importPreview()
    {
        if (!Session::has('import_payload')) {
            return redirect()->route('product')->with('error', 'Import session expired or invalid.');
        }

        $payload = Session::get('import_payload');
        return view('admin_panel.product.import_preview', compact('payload'));
    }

    // ──────────────────────────────────────────────────────────
    //  IMPORT STEP 3: CONFIRM & IMPORT
    // ──────────────────────────────────────────────────────────
    public function importConfirm()
    {
        if (!Session::has('import_payload')) {
            return redirect()->route('product')->with('error', 'Import session expired.');
        }

        $payload           = Session::get('import_payload');
        $productsToProcess = $payload['products'];
        $autoCreate        = $payload['auto_create'];

        $createdProducts = 0;
        $updatedProducts = 0;

        DB::beginTransaction();
        try {
            $catMap    = Category::pluck('id', 'name')->mapWithKeys(fn ($item, $key) => [strtolower($key) => $item])->toArray();
            $brandMap  = Brand::pluck('id', 'name')->mapWithKeys(fn ($item, $key) => [strtolower($key) => $item])->toArray();
            $subCatMap = Subcategory::pluck('id', 'name')->mapWithKeys(fn ($item, $key) => [strtolower($key) => $item])->toArray();

            if ($autoCreate) {
                foreach ($payload['master_data']['categories'] as $catName) {
                    $key = strtolower($catName);
                    if (!isset($catMap[$key])) {
                        $c = Category::create(['name' => $catName]);
                        $catMap[$key] = $c->id;
                    }
                }
                foreach ($payload['master_data']['brands'] as $brandName) {
                    $key = strtolower($brandName);
                    if (!isset($brandMap[$key])) {
                        $b = Brand::create(['name' => $brandName]);
                        $brandMap[$key] = $b->id;
                    }
                }
            }

            foreach ($productsToProcess as $ref => $pData) {
                $product = Product::where('item_code', $ref)->first();

                $cId = $catMap[strtolower($pData['category'])] ?? null;
                $bId = $brandMap[strtolower($pData['brand'])] ?? null;
                $sId = $subCatMap[strtolower($pData['sub_category'])] ?? null;

                $ppb         = max(1, (int) ($pData['pcs_per_carton'] ?? 1));
                $sizeMode    = $pData['size_mode'] ?? 'by_pieces';
                $stockTotal  = (float) ($pData['stock'] ?? 0);
                $salePrice   = (float) ($pData['sale_price'] ?? 0);
                $wholesale   = (float) ($pData['wholesale_price'] ?? 0);
                $purchPrice  = (float) ($pData['purch_price'] ?? 0);
                $alertQty    = (int) ($pData['alert_qty'] ?? 0);
                $weightPerPc = $sizeMode === 'by_kg' ? 1000 : ($sizeMode === 'by_gm' ? 1 : 0);

                $isPackMode = in_array($sizeMode, ['by_cartons', 'by_bandal']);
                $saleBox    = $isPackMode ? round($salePrice * $ppb, 2) : $salePrice;
                $purchBox   = $isPackMode ? round($purchPrice * $ppb, 2) : $purchPrice;

                if ($product) {
                    $product->update([
                        'item_name'                 => $pData['name'],
                        'category_id'               => $cId ?? $product->category_id,
                        'sub_category_id'           => $sId ?? $product->sub_category_id,
                        'brand_id'                  => $bId ?? $product->brand_id,
                        'size_mode'                 => $sizeMode,
                        'pieces_per_box'            => $ppb,
                        'sale_discount_percent'     => $pData['sale_discount'],
                        'purchase_discount_percent' => $pData['purch_discount'],
                        'sale_price_per_piece'      => $salePrice,
                        'sale_price_per_box'        => $saleBox,
                        'wholesale_price'           => $wholesale,
                        'weight_per_piece'          => $weightPerPc,
                        'purchase_price_per_piece'  => $purchPrice,
                        'purchase_price_per_box'    => $purchBox,
                        'alert_carton_quantity'     => $alertQty,
                        'alert_quantity'            => $alertQty * $ppb,
                        'barcode_path'              => !empty($pData['barcode']) ? $pData['barcode'] : $product->barcode_path,
                        'color'                     => null,
                        'is_active'                 => $pData['is_active'],
                    ]);

                    $ws = WarehouseStock::firstOrNew([
                        'warehouse_id' => 1,
                        'product_id'   => $product->id,
                    ]);
                    $diff = $stockTotal - (float) ($ws->total_pieces ?? 0);
                    $ws->total_pieces = $stockTotal;
                    $ws->quantity     = round($stockTotal / $ppb, 2);
                    $ws->remarks      = 'Updated via Bulk Import';
                    $ws->save();

                    if ($diff != 0) {
                        StockMovement::create([
                            'product_id' => $product->id,
                            'type'       => 'adjustment',
                            'qty'        => $diff,
                            'ref_type'   => 'IMPORT',
                            'note'       => 'Stock adjusted via CSV import',
                        ]);
                    }

                    $updatedProducts++;
                } else {
                    $lastProduct = Product::orderBy('id', 'desc')->first();
                    $actualRef   = $lastProduct ? ('ITEM-' . str_pad($lastProduct->id + 1, 4, '0', STR_PAD_LEFT)) : 'ITEM-0001';

                    $product = Product::create([
                        'creater_id'                => Auth::id(),
                        'item_code'                 => $actualRef,
                        'item_name'                 => $pData['name'],
                        'category_id'               => $cId,
                        'sub_category_id'           => $sId,
                        'brand_id'                  => $bId,
                        'size_mode'                 => $sizeMode,
                        'pieces_per_box'            => $ppb,
                        'sale_discount_percent'     => $pData['sale_discount'],
                        'purchase_discount_percent' => $pData['purch_discount'],
                        'sale_price_per_piece'      => $salePrice,
                        'sale_price_per_box'        => $saleBox,
                        'wholesale_price'           => $wholesale,
                        'weight_per_piece'          => $weightPerPc,
                        'purchase_price_per_piece'  => $purchPrice,
                        'purchase_price_per_box'    => $purchBox,
                        'alert_carton_quantity'     => $alertQty,
                        'alert_quantity'            => $alertQty * $ppb,
                        'color'                     => null,
                        'is_active'                 => $pData['is_active'],
                        'is_part'                   => 0,
                        'is_assembled'              => 0,
                        'barcode_path'              => !empty($pData['barcode']) ? $pData['barcode'] : rand(100000000000, 999999999999),
                        'total_m2'                  => 0,
                        'price_per_m2'              => 0,
                        'purchase_price_per_m2'     => 0,
                        'pieces_per_m2'             => 0,
                        'height'                    => 0,
                        'width'                     => 0,
                    ]);

                    WarehouseStock::create([
                        'warehouse_id' => 1,
                        'product_id'   => $product->id,
                        'quantity'     => round($stockTotal / $ppb, 2),
                        'total_pieces' => $stockTotal,
                        'remarks'      => 'Initial Stock via Import',
                    ]);

                    if ($stockTotal > 0) {
                        StockMovement::create([
                            'product_id' => $product->id,
                            'type'       => 'adjustment',
                            'qty'        => $stockTotal,
                            'ref_type'   => 'IMPORT',
                            'note'       => 'Initial Stock via CSV import',
                        ]);
                    }

                    $createdProducts++;
                }
            }

            DB::commit();
            Session::forget('import_payload');

            return redirect()->route('product')->with('success', "Import completed successfully. {$createdProducts} products created, {$updatedProducts} products updated.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('product')->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    // ──────────────────────────────────────────────────────────
    //  Helper – canonical simple-product CSV column headers
    // ──────────────────────────────────────────────────────────
    private function csvHeaders(): array
    {
        return [
            'Item Code',
            'Product Name',
            'Category',
            'Sub Category',
            'Brand',
            'Size Mode',
            'Pieces Per Box',
            'Stock',
            'Sale Price',
            'Wholesale Price',
            'Purchase Price',
            'Sale Discount %',
            'Purchase Discount %',
            'Alert Qty',
            'Barcode',
            'Is Active',
        ];
    }
}
