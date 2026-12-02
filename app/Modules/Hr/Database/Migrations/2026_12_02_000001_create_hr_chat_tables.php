<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR 协同表（2026-12-02）：聊天室房间、消息、个人清空游标。
 *
 * HC-18：本产品独立库，表名不加产品前缀。
 * 与其它四个产品的聊天表零交叉：只写 hr.sqlite。
 */
return new class extends Migration
{
    protected $connection = 'hr';

    public function up(): void
    {
        Schema::connection('hr')->create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_type', 24)->index();      // system_all | system_private
            $table->string('room_name', 120)->unique();    // 全员固定名；私聊用「系统私聊:小id:大id」
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->timestamps();
        });

        Schema::connection('hr')->create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id')->index();
            $table->unsignedBigInteger('sender_id')->index();
            $table->string('msg_type', 16)->default('text');   // text | image | file
            $table->text('content')->nullable();
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::connection('hr')->create('chat_clear_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('room_id')->index();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'room_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('hr')->dropIfExists('chat_clear_states');
        Schema::connection('hr')->dropIfExists('chat_messages');
        Schema::connection('hr')->dropIfExists('chat_rooms');
    }
};
