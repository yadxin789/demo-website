<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\System;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * MES 后台运维与基础配置页面。
 *
 * - 状态字典、AI/支付配置、基础数据概览、运行监控、备份列表/创建/下载/还原、缓存清理为真实可用页面；
 * - 备份还原先校验 SQLite 完整性与核心表，再自动生成还原前安全备份；
 * - 业务历史清理按保留天数执行，必须输入确认词并写审计；
 * - 软删除回收站由 RecycleBinController 负责。
 */
class AdminOpsController extends Controller
{
    private function ensureAdmin(): void
    {
        if (! auth('mes')->user()?->hasRole('admin')) {
            abort(403, '系统页只对系统管理员开放。');
        }
    }

    // 账号状态字典
    public function statuses(): View
    {
        $this->ensureAdmin();

        $users = \App\Modules\Mes\Models\User::query()->orderBy('name')->get();

        return view('mes::system.admin.statuses', [
            'users' => $users,
            'statuses' => [
                'active' => ['启用', '可登录并访问授权页面'],
                'disabled' => ['停用', '禁止登录，账号保留可重新启用'],
            ],
        ]);
    }

    // AI 开通引导与设置
    public function aiSetup(): View
    {
        $this->ensureAdmin();

        return view('mes::system.admin.ai-setup', [
            'settings' => $this->settings(),
        ]);
    }

    public function saveAi(): RedirectResponse
    {
        $this->ensureAdmin();

        $data = request()->validate([
            'ai_enabled' => ['nullable', 'boolean'],
            'provider' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:120'],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $settings = $this->settings();
        $settings['ai'] = [
            'enabled' => (bool) ($data['ai_enabled'] ?? false),
            'provider' => trim((string) ($data['provider'] ?? '')),
            'model' => trim((string) ($data['model'] ?? '')),
            'base_url' => trim((string) ($data['base_url'] ?? '')),
            'api_key' => trim((string) ($data['api_key'] ?? '')),
            'note' => trim((string) ($data['note'] ?? '')),
        ];

        $this->saveSettings($settings);

        AuditLog::record(
            AuditLog::ACTION_AI_SETTINGS,
            '保存 AI 演示配置',
            ['provider' => $settings['ai']['provider'], 'enabled' => $settings['ai']['enabled']]
        );

        return back()->with('status', 'AI 设置已保存（演示配置，不触发外部调用）。');
    }

    // 微信/支付宝接入引导与设置
    public function paymentSetup(): View
    {
        $this->ensureAdmin();

        return view('mes::system.admin.payment-setup', [
            'settings' => $this->settings(),
        ]);
    }

    public function savePayment(): RedirectResponse
    {
        $this->ensureAdmin();

        $data = request()->validate([
            'wechat_enabled' => ['nullable', 'boolean'],
            'alipay_enabled' => ['nullable', 'boolean'],
            'wechat_mch_id' => ['nullable', 'string', 'max:120'],
            'wechat_app_id' => ['nullable', 'string', 'max:120'],
            'alipay_app_id' => ['nullable', 'string', 'max:120'],
            'payment_note' => ['nullable', 'string', 'max:255'],
        ]);

        $settings = $this->settings();
        $settings['payment'] = [
            'wechat_enabled' => (bool) ($data['wechat_enabled'] ?? false),
            'alipay_enabled' => (bool) ($data['alipay_enabled'] ?? false),
            'wechat_mch_id' => trim((string) ($data['wechat_mch_id'] ?? '')),
            'wechat_app_id' => trim((string) ($data['wechat_app_id'] ?? '')),
            'alipay_app_id' => trim((string) ($data['alipay_app_id'] ?? '')),
            'note' => trim((string) ($data['payment_note'] ?? '')),
        ];

        $this->saveSettings($settings);

        AuditLog::record(
            AuditLog::ACTION_PAYMENT_SETTINGS,
            '保存支付演示配置',
            ['wechat' => $settings['payment']['wechat_enabled'], 'alipay' => $settings['payment']['alipay_enabled']]
        );

        return back()->with('status', '支付接入参数已保存（MES 现场业务不涉及收银，仅作后台配置演示）。');
    }

    // 系统必备基础数据概览
    public function baseData(): View
    {
        $this->ensureAdmin();

        $counts = [
            '物料' => $this->count('materials'),
            'BOM' => $this->count('boms'),
            '工艺路线' => $this->count('routings'),
            '工作中心' => $this->count('work_centers'),
            '班次' => $this->count('shifts'),
            '工单' => $this->count('work_orders'),
            '设备' => $this->count('equipment'),
            '检验单' => $this->count('inspections'),
            '不良记录' => $this->count('defects'),
            '账号' => $this->count('users'),
            '岗位' => $this->count('positions'),
            '部门' => $this->count('departments'),
        ];

        return view('mes::system.admin.base-data', [
            'counts' => $counts,
        ]);
    }

    // 运行监控：定时任务 / 队列 / 缓存 / 数据库健康
    public function monitor(): View
    {
        $this->ensureAdmin();

        $failedJobs = $this->tableExists('failed_jobs')
            ? DB::connection('mes')->table('failed_jobs')->count()
            : 0;

        $tables = collect(DB::connection('mes')->select(
            "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"
        ))->count();

        $dbPath = DB::connection('mes')->getDatabaseName();
        $dbSize = is_file($dbPath) ? filesize($dbPath) : 0;

        return view('mes::system.admin.monitor', [
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => app()->version(),
            'cacheDriver' => (string) config('cache.default'),
            'sessionDriver' => (string) config('session.driver'),
            'queueConnection' => (string) config('queue.default'),
            'failedJobs' => $failedJobs,
            'tables' => $tables,
            'dbSize' => $dbSize,
            'storageWritable' => is_writable(storage_path('app')),
            'scheduledTasks' => [],
            'queueJobs' => $this->tableExists('jobs')
                ? DB::connection('mes')->table('jobs')->count()
                : 0,
        ]);
    }

    // 备份列表与创建、下载（还原暂不开放）
    public function backups(): View
    {
        $this->ensureAdmin();

        $dir = storage_path('app/backups');
        $rows = [];

        if (is_dir($dir)) {
            foreach (glob($dir.'/mes-backup-*.sqlite') ?: [] as $path) {
                $rows[] = [
                    'name' => basename($path),
                    'size' => filesize($path),
                    'created_at' => date('Y-m-d H:i:s', filemtime($path)),
                ];
            }
        }

        usort($rows, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return view('mes::system.admin.backups', [
            'backups' => $rows,
        ]);
    }

    public function backupStore(): RedirectResponse
    {
        $this->ensureAdmin();

        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $src = DB::connection('mes')->getDatabaseName();
        $name = 'mes-backup-'.date('Ymd-His').'.sqlite';
        $dst = $dir.DIRECTORY_SEPARATOR.$name;
        while (is_file($dst)) {
            sleep(1);
            $name = 'mes-backup-'.date('Ymd-His').'.sqlite';
            $dst = $dir.DIRECTORY_SEPARATOR.$name;
        }

        try {
            DB::connection('mes')->statement('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            // 非 WAL 模式忽略
        }

        if (! copy($src, $dst)) {
            return back()->with('error', '备份创建失败，请检查 storage/app 目录写权限。');
        }

        AuditLog::record(AuditLog::ACTION_BACKUP_CREATE, "创建 MES 备份：{$name}", ['size' => filesize($dst)]);

        return back()->with('status', "备份已创建：{$name}。");
    }

    public function restoreBackup(\Illuminate\Http\Request $request, string $backup): RedirectResponse
    {
        $this->ensureAdmin();

        abort_unless(preg_match('/^mes-backup-\d{8}-\d{6}\.sqlite$/', $backup) === 1, 404);

        $request->validate([
            'restore_confirm' => ['required', 'string'],
        ], [], ['restore_confirm' => '确认文件名']);

        if ($request->input('restore_confirm') !== $backup) {
            return back()->with('error', '确认文件名不一致，未执行还原。');
        }

        $path = storage_path('app/backups/'.$backup);
        abort_unless(is_file($path), 404);

        $header = (string) file_get_contents($path, false, null, 0, 16);
        if (strncmp($header, "SQLite format 3\0", 16) !== 0) {
            return back()->with('error', '该文件不是有效的 SQLite 备份，未执行还原。');
        }

        try {
            $check = new \PDO('sqlite:'.$path);
            $integrity = (string) $check->query('PRAGMA integrity_check')->fetchColumn();
            $core = (int) $check->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name IN ('users','work_orders','audit_logs')")->fetchColumn();
            $check = null;
        } catch (\Throwable $e) {
            return back()->with('error', '备份完整性检查失败：'.$e->getMessage());
        }

        if ($integrity !== 'ok' || $core < 3) {
            return back()->with('error', '备份完整性或核心表检查未通过，未执行还原。');
        }

        $dir = storage_path('app/backups');
        $safety = 'mes-backup-'.date('Ymd-His').'.sqlite';
        while (is_file($dir.DIRECTORY_SEPARATOR.$safety)) {
            sleep(1);
            $safety = 'mes-backup-'.date('Ymd-His').'.sqlite';
        }

        $dest = DB::connection('mes')->getDatabaseName();

        try {
            DB::connection('mes')->statement('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            // 非 WAL 模式忽略
        }

        if (! copy($dest, $dir.DIRECTORY_SEPARATOR.$safety)) {
            return back()->with('error', '还原前安全备份创建失败，未执行还原。');
        }

        DB::disconnect('mes');
        DB::purge('mes');

        try {
            @unlink($dest.'-wal');
            @unlink($dest.'-shm');

            if (! copy($path, $dest)) {
                throw new \RuntimeException('备份文件写入当前数据库失败');
            }

            if (function_exists('chmod')) {
                @chmod($dest, 0664);
            }

            DB::reconnect('mes');
            Artisan::call('migrate', [
                '--database' => 'mes',
                '--path' => 'app/Modules/Mes/Database/Migrations',
                '--force' => true,
            ]);
            Artisan::call('permission:cache-reset');
        } catch (\Throwable $e) {
            DB::reconnect('mes');
            AuditLog::record(AuditLog::ACTION_BACKUP_RESTORE, "还原失败：{$backup}", [
                'error' => mb_substr($e->getMessage(), 0, 180),
                'safety_backup' => $safety,
            ]);

            return back()->with('error', '还原失败：'.$e->getMessage().'；还原前安全备份为 '.$safety);
        }

        AuditLog::record(AuditLog::ACTION_BACKUP_RESTORE, "还原 MES 备份：{$backup}", [
            'safety_backup' => $safety,
            'size' => filesize($path),
        ]);

        return back()->with('status', "已还原备份 {$backup}；还原前数据库已保存为 {$safety}。");
    }

    public function backupDownload(string $backup): BinaryFileResponse
    {
        $this->ensureAdmin();

        abort_unless(preg_match('/^mes-backup-\d{8}-\d{6}\.sqlite$/', $backup) === 1, 404);

        $path = storage_path('app/backups/'.$backup);
        abort_unless(is_file($path), 404);

        AuditLog::record(AuditLog::ACTION_BACKUP_DOWNLOAD, "下载 MES 备份：{$backup}", ['size' => filesize($path)]);

        return response()->download($path, $backup);
    }

    // 垃圾数据统计、业务历史清理与缓存清理
    public function purge(): View
    {
        $this->ensureAdmin();

        $viewFiles = glob(storage_path('framework/views/*.php') ?: []) ?: [];
        $sessionCount = $this->tableExists('sessions')
            ? DB::connection('mes')->table('sessions')->count()
            : 0;

        return view('mes::system.admin.purge', [
            'compiledViews' => count($viewFiles),
            'sessions' => $sessionCount,
            'cacheDriver' => (string) config('cache.default'),
            'targets' => $this->historyTargets(),
        ]);
    }

    public function purgeHistory(\Illuminate\Http\Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $targets = $this->historyTargets();
        $data = $request->validate([
            'target' => ['required', 'string', 'in:'.implode(',', array_keys($targets))],
            'days' => ['required', 'integer', 'min:7', 'max:3650'],
            'confirm' => ['required', 'string'],
        ], [], ['target' => '清理对象', 'days' => '保留天数', 'confirm' => '确认词']);

        if ($data['confirm'] !== 'DELETE') {
            return back()->with('error', '确认词必须输入 DELETE，未执行清理。');
        }

        $config = $targets[$data['target']];
        $days = max((int) $config['min_days'], (int) $data['days']);
        $before = now()->subDays($days);

        $query = DB::connection('mes')->table($config['table']);
        if (! empty($config['where'])) {
            $config['where']($query);
        }
        if ($config['date_type'] === 'date') {
            $query->whereDate($config['column'], '<', $before->toDateString());
        } else {
            $query->where($config['column'], '<', $before);
        }

        $count = $query->delete();

        AuditLog::record(AuditLog::ACTION_HISTORY_PURGE, "清理历史数据：{$config['label']}（保留 {$days} 天，删除 {$count} 行）", [
            'target' => $data['target'], 'days' => $days, 'deleted' => $count,
        ]);

        return back()->with('status', "已清理「{$config['label']}」{$count} 行（保留最近 {$days} 天）。");
    }

    public function clearCache(): RedirectResponse
    {
        $this->ensureAdmin();

        Cache::flush();
        Artisan::call('view:clear');
        AuditLog::record(AuditLog::ACTION_CACHE_CLEAR, '清理应用缓存与编译视图', ['business_data_deleted' => false]);

        return back()->with('status', '应用缓存与编译视图已清理；业务数据未删除。');
    }

    /** @return array<string, array<string, mixed>> */
    private function historyTargets(): array
    {
        $targets = [
            'scan_events' => [
                'label' => '扫码事件', 'table' => 'scan_events', 'column' => 'created_at',
                'date_type' => 'datetime', 'min_days' => 30, 'default_days' => 30,
                'note' => '现场扫码审计流水，保留最近 30 天用于追溯。',
            ],
            'wip_snapshots' => [
                'label' => 'WIP 每日快照', 'table' => 'wip_snapshots', 'column' => 'snapshot_date',
                'date_type' => 'date', 'min_days' => 30, 'default_days' => 90,
                'note' => '在制品趋势快照，至少保留 30 天，避免趋势断档。',
            ],
            'spc_alarms' => [
                'label' => 'SPC 已处置告警', 'table' => 'spc_alarms', 'column' => 'created_at',
                'date_type' => 'datetime', 'min_days' => 30, 'default_days' => 90,
                'note' => '只清理已确认/关闭的告警，未处置告警保留。',
                'where' => fn ($query) => $query->whereIn('status', ['ack', 'closed']),
            ],
            'notifications' => [
                'label' => '已读站内通知', 'table' => 'notifications', 'column' => 'created_at',
                'date_type' => 'datetime', 'min_days' => 30, 'default_days' => 90,
                'note' => '只清理已读通知，未读通知保留。',
                'where' => fn ($query) => $query->whereNotNull('read_at'),
            ],
            'audit_logs' => [
                'label' => '后台审计日志', 'table' => 'audit_logs', 'column' => 'created_at',
                'date_type' => 'datetime', 'min_days' => 90, 'default_days' => 180,
                'note' => '操作留痕，至少保留 90 天；清理动作本身会再写一条审计。',
            ],
        ];

        foreach ($targets as $key => &$config) {
            if (! $this->tableExists($config['table'])) {
                $config['total'] = 0;
                $config['eligible'] = 0;
                continue;
            }

            $base = DB::connection('mes')->table($config['table']);
            if (! empty($config['where'])) {
                $config['where']($base);
            }
            $config['total'] = (clone $base)->count();

            $eligible = clone $base;
            $cut = now()->subDays((int) $config['default_days']);
            if ($config['date_type'] === 'date') {
                $eligible->whereDate($config['column'], '<', $cut->toDateString());
            } else {
                $eligible->where($config['column'], '<', $cut);
            }
            $config['eligible'] = $eligible->count();
        }

        return $targets;
    }

    private function count(string $table): int
    {
        if (! $this->tableExists($table)) {
            return 0;
        }

        return DB::connection('mes')->table($table)->count();
    }

    private function tableExists(string $table): bool
    {
        return collect(DB::connection('mes')->select(
            "SELECT name FROM sqlite_master WHERE type='table' AND name = ?", [$table]
        ))->isNotEmpty();
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        $path = storage_path('app/mes-settings.json');

        if (! is_file($path)) {
            return [];
        }

        return json_decode((string) file_get_contents($path), true) ?: [];
    }

    /** @param array<string, mixed> $settings */
    private function saveSettings(array $settings): void
    {
        $path = storage_path('app/mes-settings.json');
        file_put_contents($path, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
