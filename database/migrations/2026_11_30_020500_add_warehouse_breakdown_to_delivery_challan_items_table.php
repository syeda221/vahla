<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('delivery_challan_items', function (Blueprint $table) {
            if (!Schema::hasColumn('delivery_challan_items', 'warehouse_breakdown')) {
                $table->text('warehouse_breakdown')->nullable()->after('warehouse_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('delivery_challan_items', function (Blueprint $table) {
            if (Schema::hasColumn('delivery_challan_items', 'warehouse_breakdown')) {
                $table->dropColumn('warehouse_breakdown');
            }
        });
    }
};
