<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T-BL3：库存流水记录批次与库位维度，出库按 FEFO（最早效期优先）扣减批次。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        Schema::connection('ec')->table('inventory_flows', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('warehouse_id')->constrained('inventory_batches');
            $table->foreignId('location_id')->nullable()->after('batch_id')->constrained('warehouse_locations');
        });
    }

    public function down(): void
    {
        Schema::connection('ec')->table('inventory_flows', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropForeign(['location_id']);
            $table->dropColumn(['batch_id', 'location_id']);
        });
    }
};
