<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 工单成本归集（P2-03，2026-12-04）。
 *
 * work_center_rates：工作中心费率卡，按小时计的人工/机器/制造费用费率。
 * work_order_cost_entries：工单费用条目，用于登记外协加工、运输、返工、能耗分摊等
 *                          不能直接从领料/报工数据推导的费用，金额允许为负用于冲销。
 *
 * 料、工、费的主体仍从既有业务数据（material_issue_lines / production_reports）实时归集，
 * 本迁移只补费率与手工条目两类配置，不新增成本快照表。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('work_center_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_center_id')->unique()->constrained('work_centers')->cascadeOnDelete();
            $table->decimal('labor_rate', 10, 2)->default(0);       // 人工费率 元/小时
            $table->decimal('machine_rate', 10, 2)->default(0);     // 机器费率 元/小时
            $table->decimal('overhead_rate', 10, 2)->default(0);    // 制造费用费率 元/小时
            $table->date('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('remark', 200)->nullable();
            $table->string('source', 16)->default('manual');        // manual / demo
            $table->timestamps();
        });

        Schema::connection('mes')->create('work_order_cost_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('type', 16)->default('other')->index();  // labor / machine / overhead / other
            $table->string('label', 80);                            // 费用名称
            $table->decimal('amount', 14, 2);                       // 金额（元），负数=冲销
            $table->date('occurred_on')->nullable();
            $table->string('note', 200)->nullable();
            $table->string('source', 16)->default('manual');        // manual / demo
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['work_order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('work_order_cost_entries');
        Schema::connection('mes')->dropIfExists('work_center_rates');
    }
};
