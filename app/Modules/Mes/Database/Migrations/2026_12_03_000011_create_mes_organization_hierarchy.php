<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES P1-05：工厂 → 车间 → 产线 三级组织，并把工作中心、工单挂到组织。
 *
 * 只建本产品自己的表，不碰 ERP / HR 库（HC-11）。
 * 工作中心保留原 `workshop` 文本字段用于兼容旧页面，新层级以 id 为准。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        if (! Schema::connection('mes')->hasTable('factories')) {
            Schema::connection('mes')->create('factories', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('name', 120);
                $table->string('address', 200)->nullable();
                $table->string('manager', 80)->nullable();
                $table->string('status', 16)->default('active'); // active / disabled
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::connection('mes')->hasTable('workshops')) {
            Schema::connection('mes')->create('workshops', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('factory_id');
                $table->string('code', 32)->unique();
                $table->string('name', 120);
                $table->string('manager', 80)->nullable();
                $table->string('status', 16)->default('active');
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['factory_id', 'sort']);
            });
        }

        if (! Schema::connection('mes')->hasTable('production_lines')) {
            Schema::connection('mes')->create('production_lines', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('workshop_id');
                $table->string('code', 32)->unique();
                $table->string('name', 120);
                $table->unsignedInteger('capacity')->nullable();
                $table->string('status', 16)->default('active');
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['workshop_id', 'sort']);
            });
        }

        Schema::connection('mes')->table('work_centers', function (Blueprint $table): void {
            if (! Schema::connection('mes')->hasColumn('work_centers', 'factory_id')) {
                $table->unsignedBigInteger('factory_id')->nullable()->after('workshop');
                $table->index('factory_id');
            }
            if (! Schema::connection('mes')->hasColumn('work_centers', 'workshop_id')) {
                $table->unsignedBigInteger('workshop_id')->nullable()->after('factory_id');
                $table->index('workshop_id');
            }
            if (! Schema::connection('mes')->hasColumn('work_centers', 'line_id')) {
                $table->unsignedBigInteger('line_id')->nullable()->after('workshop_id');
                $table->index('line_id');
            }
        });

        Schema::connection('mes')->table('work_orders', function (Blueprint $table): void {
            if (! Schema::connection('mes')->hasColumn('work_orders', 'factory_id')) {
                $table->unsignedBigInteger('factory_id')->nullable()->after('routing_id');
                $table->index('factory_id');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('work_orders', function (Blueprint $table): void {
            if (Schema::connection('mes')->hasColumn('work_orders', 'factory_id')) {
                $table->dropColumn('factory_id');
            }
        });

        Schema::connection('mes')->table('work_centers', function (Blueprint $table): void {
            foreach (['line_id', 'workshop_id', 'factory_id'] as $column) {
                if (Schema::connection('mes')->hasColumn('work_centers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::connection('mes')->dropIfExists('production_lines');
        Schema::connection('mes')->dropIfExists('workshops');
        Schema::connection('mes')->dropIfExists('factories');
    }
};
