<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 工艺 / BOM 版本与工程变更（P0-05，2026-12-03）。
 *
 * 思路：BOM 与工艺路线本来就带 version 字段，本次补上「生效区间 + 来源变更单」，
 * 让同一产品的多个版本能并存：旧版本归档、新版本生效，历史工单仍指向旧版本。
 *
 * ecns        ：工程变更通知单，状态 draft → reviewing → approved → applied / rejected。
 * ecn_lines   ：变更行，BOM 行（add/update/remove 组件）与工序行（add/update/remove 工序）。
 * boms/routings 增 effective_from / effective_to / ecn_id：记录这一版从哪天生效、由哪张 ECN 产生。
 *
 * 单号：ECN-2026-0001。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('ecns', function (Blueprint $table) {
            $table->id();
            $table->string('ecn_no', 32)->unique();
            $table->string('title', 120);
            $table->string('type', 16)->default('bom')->index();              // bom / routing / both
            $table->foreignId('product_material_id')->constrained('materials');
            $table->foreignId('bom_id')->nullable()->constrained('boms');
            $table->foreignId('routing_id')->nullable()->constrained('routings');
            $table->text('reason')->nullable();                              // 变更原因
            $table->text('change_desc')->nullable();                         // 变更内容说明
            $table->text('impact_note')->nullable();                         // 影响范围（人工补充）
            $table->string('status', 16)->default('draft')->index();         // draft/reviewing/approved/applied/rejected
            $table->date('effective_at')->nullable();                        // 计划生效日
            $table->foreignId('applicant_id')->nullable()->constrained('users');
            $table->foreignId('approver_id')->nullable()->constrained('users');
            $table->text('reject_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->string('source', 16)->default('manual');                 // manual / demo
            $table->timestamps();
        });

        Schema::connection('mes')->create('ecn_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ecn_id')->constrained('ecns')->cascadeOnDelete();
            $table->string('target', 8)->index();                            // bom / routing
            $table->string('change_type', 8);                                // add / update / remove
            $table->foreignId('material_id')->nullable()->constrained('materials');
            $table->decimal('qty_per', 14, 4)->nullable();
            $table->decimal('loss_rate', 6, 4)->nullable();
            $table->integer('seq')->nullable();
            $table->integer('op_no')->nullable();
            $table->string('op_name', 64)->nullable();
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers');
            $table->decimal('std_minutes', 10, 2)->nullable();
            $table->boolean('inspection_required')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::connection('mes')->table('boms', function (Blueprint $table) {
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->unsignedBigInteger('ecn_id')->nullable()->index();
        });

        Schema::connection('mes')->table('routings', function (Blueprint $table) {
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->unsignedBigInteger('ecn_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('routings', function (Blueprint $table) {
            $table->dropColumn(['effective_from', 'effective_to', 'ecn_id']);
        });

        Schema::connection('mes')->table('boms', function (Blueprint $table) {
            $table->dropColumn(['effective_from', 'effective_to', 'ecn_id']);
        });

        Schema::connection('mes')->dropIfExists('ecn_lines');
        Schema::connection('mes')->dropIfExists('ecns');
    }
};
