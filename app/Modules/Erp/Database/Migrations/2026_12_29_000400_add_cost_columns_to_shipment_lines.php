<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 财务闭环（销售出库成本）：把成本字段补到已存在的 shipment_lines 上。
 *
 * 该表在早期版本里只有 shipment_id / order_line_id / qty（无物料、无成本），
 * 000300 迁移因"表已存在"跳过创建，因此这里做增量补列（新装机仍由 000300 建全表）。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        if (! Schema::hasTable('shipment_lines')) {
            return;
        }

        Schema::table('shipment_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('shipment_lines', 'material_id')) {
                $table->unsignedBigInteger('material_id')->nullable()->after('order_line_id')->comment('物料ID');
            }
            if (! Schema::hasColumn('shipment_lines', 'unit_cost')) {
                $table->decimal('unit_cost', 14, 4)->nullable()->after('qty')->comment('出库时点标准成本单价');
            }
            if (! Schema::hasColumn('shipment_lines', 'cost_amount')) {
                $table->decimal('cost_amount', 14, 2)->default(0)->after('unit_cost')->comment('结转成本金额');
            }
        });

        Schema::table('shipment_lines', function (Blueprint $table) {
            $table->index('material_id', 'shipment_lines_idx_material');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shipment_lines')) {
            return;
        }

        Schema::table('shipment_lines', function (Blueprint $table) {
            $table->dropIndex('shipment_lines_idx_material');
        });

        Schema::table('shipment_lines', function (Blueprint $table) {
            foreach (['cost_amount', 'unit_cost', 'material_id'] as $column) {
                if (Schema::hasColumn('shipment_lines', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};