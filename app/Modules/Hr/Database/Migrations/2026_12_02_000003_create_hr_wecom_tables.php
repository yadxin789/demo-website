<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR 企业微信（2026-12-02）：应用配置 + 成员绑定关系。
 *
 * 只保存自建应用的接入参数，不存通讯录明文；secret 走 encrypted 加密列。
 */
return new class extends Migration
{
    protected $connection = 'hr';

    public function up(): void
    {
        Schema::connection('hr')->create('wecom_configs', function (Blueprint $table) {
            $table->id();
            $table->string('corp_id', 80)->nullable();
            $table->string('agent_id', 40)->nullable();
            $table->text('secret')->nullable();
            $table->string('callback_token', 80)->nullable();
            $table->string('aes_key', 120)->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });

        Schema::connection('hr')->create('wecom_bindings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('wecom_userid', 120);
            $table->timestamp('bound_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('hr')->dropIfExists('wecom_bindings');
        Schema::connection('hr')->dropIfExists('wecom_configs');
    }
};
