<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| 定时任务（由系统 cron 每分钟触发 `php artisan schedule:run`）
|--------------------------------------------------------------------------
| 安装：deploy/install-openeuler.sh 写入 /etc/cron.d/demo-website；
| 手工验证：php artisan schedule:list
|
| 顺序刻意错开：备份最早（数据量最小影响）、演示复位其次（夜间归零）、
| 库存报警放在上班后（当天就能看到缺料）、存储守卫每小时巡检水位。
*/

// 数据库备份：每天 02:30，保留 14 天
Schedule::command('backup:database --keep=14 --verify')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('备份六个演示库与门户库');

// 演示数据复位：每天 03:10
Schedule::command('demo:reset --force')
    ->dailyAt('03:10')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('演示库回滚到基线快照');

// 库存报警：工作日 08:30
Schedule::command('stock:alert')
    ->weekdays()
    ->dailyAt('08:30')
    ->withoutOverlapping()
    ->description('扫描 ERP/MES 库存并生成报警报告');

// 磁盘水位守卫：每小时第 5 分钟
Schedule::command('storage:guard')
    ->hourlyAt(5)
    ->withoutOverlapping()
    ->description('磁盘防爆满：清理超期日志与历史备份');

// 队列失败任务清理：每周一 04:20
Schedule::command('queue:prune-failed --hours=168')
    ->weeklyOn(1, '04:20')
    ->description('清理一周前的失败队列任务');

// 演示账号角色巡检：每周一 09:20
Schedule::command('demo:role:audit')
    ->weeklyOn(1, '09:20')
    ->description('巡检演示账号角色绑定');