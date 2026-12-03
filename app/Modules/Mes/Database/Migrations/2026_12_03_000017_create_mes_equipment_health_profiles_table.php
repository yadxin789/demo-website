<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P2-02 预测性维护：设备健康阈值配置。
 *
 * 不新建遥测表，直接复用 P1-08 的 equipment_telemetry；本表只描述
 * 每台设备每个指标的正常区间、预警/报警阈值和评分权重。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('equipment_health_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipments')->cascadeOnDelete();
            $table->string('metric', 32);                 // vibration / temperature / pressure ...
            $table->string('label', 32);                  // 中文展示名
            $table->string('unit', 16)->nullable();
            $table->decimal('warning_low', 18, 4)->nullable();
            $table->decimal('warning_high', 18, 4)->nullable();
            $table->decimal('alarm_low', 18, 4)->nullable();
            $table->decimal('alarm_high', 18, 4)->nullable();
            $table->decimal('baseline_value', 18, 4)->nullable();
            $table->unsignedTinyInteger('weight')->default(3); // 1-5，越大越影响设备总分
            $table->boolean('is_active')->default(true);
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->unique(['equipment_id', 'metric']);
            $table->index(['metric', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('equipment_health_profiles');
    }
};
