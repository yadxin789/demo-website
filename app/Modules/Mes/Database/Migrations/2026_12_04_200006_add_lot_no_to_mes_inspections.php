<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1.5 / OQC 批次级门禁：检验单绑定成品批次号。
 *
 * 一张工单可以分批完工，每批先做 OQC；入库时必须匹配该批次的已放行 OQC。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        if (! Schema::connection('mes')->hasTable('inspections')) {
            return;
        }

        if (Schema::connection('mes')->hasColumn('inspections', 'lot_no')) {
            return;
        }

        Schema::connection('mes')->table('inspections', function (Blueprint $table): void {
            $table->string('lot_no', 64)->nullable()->after('type')->index();
        });
    }

    public function down(): void
    {
        if (Schema::connection('mes')->hasColumn('inspections', 'lot_no')) {
            Schema::connection('mes')->table('inspections', function (Blueprint $table): void {
                $table->dropColumn('lot_no');
            });
        }
    }
};
