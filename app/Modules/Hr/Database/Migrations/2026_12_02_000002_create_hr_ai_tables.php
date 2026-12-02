<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR AI 表（2026-12-02）：服务商配置、会话、消息。
 *
 * api_key 列按 encrypted 存（模型层 cast），页面不回显明文。
 */
return new class extends Migration
{
    protected $connection = 'hr';

    public function up(): void
    {
        Schema::connection('hr')->create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('provider_code', 40)->unique();
            $table->string('api_base', 200)->default('https://api.deepseek.com/v1');
            $table->string('model', 80)->default('deepseek-chat');
            $table->text('api_key')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::connection('hr')->create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('title', 120)->default('新的会话');
            $table->timestamps();
        });

        Schema::connection('hr')->create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id')->index();
            $table->string('role', 16);              // user | assistant
            $table->text('content')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('hr')->dropIfExists('ai_messages');
        Schema::connection('hr')->dropIfExists('ai_conversations');
        Schema::connection('hr')->dropIfExists('ai_providers');
    }
};
