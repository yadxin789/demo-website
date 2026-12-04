<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1 / P0：OQC 放行。
 *
 * 现有 inspections 只有 result=pass/fail，没有“谁放行、什么时候放行”的独立记录。
 * 本迁移给 OQC 增加 release_status / submitted_by / released_by / released_at。
 * 入库门禁只认 type=OQC、result=pass、release_status=released 的检验单。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('inspections', function (Blueprint $table): void {
            if (! Schema::connection('mes')->hasColumn('inspections', 'release_status')) {
                $table->string('release_status', 16)->nullable()->index()->after('result');
            }
            if (! Schema::connection('mes')->hasColumn('inspections', 'submitted_by')) {
                $table->unsignedBigInteger('submitted_by')->nullable()->after('inspector_id');
            }
            if (! Schema::connection('mes')->hasColumn('inspections', 'released_by')) {
                $table->unsignedBigInteger('released_by')->nullable()->after('submitted_by');
            }
            if (! Schema::connection('mes')->hasColumn('inspections', 'released_at')) {
                $table->timestamp('released_at')->nullable()->after('released_by');
            }
            if (! Schema::connection('mes')->hasColumn('inspections', 'release_remark')) {
                $table->string('release_remark', 255)->nullable()->after('released_at');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('inspections', function (Blueprint $table): void {
            foreach (['release_remark', 'released_at', 'released_by', 'submitted_by', 'release_status'] as $column) {
                if (Schema::connection('mes')->hasColumn('inspections', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
