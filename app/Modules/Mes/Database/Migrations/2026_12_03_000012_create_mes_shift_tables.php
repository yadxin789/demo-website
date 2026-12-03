<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES P1-06：排班表 / 交接班记录 / 交接事项。
 *
 * 排班以「产线 + 日期 + 班次」为唯一组合；交接班挂在接班排班上，
 * 一个排班只允许一张交接单，事项拆行保存，便于逐项闭环。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('shift_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('schedule_date');
            $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->string('team_name', 64)->nullable();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('planned_headcount')->default(0);
            $table->string('status', 16)->default('planned');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['schedule_date', 'production_line_id', 'shift_id'], 'shift_schedules_unique');
            $table->index(['schedule_date', 'status']);
        });

        Schema::connection('mes')->create('shift_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->unique()->constrained('shift_schedules')->cascadeOnDelete();
            $table->foreignId('outgoing_schedule_id')->nullable()->constrained('shift_schedules')->nullOnDelete();
            $table->dateTime('handover_at');
            $table->foreignId('from_leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->text('summary')->nullable();
            $table->text('issues')->nullable();
            $table->text('safety_note')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'handover_at']);
        });

        Schema::connection('mes')->create('shift_handover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('handover_id')->constrained('shift_handovers')->cascadeOnDelete();
            $table->string('category', 16)->default('production');
            $table->string('title', 128);
            $table->text('detail')->nullable();
            $table->string('severity', 16)->default('normal');
            $table->string('status', 16)->default('open');
            $table->string('owner', 64)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['handover_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['shift_handover_items', 'shift_handovers', 'shift_schedules'] as $table) {
            Schema::connection('mes')->dropIfExists($table);
        }
    }
};
