<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MES 通用能力（2026-12-02）：聊天室、AI 助手、企业微信。
 *
 * 全部落在 mes.sqlite，不引用其它产品的表。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        // 聊天室（群聊 + 系统私聊）
        Schema::connection('mes')->create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('room_type', 30)->default('system_all'); // system_all | system_private
            $table->timestamps();
        });

        Schema::connection('mes')->create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('user_name', 80)->nullable();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        Schema::connection('mes')->create('chat_clear_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('last_cleared_message_id')->default(0);
            $table->timestamps();
            $table->unique(['room_id', 'user_id']);
        });

        // AI 助手
        Schema::connection('mes')->create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('provider_code', 40)->unique();
            $table->string('api_base', 200)->default('https://api.deepseek.com/v1');
            $table->string('model', 80)->default('deepseek-chat');
            $table->text('api_key')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::connection('mes')->create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('title', 120)->default('新的会话');
            $table->timestamps();
        });

        Schema::connection('mes')->create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id')->index();
            $table->string('role', 16);
            $table->text('content')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // 企业微信
        Schema::connection('mes')->create('wecom_configs', function (Blueprint $table) {
            $table->id();
            $table->string('corp_id', 80)->nullable();
            $table->string('agent_id', 40)->nullable();
            $table->text('secret')->nullable();
            $table->string('callback_token', 80)->nullable();
            $table->string('aes_key', 120)->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });

        Schema::connection('mes')->create('wecom_bindings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('wecom_userid', 120);
            $table->timestamp('bound_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'wecom_bindings', 'wecom_configs',
            'ai_messages', 'ai_conversations', 'ai_providers',
            'chat_clear_states', 'chat_messages', 'chat_rooms',
        ] as $table) {
            Schema::connection('mes')->dropIfExists($table);
        }
    }
};
