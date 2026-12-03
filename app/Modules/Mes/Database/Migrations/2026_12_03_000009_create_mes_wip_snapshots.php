<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 在制品（WIP）台账快照（P1-03，2026-12-03）。
 *
 * 实时 WIP 由 WorkOrderOperation 的完成数推导，不额外落明细表；
 * 本表只存每日汇总快照，用于看 7 日趋势与周转变化。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('wip_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('snapshot_date')->unique();
            $table->integer('wip_qty')->default(0);
            $table->integer('ops_count')->default(0);
            $table->integer('orders_count')->default(0);
            $table->integer('overdue_ops')->default(0);
            $table->decimal('avg_dwell_hours', 8, 1)->default(0);
            $table->string('source', 16)->default('manual');   // manual / demo
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('wip_snapshots');
    }
};
