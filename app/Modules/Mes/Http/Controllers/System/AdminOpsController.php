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
 * Sprint 1 边界：
 * - 状态字典、AI/支付配置、基础数据概览、运行监控、备份列表与下载、缓存清理为真实可用页面；
 * - 数据库还原、业务数据物理清理、回收站恢复涉及破坏性操作，本批次只展示规则与统计，不提供执行按钮；
 * - 审计日志与站内聊天需要新表和操作埋点，列入下一批。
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

        if (! copy($src, $dst)) {
            return back()->with('error', '备份创建失败，请检查 storage/app 目录写权限。');
        }

        AuditLog::record(AuditLog::ACTION_BACKUP_CREATE, "创建 MES 备份：{$name}", ['size' => filesize($dst)]);

        return back()->with('status', "备份已创建：{$name}。");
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

    // 垃圾数据统计与缓存清理（不删除业务数据）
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
        ]);
    }

    public function clearCache(): RedirectResponse
    {
        $this->ensureAdmin();

        Cache::flush();
        Artisan::call('view:clear');
        AuditLog::record(AuditLog::ACTION_CACHE_CLEAR, '清理应用缓存与编译视图', ['business_data_deleted' => false]);

        return back()->with('status', '应用缓存与编译视图已清理；业务数据未删除。');
    }

    // 回收站规则说明（业务记录物理删除恢复列入下一批）
    public function trash(): View
    {
        $this->ensureAdmin();

        return view('mes::system.admin.trash', [
            'modules' => [
                '工单 / 工序 / 报工',
                '领料单 / 完工入库单',
                '检验单 / 不良记录',
                '设备报修 / 保养单',
                'SOP 工艺文件',
            ],
        ]);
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
