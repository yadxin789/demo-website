<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * 演示数据每日复位（S23）。
 *
 * 五个演示系统各自一个 SQLite 库，复位方式是把"基线快照"整库覆盖回去：
 * 客户在演示环境新增 / 修改 / 删除的数据全部消失，账号与业务样例回到出厂状态。
 *
 * 不在复位范围：portal.sqlite。本站为个人设计展示，不保存访客留言或预约信息。
 *
 * 用法：
 *   php artisan demo:reset                 # 交互确认
 *   php artisan demo:reset --force         # 定时任务用，无确认
 *   php artisan demo:reset --only=erp,pm   # 只复位指定系统
 *   php artisan demo:reset --dry-run       # 只打印会做什么
 */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset
        {--force : 非交互执行（定时任务使用）}
        {--only= : 只复位指定系统，逗号分隔：erp,pm,shop,mes,hr,ec}
        {--dry-run : 只打印将要执行的动作，不改文件}
        {--no-backup : 不把当前库备份到 storage/app/demo-reset-backup}';

    protected $description = '把六个演示系统的库恢复到基线快照（门户库不参与复位）';

    /** 六个演示系统；portal 故意不在其中 */
    private const CODES = ['erp', 'pm', 'shop', 'mes', 'hr', 'ec'];

    public function handle(): int
    {
        $codes = self::CODES;

        if ($only = $this->option('only')) {
            $codes = array_values(array_intersect(
                self::CODES,
                array_map('trim', explode(',', (string) $only))
            ));

            if ($codes === []) {
                $this->error('--only 里没有可识别的系统，可选：' . implode(',', self::CODES));

                return self::FAILURE;
            }
        }

        $baselineDir = rtrim((string) env('DEMO_BASELINE_DIR', storage_path('app/demo-baseline')), '/');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('基线目录：' . $baselineDir);
        $this->line('复位范围：' . implode('、', $codes) . '（portal 库不在范围内）');

        // 1. 先确认基线齐全，避免复位到一半发现缺库
        $missing = [];
        foreach ($codes as $code) {
            $file = $baselineDir . DIRECTORY_SEPARATOR . $code . '.sqlite';
            if (! is_file($file) || filesize($file) === 0) {
                $missing[] = $code;
            }
        }

        if ($missing !== []) {
            $this->error('基线缺失：' . implode('、', $missing) . '，已中止（未改动任何库）');

            return self::FAILURE;
        }

        if ($dryRun) {
            foreach ($codes as $code) {
                $this->line(sprintf(
                    '[dry-run] %s: %s → %s',
                    $code,
                    $baselineDir . '/' . $code . '.sqlite',
                    (string) config("database.connections.{$code}.database")
                ));
            }
            $this->info('dry-run 结束，未改动任何文件');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('将覆盖六个演示库（客户新增/修改的数据会全部清除），继续？', false)) {
            $this->warn('已取消');

            return self::SUCCESS;
        }

        $backupDir = storage_path('app/demo-reset-backup/' . date('Ymd-His'));
        $backup = ! $this->option('no-backup');
        $failed = [];

        foreach ($codes as $code) {
            $target = (string) config("database.connections.{$code}.database");
            $baseline = $baselineDir . DIRECTORY_SEPARATOR . $code . '.sqlite';

            if (! is_file($target)) {
                $this->warn(sprintf('%s：目标库不存在，跳过（%s）', $code, $target));
                continue;
            }

            try {
                if ($backup) {
                    if (! is_dir($backupDir)) {
                        @mkdir($backupDir, 0775, true);
                    }
                    @copy($target, $backupDir . DIRECTORY_SEPARATOR . $code . '.sqlite');
                }

                // SQLite 的 -wal / -shm 若残留，覆盖主文件后会读到旧日志
                foreach (['-wal', '-shm'] as $suffix) {
                    $side = $target . $suffix;
                    if (is_file($side)) {
                        @unlink($side);
                    }
                }

                if (! @copy($baseline, $target)) {
                    throw new \RuntimeException('复制基线失败，请检查目录写权限');
                }

                @chmod($target, 0664);
                if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                    @chown($target, 'www-data');
                    @chgrp($target, 'www-data');
                }

                clearstatcache(true, $target);
                $rows = $this->quickCount($code);
                $this->info(sprintf('✔ %s 已复位%s', $code, $rows === null ? '' : '（' . $rows . ' 张表）'));
            } catch (Throwable $e) {
                $failed[] = $code . '：' . $e->getMessage();
                $this->error(sprintf('✘ %s 复位失败：%s', $code, $e->getMessage()));
            }
        }

        if ($failed !== []) {
            Log::error('[demo:reset] 部分失败', ['failed' => $failed]);

            return self::FAILURE;
        }

        // 2. 复位后清缓存：权限缓存里还留着旧库的角色/权限映射，不清会 403
        Cache::flush();
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (Throwable $e) {
            Log::warning('[demo:reset] 权限缓存清理失败：' . $e->getMessage());
        }

        // 3. 只留最近一份备份，避免磁盘被历史备份吃满
        $this->pruneBackups();

        Log::info('[demo:reset] 演示库已复位', ['codes' => $codes, 'backup' => $backup ? $backupDir : null]);
        $this->info('演示数据已复位：' . implode('、', $codes));

        return self::SUCCESS;
    }

    /** 快速数一下表数量，作为复位成功的粗校验 */
    private function quickCount(string $code): ?int
    {
        try {
            $pdo = new \PDO('sqlite:' . (string) config("database.connections.{$code}.database"));
            $n = $pdo->query("select count(*) from sqlite_master where type='table'")->fetchColumn();
            $pdo = null;

            return (int) $n;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function pruneBackups(): void
    {
        $root = storage_path('app/demo-reset-backup');
        if (! is_dir($root)) {
            return;
        }

        $dirs = glob($root . '/*', GLOB_ONLYDIR) ?: [];
        if (count($dirs) <= 2) {
            return;
        }

        sort($dirs);
        $keep = array_slice($dirs, -2);
        foreach (array_diff($dirs, $keep) as $old) {
            foreach (glob($old . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($old);
        }
    }
}
