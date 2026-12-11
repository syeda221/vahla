<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['products', 'warehouse_stocks'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'uuid')) {
                    $table->string('uuid', 36)->nullable()->index();
                }
                if (!Schema::hasColumn($tableName, 'is_synced')) {
                    $table->tinyInteger('is_synced')->default(0)->index();
                }
            });

            DB::update("UPDATE `{$tableName}` SET `uuid` = UUID() WHERE `uuid` IS NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['products', 'warehouse_stocks'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'uuid')) {
                    $table->dropColumn('uuid');
                }
                if (Schema::hasColumn($tableName, 'is_synced')) {
                    $table->dropColumn('is_synced');
                }
            });
        }
    }
};
