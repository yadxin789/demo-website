<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EC 协同页与 PM 逐字对齐所需的数据表：
 * - 全员聊天室（群聊 + 私聊 + 每人清空位点），结构与 pm 的 lobby_chat_* 完全一致；
 * - AI 智能助手多会话（会话 / 消息 / 附件），结构与 pm 的 ai_* 对齐。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        $schema = Schema::connection('ec');

        if (! $schema->hasTable('lobby_chat_rooms')) {
            $schema->create('lobby_chat_rooms', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('room_type', 30)->default('lobby_all');
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('lobby_chat_messages')) {
            $schema->create('lobby_chat_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('room_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('user_name', 80)->nullable();
                $table->text('body');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! $schema->hasTable('lobby_chat_clear_states')) {
            $schema->create('lobby_chat_clear_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('room_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('last_cleared_message_id')->default(0);
                $table->timestamps();
                $table->unique(['room_id', 'user_id']);
            });
        }

        if (! $schema->hasTable('ai_conversations')) {
            $schema->create('ai_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 200)->nullable();
                $table->string('skill_slug', 100)->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->unsignedInteger('message_count')->default(0);
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! $schema->hasTable('ai_messages')) {
            $schema->create('ai_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index();
                $table->string('role', 20)->default('user');
                $table->longText('content')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('ai_attachments')) {
            $schema->create('ai_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index();
                $table->unsignedBigInteger('message_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('type', 20)->default('file');
                $table->string('original_name');
                $table->string('path');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->boolean('text_extracted')->default(false);
                $table->longText('extracted_text')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('ec');
        foreach (['ai_attachments', 'ai_messages', 'ai_conversations', 'lobby_chat_clear_states', 'lobby_chat_messages', 'lobby_chat_rooms'] as $t) {
            $schema->dropIfExists($t);
        }
    }
};
