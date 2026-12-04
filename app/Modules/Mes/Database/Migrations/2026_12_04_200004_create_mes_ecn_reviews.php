<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1 / P0：ECN 会签记录。
 *
 * 现有 ecns 只有 applicant_id / approver_id，没有多角色会签明细。
 * 本表记录 QE / ME / 计划的会签意见，供“申请人不能自批”之外的独立判断留痕。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        if (Schema::connection('mes')->hasTable('ecn_reviews')) {
            return;
        }

        Schema::connection('mes')->create('ecn_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ecn_id')->constrained('ecns')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users');
            $table->string('reviewer_role', 32)->index();
            $table->string('decision', 16)->default('approved')->index(); // approved / rejected / abstained
            $table->text('comment')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['ecn_id', 'reviewer_role']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('ecn_reviews');
    }
};
