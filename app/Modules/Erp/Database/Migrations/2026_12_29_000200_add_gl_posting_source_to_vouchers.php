<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 财务闭环（GL 自动记账）：凭证增加来源单据三元组。
 *
 * source_type / source_id 唯一，保证"一张业务单据只生成一张凭证"，
 * 从而让自动记账天然幂等，重复点"生成凭证"或重复执行业务动作都不会重复入账。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        if (! Schema::hasTable('gl_vouchers')) {
            return;
        }

        Schema::table('gl_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('gl_vouchers', 'source_type')) {
                $table->string('source_type', 32)->nullable()->after('summary')
                    ->comment('来源单据类型：customer_invoice/supplier_bill/payment/goods_receipt/shipment');
            }
            if (! Schema::hasColumn('gl_vouchers', 'source_id')) {
                $table->unsignedBigInteger('source_id')->nullable()->after('source_type')
                    ->comment('来源单据ID');
            }
            if (! Schema::hasColumn('gl_vouchers', 'source_no')) {
                $table->string('source_no', 64)->nullable()->after('source_id')
                    ->comment('来源单据号（冗余，便于对账）');
            }
        });

        Schema::table('gl_vouchers', function (Blueprint $table) {
            $table->unique(['source_type', 'source_id'], 'uk_gl_vouchers_source');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('gl_vouchers')) {
            return;
        }

        Schema::table('gl_vouchers', function (Blueprint $table) {
            $table->dropUnique('uk_gl_vouchers_source');
        });

        Schema::table('gl_vouchers', function (Blueprint $table) {
            foreach (['source_no', 'source_id', 'source_type'] as $column) {
                if (Schema::hasColumn('gl_vouchers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};