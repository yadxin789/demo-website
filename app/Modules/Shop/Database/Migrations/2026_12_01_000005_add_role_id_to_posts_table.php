<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 岗位 ↔ 角色固有对应：一个岗位对应一个标准角色；选定岗位后角色随之确定。
 * 岗位名称允许与角色同名；role_id 为空表示该岗位暂不绑定标准角色（仅组织编制）。
 */
return new class extends Migration
{
    protected $connection = 'shop';

    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('code')
                ->constrained('roles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn('role_id');
        });
    }
};
