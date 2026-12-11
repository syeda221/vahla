<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('delivery_challans')) {
            return;
        }

        Schema::table('delivery_challans', function (Blueprint $table) {
            if (!Schema::hasColumn('delivery_challans', 'uuid')) {
                $table->string('uuid', 36)->nullable()->index();
            }
            if (!Schema::hasColumn('delivery_challans', 'is_synced')) {
                $table->tinyInteger('is_synced')->default(0)->index();
            }
        });

        DB::update("UPDATE `delivery_challans` SET `uuid` = UUID() WHERE `uuid` IS NULL");
    }

    public function down(): void
    {
        if (!Schema::hasTable('delivery_challans')) {
            return;
        }

        Schema::table('delivery_challans', function (Blueprint $table) {
            if (Schema::hasColumn('delivery_challans', 'uuid')) {
                $table->dropColumn('uuid');
            }
            if (Schema::hasColumn('delivery_challans', 'is_synced')) {
                $table->dropColumn('is_synced');
            }
        });
    }
};
