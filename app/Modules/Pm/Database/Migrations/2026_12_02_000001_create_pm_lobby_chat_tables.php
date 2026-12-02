<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PM 全员聊天室（2026-12-02）：不依赖具体项目的群聊/私聊。
 *
 * 原有项目内消息（project_messages）保持不变；本组表只服务「研发大厅」。
 */
return new class extends Migration
{
    protected $connection = 'pm';

    public function up(): void
    {
        Schema::connection('pm')->create('lobby_chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('room_type', 30)->default('lobby_all'); // lobby_all | lobby_private
            $table->timestamps();
        });

        Schema::connection('pm')->create('lobby_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('user_name', 80)->nullable();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        Schema::connection('pm')->create('lobby_chat_clear_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('last_cleared_message_id')->default(0);
            $table->timestamps();
            $table->unique(['room_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['lobby_chat_clear_states', 'lobby_chat_messages', 'lobby_chat_rooms'] as $t) {
            Schema::connection('pm')->dropIfExists($t);
        }
    }
};
