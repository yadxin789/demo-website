<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 期末结转模板：把"月结时按规则自动生成的结转分录"做成可配置模板。
 *
 * 模板 = 若干条两腿分录行，每行说明「借哪个科目 / 贷哪个科目 / 金额怎么算」：
 *   fixed        固定金额（折旧、摊销、定额税金等）
 *   balance_rate 按来源科目期末余额 × 比例（坏账准备、存货跌价等）
 *   period_rate  按来源科目本期发生额 × 比例（制造费用、待摊费用分摊等）
 *
 * 同时把 gl_vouchers 的来源唯一键从 (source_type, source_id) 扩成
 * (source_type, source_id, source_no)：模板凭证的 source_id 是模板 ID、
 * source_no 是期间码，这样同一模板可以在每个月各生成一张，又能保证同月幂等；
 * 期末结转/年结凭证的 source_no 同样承担"期间/年度"维度。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        if (! Schema::hasTable('gl_closing_templates')) {
            Schema::create('gl_closing_templates', function (Blueprint $table) {
                $table->id();
                $table->string('code', 32)->unique()->comment('模板编码');
                $table->string('name', 100)->comment('模板名称，如"固定资产折旧计提"');
                $table->string('frequency', 16)->default('monthly')->comment('monthly/quarterly/yearly');
                $table->boolean('is_active')->default(true);
                $table->string('remark')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gl_closing_template_lines')) {
            Schema::create('gl_closing_template_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('template_id');
                $table->unsignedInteger('line_no')->default(1);
                $table->string('debit_account', 32)->comment('借方科目编码');
                $table->string('credit_account', 32)->comment('贷方科目编码');
                $table->string('basis', 16)->default('fixed')->comment('fixed/balance_rate/period_rate');
                $table->string('source_account', 32)->nullable()->comment('取数来源科目（basis 非 fixed 时必填）');
                $table->decimal('rate', 9, 4)->default(0)->comment('比例，按百分数存，如 0.5 = 0.5%');
                $table->decimal('fixed_amount', 14, 2)->default(0);
                $table->string('summary', 200)->nullable();
                $table->timestamps();

                $table->index('template_id');
            });
        }

        // 唯一键扩容：允许同一 source_id（模板）在不同期间（source_no）各有一张凭证
        if (Schema::hasTable('gl_vouchers')) {
            try {
                Schema::table('gl_vouchers', function (Blueprint $table) {
                    $table->dropUnique('uk_gl_vouchers_source');
                });
            } catch (\Throwable) {
                // 索引不存在（或已扩容）时忽略
            }

            Schema::table('gl_vouchers', function (Blueprint $table) {
                $table->unique(['source_type', 'source_id', 'source_no'], 'uk_gl_vouchers_source');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('gl_vouchers')) {
            try {
                Schema::table('gl_vouchers', function (Blueprint $table) {
                    $table->dropUnique('uk_gl_vouchers_source');
                });
            } catch (\Throwable) {
            }

            Schema::table('gl_vouchers', function (Blueprint $table) {
                $table->unique(['source_type', 'source_id'], 'uk_gl_vouchers_source');
            });
        }

        Schema::dropIfExists('gl_closing_template_lines');
        Schema::dropIfExists('gl_closing_templates');
    }
};