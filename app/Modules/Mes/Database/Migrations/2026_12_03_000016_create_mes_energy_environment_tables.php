<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 能源与环境监控（P2-01，2026-12-03）。
 *
 * energy_meters / energy_readings：水、电、气、压缩空气等能耗表计与累计读数。
 * environment_sensors / environment_readings：温湿度、洁净度（粒子数）传感器与读数。
 *
 * 读数表保留 external_ref 唯一键，供 IoT 网关断点重传时幂等去重；
 * 能耗读数同时存累计值 reading_value 与区间消费 consumption，便于直接汇总。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('energy_meters', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('type', 20)->default('electricity')->index(); // electricity / water / gas / compressed_air
            $table->string('unit', 12)->default('kWh');
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers');
            $table->decimal('rate', 8, 4)->default(0);                    // 单价（元/单位）
            $table->decimal('monthly_quota', 12, 3)->nullable();          // 月度配额，空=不考核
            $table->boolean('is_active')->default(true);
            $table->string('remark', 200)->nullable();
            $table->string('source', 16)->default('manual');              // manual / demo / iot
            $table->timestamps();
        });

        Schema::connection('mes')->create('energy_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained('energy_meters')->cascadeOnDelete();
            $table->dateTime('reading_at')->index();
            $table->decimal('reading_value', 14, 4);                      // 表计累计读数
            $table->decimal('consumption', 14, 4)->default(0);            // 与上一条读数的差值
            $table->string('source', 16)->default('manual');              // manual / demo / iot
            $table->string('external_ref', 64)->nullable()->unique();     // 网关幂等键
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['meter_id', 'reading_at']);
        });

        Schema::connection('mes')->create('environment_sensors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('zone', 80);                                   // 车间/区域
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers');
            $table->decimal('temp_min', 5, 2)->default(18);
            $table->decimal('temp_max', 5, 2)->default(28);
            $table->decimal('humidity_min', 5, 2)->default(40);
            $table->decimal('humidity_max', 5, 2)->default(70);
            $table->integer('particle_limit')->nullable();                // 粒子数上限，空=不采集洁净度
            $table->boolean('is_active')->default(true);
            $table->string('remark', 200)->nullable();
            $table->string('source', 16)->default('manual');
            $table->timestamps();
        });

        Schema::connection('mes')->create('environment_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sensor_id')->constrained('environment_sensors')->cascadeOnDelete();
            $table->dateTime('reading_at')->index();
            $table->decimal('temperature', 5, 2);
            $table->decimal('humidity', 5, 2);
            $table->integer('particle_count')->nullable();
            $table->string('status', 12)->default('normal')->index();     // normal / warning / alarm
            $table->string('source', 16)->default('manual');
            $table->string('external_ref', 64)->nullable()->unique();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['sensor_id', 'reading_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('environment_readings');
        Schema::connection('mes')->dropIfExists('environment_sensors');
        Schema::connection('mes')->dropIfExists('energy_readings');
        Schema::connection('mes')->dropIfExists('energy_meters');
    }
};
