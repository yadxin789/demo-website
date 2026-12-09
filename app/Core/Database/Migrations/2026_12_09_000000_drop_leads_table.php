<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * 移除旧版门户线索表。
 *
 * 本站改为个人设计作品展示，不提供留言、预约或访客信息收集入口；
 * 历史遗留的 leads 表只用于旧版预约表单，现统一下线并删除。
 */
return new class extends Migration
{
    public $connection = 'portal';

    public function up(): void
    {
        Schema::connection('portal')->dropIfExists('leads');
    }

    public function down(): void
    {
        // 不恢复线索表：预约/留言收集功能已按备案展示要求下线。
    }
};
