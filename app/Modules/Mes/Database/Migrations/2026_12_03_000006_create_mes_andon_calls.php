<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES Andon 异常呼叫（P0-06，2026-12-03）。
 *
 * 一条 andon_call 就是现场一次安灯呼叫：来源可以是工单、设备、质量或物料；
 * 状态 open（待响应）→ acknowledged（处理中）→ resolved（已解决）；
 * 长时间未响应可手动「升级」，升级会写站内通知给班组长，看板用红色标出超时。
 *
 * 单号：ANDON-2026-0001。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('andon_calls', function (Blueprint $table) {
            $table->id();
            $table->string('call_no', 32)->unique();
            $table->string('source_type', 16)->default('other')->index();   // work_order / equipment / quality / material / other
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders');
            $table->foreignId('equipment_id')->nullable()->constrained('equipments');
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers');
            $table->string('station', 64)->nullable();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('severity', 16)->default('medium')->index();     // low / medium / high / critical
            $table->string('status', 16)->default('open')->index();         // open / acknowledged / resolved
            $table->foreignId('caller_id')->nullable()->constrained('users');
            $table->foreignId('responder_id')->nullable()->constrained('users');
            $table->text('resolution')->nullable();
            $table->timestamp('called_at')->nullable()->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->integer('response_minutes')->nullable();
            $table->boolean('escalated')->default(false);
            $table->integer('escalation_level')->default(0);
            $table->timestamp('escalated_at')->nullable();
            $table->text('escalation_note')->nullable();
            $table->string('source', 16)->default('manual');                // manual / demo
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('andon_calls');
    }
};
