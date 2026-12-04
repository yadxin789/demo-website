<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES AI 辅助分析（P2-06）。
 *
 * 一条记录 = 一次可复核的分析结论：排产建议 / 异常预测 / 知识问答 / 视觉预检。
 * payload 固化当时的证据、评分与来源，后续业务数据变化不影响历史结论。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->string('insight_no', 32)->unique();
            $table->string('type', 20)->index();                     // schedule/anomaly/knowledge/vision
            $table->string('title', 160);
            $table->string('risk_level', 20)->default('info');       // info/low/medium/high/critical
            $table->decimal('score', 6, 1)->nullable();              // 0-100，越高越需要关注
            $table->string('summary', 500)->nullable();
            $table->text('payload');                                 // 证据、建议、来源 JSON
            $table->unsignedInteger('source_count')->default(0);
            $table->string('model', 80)->nullable();                 // local-rule / 服务商模型名
            $table->string('generated_by', 64);
            $table->timestamp('generated_at');
            $table->string('acked_by', 64)->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->string('ack_note', 300)->nullable();
            $table->timestamps();

            $table->index(['type', 'generated_at']);
            $table->index(['risk_level', 'acked_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('ai_insights');
    }
};
