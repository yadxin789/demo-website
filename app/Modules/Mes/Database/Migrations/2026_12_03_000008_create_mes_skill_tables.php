<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 人员资质与技能矩阵（P1-02，2026-12-03）。
 *
 * skills：技能主数据（编码 / 名称 / 类别 / 默认有效期）。
 * user_skills：人员持证记录，一人一技能一条，记录等级、发证日、到期日、证书号。
 * routing_operations.required_skills / work_order_operations.required_skills：
 *   工序需要的技能编码数组（JSON），下达工单时随工艺带到工单工序，用于持证上岗校验。
 *   ECN 克隆工艺时也一并复制，避免新版本丢资质要求。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('category', 24)->default('operation')->index(); // operation / quality / equipment / safety / general
            $table->integer('validity_days')->nullable();                  // 默认证书有效期，空=长期
            $table->boolean('is_active')->default(true);
            $table->string('remark', 255)->nullable();
            $table->string('source', 16)->default('manual');               // manual / demo
            $table->timestamps();
        });

        Schema::connection('mes')->create('user_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->unsignedTinyInteger('level')->default(1);              // 1 初级 / 2 中级 / 3 高级 / 4 技师
            $table->date('certified_at')->nullable();
            $table->date('expires_at')->nullable()->index();               // 空=长期有效
            $table->string('certificate_no', 60)->nullable();
            $table->string('source', 16)->default('manual');
            $table->timestamps();

            $table->unique(['user_id', 'skill_id']);
        });

        Schema::connection('mes')->table('routing_operations', function (Blueprint $table) {
            $table->json('required_skills')->nullable();
        });

        Schema::connection('mes')->table('work_order_operations', function (Blueprint $table) {
            $table->json('required_skills')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('work_order_operations', function (Blueprint $table) {
            $table->dropColumn('required_skills');
        });

        Schema::connection('mes')->table('routing_operations', function (Blueprint $table) {
            $table->dropColumn('required_skills');
        });

        Schema::connection('mes')->dropIfExists('user_skills');
        Schema::connection('mes')->dropIfExists('skills');
    }
};
