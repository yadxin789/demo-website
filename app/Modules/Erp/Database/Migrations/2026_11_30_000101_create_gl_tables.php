<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 总账（GL）二期补齐：会计科目、会计期间、记账凭证、凭证分录。
 *
 * 对标参考目录 ruoyi-erp 的 fin/gl（科目表 / 币种汇率 / 期间 / 凭证 / 报表）。
 * 演示站只做单币种总账，凭证支持草稿与过账，报表按科目类型汇总。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        if (! Schema::hasTable('gl_accounts')) {
            Schema::create('gl_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('account_code', 32)->unique();
                $table->string('account_name', 100);
                $table->string('account_type', 16);          // asset/liability/equity/income/expense
                $table->string('direction', 4)->default('debit'); // debit/credit 余额方向
                $table->string('parent_code', 32)->nullable();
                $table->unsignedTinyInteger('level')->default(1);
                $table->boolean('is_active')->default(true);
                $table->string('remark')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gl_periods')) {
            Schema::create('gl_periods', function (Blueprint $table) {
                $table->id();
                $table->string('period_code', 7)->unique();   // 2026-11
                $table->date('start_date');
                $table->date('end_date');
                $table->string('status', 16)->default('open'); // open/closed
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gl_vouchers')) {
            Schema::create('gl_vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('voucher_no', 32)->unique();
                $table->string('period_code', 7);
                $table->date('voucher_date');
                $table->string('summary', 200);
                $table->string('status', 16)->default('draft'); // draft/posted
                $table->decimal('total_debit', 14, 2)->default(0);
                $table->decimal('total_credit', 14, 2)->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->index(['period_code', 'status']);
            });
        }

        if (! Schema::hasTable('gl_voucher_lines')) {
            Schema::create('gl_voucher_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('voucher_id');
                $table->unsignedInteger('line_no')->default(1);
                $table->string('account_code', 32);
                $table->string('account_name', 100)->nullable();
                $table->string('summary', 200)->nullable();
                $table->decimal('debit', 14, 2)->default(0);
                $table->decimal('credit', 14, 2)->default(0);
                $table->timestamps();

                $table->index('voucher_id');
                $table->index('account_code');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_voucher_lines');
        Schema::dropIfExists('gl_vouchers');
        Schema::dropIfExists('gl_periods');
        Schema::dropIfExists('gl_accounts');
    }
};
