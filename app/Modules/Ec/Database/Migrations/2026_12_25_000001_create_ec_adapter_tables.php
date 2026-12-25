<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 平台对接适配层数据表：账号授权、API 调用日志、Webhook 事件、令牌刷新、
 * 平台状态映射、同步任务明细。演示环境默认走本地模拟适配器，不发起外网请求。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        Schema::connection('ec')->create('platform_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->nullable()->constrained('platforms');
            $table->foreignId('shop_id')->nullable()->constrained('shops');
            $table->string('account_name', 160);
            $table->string('auth_type', 24)->default('api_token');
            $table->string('app_key_masked', 120)->nullable();
            $table->string('token_masked', 120)->nullable();
            $table->string('auth_status', 24)->default('authorized')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('platform_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->nullable()->constrained('platforms');
            $table->foreignId('shop_id')->nullable()->constrained('shops');
            $table->string('direction', 16)->default('pull')->index();
            $table->string('adapter', 64);
            $table->string('method', 120);
            $table->string('endpoint', 255)->nullable();
            $table->text('request_summary')->nullable();
            $table->text('response_summary')->nullable();
            $table->string('status', 16)->default('success')->index();
            $table->integer('http_code')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::connection('ec')->create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_id')->nullable()->constrained('platforms');
            $table->foreignId('shop_id')->nullable()->constrained('shops');
            $table->string('event_type', 80)->index();
            $table->text('payload_summary')->nullable();
            $table->string('status', 16)->default('received')->index();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->integer('retries')->default(0);
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('token_refresh_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('platform_accounts');
            $table->string('result', 16)->default('success')->index();
            $table->timestamp('previous_expires_at')->nullable();
            $table->timestamp('new_expires_at')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::connection('ec')->create('platform_status_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('platform_code', 64);
            $table->string('domain', 24);
            $table->string('platform_status', 64);
            $table->string('ec_status', 64);
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->unique(['platform_code', 'domain', 'platform_status'], 'status_map_unique');
        });

        Schema::connection('ec')->create('sync_task_logs', function (Blueprint $table) {
            $table->id();
            $table->string('task_type', 32)->index();
            $table->foreignId('platform_id')->nullable()->constrained('platforms');
            $table->foreignId('shop_id')->nullable()->constrained('shops');
            $table->string('direction', 16)->default('pull');
            $table->integer('records_count')->default(0);
            $table->string('status', 16)->default('success')->index();
            $table->text('message')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sync_task_logs', 'platform_status_mappings', 'token_refresh_logs', 'webhook_events', 'platform_api_logs', 'platform_accounts'] as $table) {
            Schema::connection('ec')->dropIfExists($table);
        }
    }
};
