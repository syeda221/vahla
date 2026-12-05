<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'returned_amount')) {
                $table->decimal('returned_amount', 15, 2)->default(0)->after('total_net');
            }
            if (!Schema::hasColumn('sales', 'return_status')) {
                $table->string('return_status', 20)->default('none')->after('returned_amount');
            }
        });

        // Backfill return summary columns from existing sale_returns
        $salesWithReturns = DB::table('sale_returns')
            ->whereNotNull('sale_id')
            ->where(function ($q) {
                $q->whereIn('status', ['posted', 'approved', 'completed', 'returned'])
                  ->orWhereNull('status');
            })
            ->selectRaw('sale_id, COALESCE(SUM(net_amount), 0) as total_returned')
            ->groupBy('sale_id')
            ->get();

        foreach ($salesWithReturns as $row) {
            $sale = DB::table('sales')->where('id', $row->sale_id)->first(['id', 'total_net', 'sale_status']);
            if (!$sale) {
                continue;
            }

            $returnedAmt = round((float) $row->total_returned, 2);
            $totalNet = (float) ($sale->total_net ?? 0);

            $returnStatus = 'none';
            if ($sale->sale_status === 'returned' || ($totalNet > 0 && $returnedAmt >= ($totalNet - 0.01))) {
                $returnStatus = 'full';
            } elseif ($returnedAmt > 0.001) {
                $returnStatus = 'partial';
            }

            DB::table('sales')->where('id', $sale->id)->update([
                'returned_amount' => $returnedAmt,
                'return_status' => $returnStatus,
            ]);
        }

        // Also mark sales whose sale_status is already 'returned' without matching sale_returns row
        DB::table('sales')
            ->where('sale_status', 'returned')
            ->where('return_status', 'none')
            ->update(['return_status' => 'full']);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'return_status')) {
                $table->dropColumn('return_status');
            }
            if (Schema::hasColumn('sales', 'returned_amount')) {
                $table->dropColumn('returned_amount');
            }
        });
    }
};
