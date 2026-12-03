<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 质量抽样（P1-04）：sampling_plans + 模板/检验单的抽样字段。
 *
 * 抽样方案 = 批量区间 + AQL + 样本量 n + 接收数 Ac + 拒收数 Re。
 * 检验单记录本批的 lot_qty / sample_size / Ac / Re / 实测不良数，判定结果可追溯。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('sampling_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('standard', 64)->default('GB/T 2828.1-2012');
            $table->string('inspection_level', 8)->default('II');
            $table->decimal('aql', 5, 2);
            $table->unsignedInteger('lot_min')->default(1);
            $table->unsignedInteger('lot_max')->nullable();
            $table->unsignedInteger('sample_size');
            $table->unsignedInteger('accept_no')->default(0);
            $table->unsignedInteger('reject_no')->default(1);
            $table->string('severity', 12)->default('normal'); // normal / tightened / reduced
            $table->boolean('is_active')->default(true)->index();
            $table->string('note')->nullable();
            $table->string('source', 16)->default('demo');
            $table->timestamps();

            $table->index(['aql', 'lot_min']);
        });

        Schema::connection('mes')->table('inspection_templates', function (Blueprint $table) {
            $table->decimal('sampling_aql', 5, 2)->nullable();
        });

        Schema::connection('mes')->table('inspections', function (Blueprint $table) {
            $table->decimal('sampling_aql', 5, 2)->nullable();
            $table->unsignedInteger('lot_qty')->nullable();
            $table->unsignedInteger('sample_size')->nullable();
            $table->unsignedInteger('accept_no')->nullable();
            $table->unsignedInteger('reject_no')->nullable();
            $table->unsignedInteger('sample_defects')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('inspections', function (Blueprint $table) {
            $table->dropColumn(['sampling_aql', 'lot_qty', 'sample_size', 'accept_no', 'reject_no', 'sample_defects']);
        });

        Schema::connection('mes')->table('inspection_templates', function (Blueprint $table) {
            $table->dropColumn('sampling_aql');
        });

        Schema::connection('mes')->dropIfExists('sampling_plans');
    }
};
