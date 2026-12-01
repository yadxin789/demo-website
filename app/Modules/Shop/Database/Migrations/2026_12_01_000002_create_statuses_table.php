<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 通用状态字典：按分组维护账号状态、单据状态等枚举。
 * group: user（账号）/ order（单据）等；code 为状态编码，name 为展示名。
 */
return new class extends Migration
{
    protected $connection = 'shop';

    public function up(): void
    {
        Schema::create('statuses', function (Blueprint $table) {
            $table->id();
            $table->string('group', 30)->default('user');
            $table->string('code');
            $table->string('name');
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['group', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statuses');
    }
};
