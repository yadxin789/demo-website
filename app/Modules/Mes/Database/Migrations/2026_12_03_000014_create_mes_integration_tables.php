<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1-08 系统集成接口：API Token、幂等请求、Webhook、IoT 遥测。
 *
 * 设计口径：
 * - 对外 REST 使用 Bearer Token（库里只存 SHA-256，明文只在创建时返回一次）；
 * - 写接口支持 Idempotency-Key，重复请求返回第一次结果；
 * - Webhook 订阅按事件过滤，secret 加密存储，投递日志保留请求/响应；
 * - IoT 遥测单独落 equipment_telemetry，不改设备主状态。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('work_orders', function (Blueprint $table) {
            $table->string('source', 16)->default('mes');
            $table->string('external_ref', 64)->nullable()->unique();
        });

        Schema::connection('mes')->create('integration_api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->string('prefix', 16);
            $table->string('token_hash', 64)->unique();
            $table->text('abilities');
            $table->boolean('active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['active', 'expires_at']);
        });

        Schema::connection('mes')->create('integration_requests', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 32);
            $table->string('idempotency_key', 255);
            $table->string('key_hash', 64)->unique();
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->default(200);
            $table->text('response')->nullable();
            $table->string('client_name', 64)->nullable();
            $table->timestamps();
        });

        Schema::connection('mes')->create('integration_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->string('url', 255);
            $table->text('secret');
            $table->text('events');
            $table->boolean('active')->default(true);
            $table->string('description', 200)->nullable();
            $table->string('last_status', 16)->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedInteger('failure_count')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index('active');
        });

        Schema::connection('mes')->create('integration_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('webhook_id')->nullable();
            $table->string('event', 64);
            $table->text('payload');
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('response_body')->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['webhook_id', 'created_at']);
            $table->index(['event', 'status']);
        });

        Schema::connection('mes')->create('equipment_telemetry', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('equipment_id')->nullable();
            $table->string('equipment_code', 32);
            $table->string('metric', 32);
            $table->decimal('value', 18, 4);
            $table->string('unit', 16)->nullable();
            $table->timestamp('recorded_at');
            $table->string('source', 32)->default('iot');
            $table->text('payload')->nullable();
            $table->string('external_ref', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['equipment_code', 'metric', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('equipment_telemetry');
        Schema::connection('mes')->dropIfExists('integration_webhook_deliveries');
        Schema::connection('mes')->dropIfExists('integration_webhooks');
        Schema::connection('mes')->dropIfExists('integration_requests');
        Schema::connection('mes')->dropIfExists('integration_api_tokens');

        Schema::connection('mes')->table('work_orders', function (Blueprint $table) {
            $table->dropUnique(['external_ref']);
            $table->dropColumn(['source', 'external_ref']);
        });
    }
};
