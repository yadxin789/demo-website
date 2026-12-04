<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 召回演练（P2-05）。
 *
 * 只存「演练单」：一张演练单锁定一次召回范围快照（批次、工单、入库、隔离、NG 检验），
 * 追溯计算本身实时读 lots / finished_receipts / quarantines / inspections，不再冗余存业务表。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('recall_drills', function (Blueprint $table) {
            $table->id();
            $table->string('drill_no', 32)->unique();
            $table->string('lot_no', 64)->index();                       // 可疑批次号
            $table->string('trigger_type', 16)->default('supplier');     // supplier/process/customer/other
            $table->string('reason', 300);                               // 触发原因
            $table->string('status', 16)->default('issued');             // issued/closed
            $table->unsignedTinyInteger('depth')->default(1);            // 追溯深度
            $table->unsignedInteger('affected_lots')->default(0);        // 受影响批次数（含根批次）
            $table->unsignedInteger('affected_work_orders')->default(0);
            $table->unsignedInteger('affected_receipts')->default(0);
            $table->decimal('affected_qty', 14, 3)->default(0);          // 受影响入库数量
            $table->decimal('quarantined_qty', 14, 3)->default(0);       // 其中已隔离数量
            $table->text('snapshot');                                    // 范围快照 JSON
            $table->string('created_by', 64);
            $table->string('issued_by', 64);
            $table->timestamp('issued_at');
            $table->string('closed_by', 64)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_note', 300)->nullable();
            $table->timestamps();

            $table->index(['status', 'issued_at']);
            $table->index('trigger_type');
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('recall_drills');
    }
};
