<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1 / P0：审批代理。
 *
 * 演示/正式都要支持“计划员代理物控”“PE 主管代批别人发起的 ECN”。
 * 代理必须有期限、原因、审计，到期自动失效。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        if (Schema::connection('mes')->hasTable('delegations')) {
            return;
        }

        Schema::connection('mes')->create('delegations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delegator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('delegatee_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_name', 32)->index();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('status', 16)->default('active')->index(); // active / expired / revoked
            $table->timestamps();

            $table->index(['delegatee_id', 'status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('delegations');
    }
};
