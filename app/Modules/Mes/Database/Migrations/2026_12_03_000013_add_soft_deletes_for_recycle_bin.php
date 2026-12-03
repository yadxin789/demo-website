<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 后台运维续批：主数据软删除字段。
 *
 * BOM / BOM 行、工艺路线 / 工序、SOP、人员持证改为软删除，
 * 删除后进入回收站，可恢复；彻底删除由后台二次确认。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        foreach (['boms', 'bom_lines', 'routings', 'routing_operations', 'sop_documents', 'user_skills'] as $table) {
            Schema::connection('mes')->table($table, function (Blueprint $blueprint) {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (['boms', 'bom_lines', 'routings', 'routing_operations', 'sop_documents', 'user_skills'] as $table) {
            Schema::connection('mes')->table($table, function (Blueprint $blueprint) {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
