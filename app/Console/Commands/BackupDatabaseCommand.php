<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 数据库备份（SQLite 六库 + 门户库）。
 *
 * 为什么不用 cp：SQLite 在写入过程中直接复制可能拿到半页数据。
 * 这里优先用 `VACUUM INTO`（SQLite ≥3.27，本项目 8.3 自带 3.4x）在数据库内部生成一致性快照，
 * 失败才退回文件复制（并跳过 -wal/-shm 残留带来的脏读风险）。
 *
 * 备份结构：
 *   storage/app/backups/20261229-031000/{erp,pm,shop,mes,hr,ec,portal}.sqlite.gz
 *   storage/app/backups/20261229-031000/manifest.json   ← 文件大小、sha256、行数校验值
 *
 * 用法：
 *   php artisan backup:database                 # 备份到默认目录，保留 14 天
 *   php artisan backup:database --keep=30       # 保留 30 天
 *   php artisan backup:database --no-gzip       # 不压缩（便于直接挂回）
 *   php artisan backup:database --verify        # 备份后校验（能打开且表数 > 0）
 */
class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database
        {--keep=14 : 保留天数，超期备份自动清理}
        {--path= : 备份根目录（默认 storage/app/backups）}
        {--no-gzip : 不压缩}
        {--verify : 备份后做一次可打开性校验}';

    protected $description = '备份六个演示库与门户库（SQLite 一致性快照 + 元信息 + 保留策略）';

    /** 六个业态库 + 门户兼容库 */
    private const CONNECTIONS = ['erp', 'pm', 'shop', 'mes', 'hr', 'ec', 'portal'];

    public function handle(): int
    {
        $root = (string) ($this->option('path') ?: storage_path('app/backups'));
        $stamp = now()->format('Ymd-His');
        $dir = $root . '/' . $stamp;
        $gzip = ! $this->option('no-gzip');
        $keep = max(1, (int) $this->option('keep'));

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error('无法创建备份目录：' . $dir);

            return self::FAILURE;
        }

        $manifest = ['created_at' => now()->toDateTimeString(), 'host' => gethostname(), 'files' => []];
        $failed = [];
        $bytes = 0;

        foreach (self::CONNECTIONS as $connection) {
            $path = (string) config("database.connections.{$connection}.database");

            if (! is_file($path)) {
                $this->line(sprintf('· %-6s 跳过（库文件不存在）', $connection));

                continue;
            }

            $target = $dir . '/' . $connection . '.sqlite';

            try {
                $this->snapshot($connection, $path, $target);

                if ($gzip) {
                    $gz = $target . '.gz';
                    $this->gzip($target, $gz);
                    @unlink($target);
                    $target = $gz;
                }

                $size = (int) filesize($target);
                $bytes += $size;

                $entry = [
                    'connection' => $connection,
                    'file' => basename($target),
                    'size' => $size,
                    'sha256' => hash_file('sha256', $target),
                ];

                if ($this->option('verify')) {
                    $entry['tables'] = $this->countTables($target);
                    if (($entry['tables'] ?? 0) === 0) {
                        throw new \RuntimeException('备份文件无法读取表结构');
                    }
                }

                $manifest['files'][] = $entry;
                $this->info(sprintf('✔ %-6s %s', $connection, $this->human($size)));
            } catch (Throwable $e) {
                $failed[] = $connection . '：' . $e->getMessage();
                $this->error(sprintf('✘ %-6s 备份失败：%s', $connection, $e->getMessage()));
            }
        }

        @file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $removed = $this->prune($root, $keep);

        Log::info('[backup:database] 备份完成', [
            'dir' => $dir,
            'files' => count($manifest['files']),
            'bytes' => $bytes,
            'failed' => $failed,
            'pruned' => $removed,
        ]);

        $this->newLine();
        $this->info(sprintf(
            '备份完成：%s（%d 个库，%s；清理超期备份 %d 份，保留 %d 天）',
            $dir, count($manifest['files']), $this->human($bytes), $removed, $keep
        ));

        if ($failed !== []) {
            $this->error('部分库备份失败：' . implode('；', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** 用 VACUUM INTO 生成一致性快照，失败再退回复制 */
    private function snapshot(string $connection, string $source, string $target): void
    {
        @unlink($target);

        try {
            $pdo = new \PDO('sqlite:' . $source, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("VACUUM INTO " . $pdo->quote($target));
            $pdo = null;
        } catch (Throwable) {
            if (! @copy($source, $target) || filesize($target) === 0) {
                throw new \RuntimeException('快照与复制均失败（检查磁盘空间与文件权限）');
            }
        }
    }

    private function gzip(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');

        if (! $in || ! $out) {
            throw new \RuntimeException('压缩失败（无法打开文件句柄）');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }

        fclose($in);
        gzclose($out);
    }

    /** 备份文件可打开性校验：支持 .gz */
    private function countTables(string $file): int
    {
        $tmp = null;

        if (str_ends_with($file, '.gz')) {
            $tmp = tempnam(sys_get_temp_dir(), 'bkp');
            $in = gzopen($file, 'rb');
            $out = fopen($tmp, 'wb');
            while (! gzeof($in)) {
                fwrite($out, (string) gzread($in, 1 << 20));
            }
            gzclose($in);
            fclose($out);
            $file = $tmp;
        }

        try {
            $pdo = new \PDO('sqlite:' . $file);
            $n = (int) $pdo->query("select count(*) from sqlite_master where type='table'")->fetchColumn();
            $pdo = null;

            return $n;
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** 按目录名（时间戳）保留最近 N 天 */
    private function prune(string $root, int $keepDays): int
    {
        $deadline = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $stamp = basename($dir);
            $ts = \DateTime::createFromFormat('Ymd-His', $stamp);

            if (! $ts || $ts->getTimestamp() >= $deadline) {
                continue;
            }

            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
            $removed++;
        }

        return $removed;
    }

    private function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $v = (float) $bytes;

        while ($v >= 1024 && $i < 3) {
            $v /= 1024;
            $i++;
        }

        return sprintf('%.1f %s', $v, $units[$i]);
    }
}