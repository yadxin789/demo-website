<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1 / P0：用户主角色与数据范围。
 *
 * 背景：现有 users 只有 department_id / position_id，没有工厂/车间/产线/仓库/工位范围，
 * 组织视角只是页面下拉，不是权限边界。本迁移补上范围字段，供 DataScope 统一过滤。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('users', function (Blueprint $table): void {
            if (! Schema::connection('mes')->hasColumn('users', 'primary_role')) {
                $table->string('primary_role', 32)->nullable()->index()->after('position_id');
            }
            if (! Schema::connection('mes')->hasColumn('users', 'factory_id')) {
                $table->unsignedBigInteger('factory_id')->nullable()->index()->after('primary_role');
            }
            if (! Schema::connection('mes')->hasColumn('users', 'workshop_id')) {
                $table->unsignedBigInteger('workshop_id')->nullable()->index()->after('factory_id');
            }
            if (! Schema::connection('mes')->hasColumn('users', 'line_id')) {
                $table->unsignedBigInteger('line_id')->nullable()->index()->after('workshop_id');
            }
            if (! Schema::connection('mes')->hasColumn('users', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable()->index()->after('line_id');
            }
            if (! Schema::connection('mes')->hasColumn('users', 'station')) {
                $table->string('station', 32)->nullable()->index()->after('warehouse_id');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('users', function (Blueprint $table): void {
            foreach (['station', 'warehouse_id', 'line_id', 'workshop_id', 'factory_id', 'primary_role'] as $column) {
                if (Schema::connection('mes')->hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
