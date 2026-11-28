<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\WarehouseStock;

class SyncPurchaseStock extends Command
{
    protected $signature = 'purchase:sync-stock {purchase_id=8}';

    protected $description = 'Sync missing stock movements and warehouse stock for a purchase invoice';

    public function handle()
    {
        $purchaseId = (int) $this->argument('purchase_id');
        $purchase = Purchase::find($purchaseId);

        if (!$purchase) {
            $this->error("Purchase #{$purchaseId} not found.");
            return 1;
        }

        $branchId = (int) ($purchase->branch_id ?? 1);
        $warehouseId = (int) ($purchase->warehouse_id ?? 1);

        $this->info("Checking stock for Purchase #{$purchaseId} ({$purchase->invoice_no})...");

        $items = PurchaseItem::with('product')->where('purchase_id', $purchase->id)->get();
        $updatedCount = 0;

        foreach ($items as $item) {
            $item->update(['received_qty' => $item->qty]);

            $hasMovement = DB::table('stock_movements')
                ->where('ref_id', $purchase->id)
                ->where('product_id', $item->product_id)
                ->where('ref_type', 'PURCHASE')
                ->exists();

            if ($hasMovement) {
                $this->line("Product #{$item->product_id} ({$item->product->item_name}) already has stock movement. Skipped.");
                continue;
            }

            $convFactor = 1;
            $unit = strtolower(trim($item->unit ?? ''));
            if (!empty($item->color)) {
                $itemColor = $item->color;
                $b64Decoded = base64_decode($itemColor, true);
                $json = $b64Decoded !== false ? json_decode($b64Decoded, true) : null;
                if (!is_array($json)) {
                    $json = json_decode($itemColor, true);
                }
                if (is_array($json)) {
                    if (isset($json['conv_factor']) && (float)$json['conv_factor'] > 0) {
                        $convFactor = (float) $json['conv_factor'];
                    } elseif (isset($json['weight_per_piece']) && (float)$json['weight_per_piece'] > 0) {
                        $convFactor = (float) $json['weight_per_piece'] / 1000.0;
                    }
                    if (empty($unit) && isset($json['unit'])) {
                        $unit = strtolower(trim($json['unit']));
                    }
                }
            }

            $ppb = (float) ($item->pieces_per_box > 0 ? $item->pieces_per_box : ($item->product->pieces_per_box ?? 1));
            if ($ppb <= 0) $ppb = 1;

            $pSizeMode = $item->size_mode ?? ($item->product->size_mode ?? '');

            if ($unit === 'in' || $unit === 'inch' || $unit === 'inches') {
                $baseQty = ((float) $item->qty) / 12.0;
            } elseif ($unit === 'gm' || $unit === 'g' || $unit === 'gram' || $unit === 'grams' || $unit === 'mm') {
                $baseQty = ((float) $item->qty) / 1000.0;
            } elseif ($unit === 'carton' || $unit === 'ctn' || $unit === 'box' || ($pSizeMode === 'by_cartons' || $pSizeMode === 'by_box')) {
                $boxes = (int) $item->boxes_qty;
                $loose = (int) $item->loose_qty;
                $baseQty = ($boxes * $ppb) + $loose;
            } elseif ($pSizeMode === 'by_kg' || $pSizeMode === 'by_gm' || $pSizeMode === 'by_meter' || $pSizeMode === 'by_feet') {
                if ($unit === 'pcs' || $unit === 'pc' || $unit === 'piece' || ($convFactor > 0 && $convFactor != 1.0)) {
                    $baseQty = ((float) $item->qty) * $convFactor;
                } else {
                    $baseQty = (float) $item->qty;
                }
            } elseif ($unit === 'pcs' || $unit === 'pc' || $unit === 'piece') {
                $baseQty = (float) $item->qty;
            } else {
                $baseQty = ((float) $item->qty) * $convFactor;
            }

            $itemWhId = $item->warehouse_id ?: $warehouseId;

            $stockRecord = WarehouseStock::where('warehouse_id', $itemWhId)
                ->where('product_id', $item->product_id)
                ->first();

            if ($stockRecord) {
                $stockRecord->total_pieces += $baseQty;
                $stockRecord->quantity = $stockRecord->total_pieces / $ppb;
                $stockRecord->save();
            } else {
                WarehouseStock::create([
                    'warehouse_id' => $itemWhId,
                    'product_id' => $item->product_id,
                    'total_pieces' => $baseQty,
                    'quantity' => $baseQty / $ppb,
                    'price' => 0,
                ]);
            }

            DB::table('stock_movements')->insert([
                'product_id' => $item->product_id,
                'type' => 'in',
                'qty' => $baseQty,
                'ref_type' => 'PURCHASE',
                'ref_id' => $purchase->id,
                'note' => 'Purchase Confirmed',
                'created_at' => $purchase->updated_at ?? now(),
                'updated_at' => $purchase->updated_at ?? now(),
            ]);

            $this->info("Updated Product #{$item->product_id} ({$item->product->item_name}): +{$baseQty}");
            $updatedCount++;
        }

        $this->info("Successfully synced {$updatedCount} items for Purchase #{$purchaseId}.");
        return 0;
    }
}
