<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 工装模具 / 夹具 / 量具台账（P1-01，2026-12-03）。
 *
 * toolings 一张表覆盖三类：fixture 夹具、mold 模具、gauge 量具。
 * 模具/夹具按寿命（模次）管理，量具按校准周期管理；保养周期两类都可用。
 * tooling_records 记录校准、保养、使用（模次累加）、维修历史，便于追溯。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('toolings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('category', 16)->default('fixture')->index(); // fixture / mold / gauge
            $table->string('spec', 120)->nullable();
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers');
            $table->string('location', 80)->nullable();
            $table->string('keeper', 40)->nullable();
            $table->string('status', 16)->default('active')->index();     // active / expired / scrapped

            $table->integer('life_limit')->nullable();                    // 寿命上限（模次）
            $table->integer('life_used')->default(0);
            $table->string('life_unit', 12)->default('shots');            // shots / days

            $table->integer('calibration_cycle_days')->nullable();
            $table->date('last_calibrated_at')->nullable();
            $table->date('next_calibration_at')->nullable()->index();
            $table->string('certificate_no', 60)->nullable();

            $table->integer('maintenance_cycle_days')->nullable();
            $table->date('last_maintained_at')->nullable();
            $table->date('next_maintenance_at')->nullable()->index();

            $table->string('remark', 255)->nullable();
            $table->string('source', 16)->default('manual');              // manual / demo
            $table->timestamps();
        });

        Schema::connection('mes')->create('tooling_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tooling_id')->constrained('toolings')->cascadeOnDelete();
            $table->string('type', 16)->index();                          // calibration / maintenance / usage / repair
            $table->date('performed_at');
            $table->foreignId('performed_by')->nullable()->constrained('users');
            $table->string('result', 16)->default('pass');                // pass / fail
            $table->integer('qty')->nullable();                           // usage 模次
            $table->date('next_due_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->string('source', 16)->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('tooling_records');
        Schema::connection('mes')->dropIfExists('toolings');
    }
};
