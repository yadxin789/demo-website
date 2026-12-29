<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 财务闭环（销售出库成本）：出货单明细。
 *
 * 原 shipments 只有单头（`total_qty`），没有明细，导致"出库 → 结转销售成本"无法取数。
 * 补一张 shipment_lines：按销售订单行记录本次出库数量、出库时点标准成本与成本金额，
 * 供总账生成 借 主营业务成本 / 贷 库存商品 的凭证。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        if (Schema::hasTable('shipment_lines')) {
            return;
        }

        Schema::create('shipment_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shipment_id')->comment('出货单ID');
            $table->unsignedBigInteger('order_line_id')->nullable()->comment('销售订单行ID');
            $table->unsignedBigInteger('material_id')->comment('物料ID');
            $table->decimal('qty', 12, 2)->default(0)->comment('本次出库数量');
            $table->decimal('unit_cost', 14, 4)->nullable()->comment('出库时点标准成本单价');
            $table->decimal('cost_amount', 14, 2)->default(0)->comment('结转成本金额 = 数量 × 标准成本');
            $table->timestamps();

            $table->index('shipment_id', 'shipment_lines_idx_shipment');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_lines');
    }
};