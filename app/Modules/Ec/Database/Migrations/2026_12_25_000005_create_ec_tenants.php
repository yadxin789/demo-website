<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P2 多租户（演示级）：库内 tenant_id 数据范围，不跨库。
 * 历史演示数据归属默认租户 1；新业务记录在查询层按当前租户过滤（生产级强隔离列入后续）。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        Schema::connection('ec')->create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('contact', 120)->nullable();
            $table->string('plan', 32)->default('standard');
            $table->string('status', 16)->default('active');
            $table->string('remark', 255)->nullable();
            $table->timestamps();
        });

        $tables = ['users', 'shops', 'products', 'product_skus', 'platform_orders', 'customers'];
        foreach ($tables as $table) {
            Schema::connection('ec')->table($table, function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
            });
        }
    }

    public function down(): void
    {
        $tables = ['users', 'shops', 'products', 'product_skus', 'platform_orders', 'customers'];
        foreach ($tables as $table) {
            Schema::connection('ec')->table($table, function (Blueprint $table) {
                $table->dropColumn('tenant_id');
            });
        }
        Schema::connection('ec')->dropIfExists('tenants');
    }
};
