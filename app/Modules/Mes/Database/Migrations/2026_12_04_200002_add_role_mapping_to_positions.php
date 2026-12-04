<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1 / P0：岗位从“只有名称”升级为“可映射 MES 角色”。
 *
 * HR 岗位与 MES 角色不是一一对应：一个岗位可映射一个默认角色，一个人可多角色。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('positions', function (Blueprint $table): void {
            if (! Schema::connection('mes')->hasColumn('positions', 'code')) {
                $table->string('code', 32)->nullable()->unique()->after('name');
            }
            if (! Schema::connection('mes')->hasColumn('positions', 'default_role')) {
                $table->string('default_role', 32)->nullable()->index()->after('code');
            }
            if (! Schema::connection('mes')->hasColumn('positions', 'mes_enabled')) {
                $table->boolean('mes_enabled')->default(false)->after('default_role');
            }
            if (! Schema::connection('mes')->hasColumn('positions', 'reports_to_position_id')) {
                $table->unsignedBigInteger('reports_to_position_id')->nullable()->after('mes_enabled');
            }
            if (! Schema::connection('mes')->hasColumn('positions', 'jd_summary')) {
                $table->text('jd_summary')->nullable()->after('reports_to_position_id');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('positions', function (Blueprint $table): void {
            foreach (['jd_summary', 'reports_to_position_id', 'mes_enabled', 'default_role', 'code'] as $column) {
                if (Schema::connection('mes')->hasColumn('positions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
