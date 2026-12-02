<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shop 企业微信（2026-12-02）：自建应用配置 + 成员绑定。
 *
 * 与「微信/支付宝支付接入」无关，只用于消息通知与预警触达。
 */
return new class extends Migration
{
    protected $connection = 'shop';

    public function up(): void
    {
        Schema::connection('shop')->create('wecom_configs', function (Blueprint $table) {
            $table->id();
            $table->string('corp_id', 80)->nullable();
            $table->string('agent_id', 40)->nullable();
            $table->text('secret')->nullable();
            $table->string('callback_token', 80)->nullable();
            $table->string('aes_key', 120)->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });

        Schema::connection('shop')->create('wecom_bindings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('wecom_userid', 120);
            $table->timestamp('bound_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('shop')->dropIfExists('wecom_bindings');
        Schema::connection('shop')->dropIfExists('wecom_configs');
    }
};
