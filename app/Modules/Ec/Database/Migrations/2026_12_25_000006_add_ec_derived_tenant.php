<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 派生主单表补 tenant_id 生产级强隔离：
 * 审批实例 / 采购申请 / 采购单 / 到货单 / 库存单据表头 / 售后单 / 拣货任务 / 包裹 / 财务台账 / 对账 / 结算。
 * 明细行跟随主单，不单独建租户列；现有演示数据回填主租户（id=1）。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    /** @var array<int, string> */
    private const TABLES = [
        'approval_instances',
        'purchase_requests',
        'purchase_orders',
        'purchase_arrivals',
        'inventory_documents',
        'after_sales',
        'picking_tasks',
        'packages',
        'financial_transactions',
        'reconciles',
        'settlements',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::connection('ec')->table($table, function (Blueprint $blueprint) use ($table) {
                if (! Schema::connection('ec')->hasColumn($table, 'tenant_id')) {
                    $blueprint->unsignedBigInteger('tenant_id')->nullable()->default(1)->index()->after('id');
                }
            });
        }

        // 回填现有演示数据归属主租户。
        foreach (self::TABLES as $table) {
            $this->connection()->table($table)->whereNull('tenant_id')->update(['tenant_id' => 1]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::connection('ec')->table($table, function (Blueprint $blueprint) use ($table) {
                if (Schema::connection('ec')->hasColumn($table, 'tenant_id')) {
                    $blueprint->dropColumn('tenant_id');
                }
            });
        }
    }

    private function connection()
    {
        return \Illuminate\Support\Facades\DB::connection('ec');
    }
};
