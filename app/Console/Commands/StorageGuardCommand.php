<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * 磁盘防爆满（存储守卫）。
 *
 * 演示站跑在 SQLite 上，磁盘写满的直接后果是"数据库变只读、登录都失败"，很难第一时间定位。
 * 本命令按水位分级处置：
 *
 *   低于 warn  水位：什么都不做，只报数
 *   ≥ warn     ：清理可再生的垃圾 —— 超期日志、历史备份（保留最近 N 份）、demo:reset 备份、
 *                导出临时文件、编译视图/缓存
 *   ≥ critical ：在上一步基础上，把超大日志截断到尾部 5MB（保内容又不占空间）
 *
 * 用法：
 *   php artisan storage:guard
 *   php artisan storage:guard --warn=80 --critical=90
 *   php artisan storage:guard --dry-run
 */
class StorageGuardCommand extends Command
{
    protected $signature = 'storage:guard
        {--warn=85 : 已用百分比达到该值开始清理}
        {--critical=92 : 已用百分比达到该值做激进清理}
        {--log-days=14 : 日志保留天数}
        {--backups=7 : 备份目录保留份数（storage/app/backups 下最近 N 个时间戳目录）}
        {--dry-run : 只统计不删除}';

    protected $description = '磁盘水位守卫：清理超期日志/备份/缓存并给出告警';

    public function handle(): int
    {
        $path = base_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if ($total === false || $free === false || $total <= 0) {
            $this->error('无法读取磁盘容量信息');

            return self::FAILURE;
        }

        $usedPercent = round(($total - $free) / $total * 100, 1);
        $warn = (float) $this->option('warn');
        $critical = (float) $this->option('critical');
        $dryRun = (bool) $this->option('dry-run');

        $this->info(sprintf(
            '磁盘：已用 %s / %s（%.1f%%），可用 %s',
            $this->human($total - $free), $this->human($total), $usedPercent, $this->human($free)
        ));

        if ($usedPercent < $warn) {
            $this->line(sprintf('水位正常（阈值 %.0f%%），未做清理。', $warn));

            return self::SUCCESS;
        }

        $this->warn(sprintf('水位告警：%.1f%% ≥ %.0f%%，开始清理%s', $usedPercent, $warn, $dryRun ? '（dry-run，不删除）' : ''));

        $freed = 0;
        $freed += $this->pruneLogs((int) $this->option('log-days'), $dryRun);
        $freed += $this->pruneBackups((int) $this->option('backups'), $dryRun);
        $freed += $this->pruneDemoResetBackups($dryRun);
        $freed += $this->pruneExports($dryRun);

        if ($usedPercent >= $critical) {
            $this->error(sprintf('水位危急：%.1f%% ≥ %.0f%%，截断超大日志并清空编译缓存', $usedPercent, $critical));
            $freed += $this->trimHugeLogs($dryRun);
            $freed += $this->clearCompiled($dryRun);
        }

        $afterFree = @disk_free_space($path);
        $afterPercent = $afterFree === false ? $usedPercent : round(($total - $afterFree) / $total * 100, 1);

        Log::warning('[storage:guard] 磁盘清理', [
            'before_percent' => $usedPercent,
            'after_percent' => $afterPercent,
            'freed_bytes' => $freed,
            'dry_run' => $dryRun,
        ]);

        $this->newLine();
        $this->info(sprintf(
            '清理完成：释放约 %s，当前已用 %.1f%%（清理前 %.1f%%）',
            $this->human($freed), $afterPercent, $usedPercent
        ));

        return self::SUCCESS;
    }

    /** 超期日志 */
    private function pruneLogs(int $days, bool $dryRun): int
    {
        $deadline = time() - $days * 86400;
        $freed = 0;

        foreach (glob(storage_path('logs') . '/*.log') ?: [] as $file) {
            if (filemtime($file) >= $deadline) {
                continue;
            }
            $size = (int) filesize($file);
            if (! $dryRun) {
                @unlink($file);
            }
            $freed += $size;
            $this->line(sprintf('  · 删除超期日志 %s（%s）', basename($file), $this->human($size)));
        }

        return $freed;
    }

    /** 历史数据库备份：只留最近 N 份 */
    private function pruneBackups(int $keep, bool $dryRun): int
    {
        $root = storage_path('app/backups');
        if (! is_dir($root)) {
            return 0;
        }

        $dirs = glob($root . '/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);

        $freed = 0;
        foreach (array_slice($dirs, 0, max(0, count($dirs) - $keep)) as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                $size = (int) filesize($file);
                if (! $dryRun) {
                    @unlink($file);
                }
                $freed += $size;
            }
            if (! $dryRun) {
                @rmdir($dir);
            }
            $this->line(sprintf('  · 删除旧备份 %s', basename($dir)));
        }

        return $freed;
    }

    /** demo:reset 自动备份：只留最近 2 份 */
    private function pruneDemoResetBackups(bool $dryRun): int
    {
        $root = storage_path('app/demo-reset-backup');
        if (! is_dir($root)) {
            return 0;
        }

        $dirs = glob($root . '/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);

        $freed = 0;
        foreach (array_slice($dirs, 0, max(0, count($dirs) - 2)) as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                $size = (int) filesize($file);
                if (! $dryRun) {
                    @unlink($file);
                }
                $freed += $size;
            }
            if (! $dryRun) {
                @rmdir($dir);
            }
            $this->line(sprintf('  · 删除旧复位备份 %s', basename($dir)));
        }

        return $freed;
    }

    /** 导出临时文件（3 天以上） */
    private function pruneExports(bool $dryRun): int
    {
        $deadline = time() - 3 * 86400;
        $freed = 0;

        foreach (['app/exports', 'app/tmp', 'app/stock-alert'] as $relative) {
            $dir = storage_path($relative);
            if (! is_dir($dir)) {
                continue;
            }

            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_dir($file) || filemtime($file) >= $deadline) {
                    continue;
                }
                $size = (int) filesize($file);
                if (! $dryRun) {
                    @unlink($file);
                }
                $freed += $size;
            }
        }

        return $freed;
    }

    /** 超大日志截断到尾部 5MB */
    private function trimHugeLogs(bool $dryRun): int
    {
        $limit = 20 * 1024 * 1024;
        $tail = 5 * 1024 * 1024;
        $freed = 0;

        foreach (glob(storage_path('logs') . '/*.log') ?: [] as $file) {
            $size = (int) filesize($file);
            if ($size <= $limit) {
                continue;
            }

            $freed += $size - $tail;
            if ($dryRun) {
                $this->line(sprintf('  · [dry-run] 截断 %s（%s → %s）', basename($file), $this->human($size), $this->human($tail)));

                continue;
            }

            $content = (string) @file_get_contents($file, false, null, max(0, $size - $tail));
            @file_put_contents($file, "[storage:guard] 日志已截断于 " . now()->toDateTimeString() . "\n" . $content);
            $this->line(sprintf('  · 截断 %s（%s → %s）', basename($file), $this->human($size), $this->human($tail)));
        }

        return $freed;
    }

    /** 清编译缓存与过期 session */
    private function clearCompiled(bool $dryRun): int
    {
        $freed = 0;

        foreach (['framework/views', 'framework/cache/data', 'framework/sessions'] as $relative) {
            $dir = storage_path($relative);
            if (! is_dir($dir)) {
                continue;
            }

            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_dir($file)) {
                    continue;
                }
                $size = (int) filesize($file);
                if (! $dryRun) {
                    @unlink($file);
                }
                $freed += $size;
            }
        }

        return $freed;
    }

    private function human(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $v = (float) $bytes;

        while ($v >= 1024 && $i < 4) {
            $v /= 1024;
            $i++;
        }

        return sprintf('%.1f %s', $v, $units[$i]);
    }
}