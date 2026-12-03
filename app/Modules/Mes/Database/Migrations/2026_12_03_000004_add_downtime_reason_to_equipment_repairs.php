<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 设备可靠性（P0-04）：报修单补停机原因与停机区间。
 *
 * down_minutes 沿用既有字段（OEE 已在用），这里补：
 *   downtime_reason  停机原因分类（MECH/ELEC/PNEU/TOOL/MATERIAL/CHANGE/PROGRAM/OTHER）
 *   downtime_start   停机开始（默认报修时刻）
 *   downtime_end     恢复时刻（修复/关单时写）
 *   source           数据来源（manual/demo），演示样本幂等清理用
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('equipment_repairs', function (Blueprint $table) {
            $table->string('downtime_reason', 32)->nullable()->index();
            $table->timestamp('downtime_start')->nullable();
            $table->timestamp('downtime_end')->nullable();
            $table->string('source', 16)->default('manual');
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('equipment_repairs', function (Blueprint $table) {
            $table->dropColumn(['downtime_reason', 'downtime_start', 'downtime_end', 'source']);
        });
    }
};
