<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 质量（P0-03 SPC）：spc_alarms 超限告警。
 *
 * 告警在检验提交时生成：
 *   rule=spec    实测值超出模板规格上下限（必然同时判 ng）
 *   rule=control 实测值超出历史 3σ 控制限（仍在规格内，属过程异常）
 * 只落"需要人看一眼"的记录，图表本身按需实时计算，不另建样本表。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('spc_alarms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->string('inspection_no', 32)->index();
            $table->foreignId('template_id')->nullable()->constrained('inspection_templates');
            $table->foreignId('operation_id')->nullable()->constrained('work_order_operations');
            $table->string('item_name', 64);
            $table->decimal('value', 14, 4);
            $table->decimal('lsl', 14, 4)->nullable();
            $table->decimal('usl', 14, 4)->nullable();
            $table->string('rule', 16)->default('spec');          // spec / control
            $table->string('severity', 8)->default('alarm');      // warn / alarm
            $table->string('message');
            $table->string('status', 8)->default('open')->index(); // open / ack
            $table->foreignId('ack_by')->nullable()->constrained('users');
            $table->timestamp('ack_at')->nullable();
            $table->timestamps();

            $table->index(['template_id', 'item_name', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('spc_alarms');
    }
};
