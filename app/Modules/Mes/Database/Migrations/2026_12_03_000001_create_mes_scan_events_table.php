<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 扫码采集（2026-12-03）：条码 / 批次 / 序列号扫描记录。
 *
 * 现场扫码的每一次解析都留痕（谁、什么时候、扫了什么、命中什么对象、做了什么动作），
 * 后续 SPC、追溯与审计都能复用这张表。落 mes.sqlite，不引用其它产品。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('scan_events', function (Blueprint $table) {
            $table->id();
            $table->string('code', 120);                       // 扫到的原始码值（已去前缀）
            $table->string('code_type', 20)->default('unknown'); // work_order | material | lot | unknown
            $table->string('ref_type', 30)->nullable();        // 命中对象类型
            $table->unsignedBigInteger('ref_id')->nullable();  // 命中对象 id
            $table->string('action', 20)->default('resolve');  // resolve | report | issue | receipt | bind | lookup
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('payload')->nullable();               // JSON：命中对象摘要
            $table->timestamps();

            $table->index(['code', 'created_at']);
            $table->index(['code_type', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('scan_events');
    }
};
