<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1-09 移动报工：production_reports 增加客户端幂等键。
 *
 * 手机/平板断网时先把报工暂存在浏览器，联网后重放。
 * client_ref 由前端生成，服务端唯一索引保证「网络抖动导致的重复提交」
 * 只入账一次，不会把工序完成数加两遍。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->table('production_reports', function (Blueprint $table) {
            $table->string('client_ref', 64)->nullable()->after('remark')->unique();
        });
    }

    public function down(): void
    {
        Schema::connection('mes')->table('production_reports', function (Blueprint $table) {
            $table->dropUnique(['client_ref']);
            $table->dropColumn('client_ref');
        });
    }
};
