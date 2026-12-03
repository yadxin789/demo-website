<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 不合格品隔离与 MRB 评审（P0-02，2026-12-03）。
 *
 * quarantines  ：一张隔离单 = 一批被冻结的不合格品（来源：不良记录 / 检验判定 / 批次）。
 * mrb_reviews  ：MRB 评审记录，一张隔离单可以开多次评审，结论落定后回写隔离单与不良记录。
 *
 * 状态机：
 *   quarantines：quarantined（隔离中）→ reviewing（评审中）→ rework / concession / scrap / released（终态）
 *   mrb_reviews：draft（待评审）→ concluded（已结论）
 *
 * 单号：QR-2026-0001（隔离）、MRB-2026-0001（评审）。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('quarantines', function (Blueprint $table) {
            $table->id();
            $table->string('quarantine_no', 32)->unique();
            $table->string('source_type', 16)->default('defect')->index();   // defect / inspection / lot
            $table->foreignId('defect_id')->nullable()->constrained('defects');
            $table->foreignId('inspection_id')->nullable()->constrained('inspections');
            $table->string('lot_no', 64)->nullable()->index();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders');
            $table->foreignId('material_id')->nullable()->constrained('materials');
            $table->decimal('qty', 14, 3)->default(0);
            $table->string('unit', 16)->nullable();
            $table->string('defect_code', 32)->nullable();
            $table->text('reason')->nullable();
            $table->string('location', 64)->default('RED-01');               // 隔离区库位
            $table->string('status', 16)->default('quarantined')->index();
            $table->string('decision', 24)->nullable();                      // 最终处置结论
            $table->text('decision_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('quarantined_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('mes')->create('mrb_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('review_no', 32)->unique();
            $table->foreignId('quarantine_id')->constrained('quarantines')->cascadeOnDelete();
            $table->foreignId('chair_id')->nullable()->constrained('users');
            $table->json('member_ids')->nullable();
            $table->timestamp('meeting_at')->nullable();
            $table->string('conclusion', 24)->nullable();                    // rework / concession / scrap / release
            $table->text('note')->nullable();
            $table->string('status', 16)->default('draft')->index();         // draft / concluded
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('mrb_reviews');
        Schema::connection('mes')->dropIfExists('quarantines');
    }
};
