<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\System;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Services\RecycleBinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 主数据回收站：软删除记录列表、恢复、彻底删除。
 * 只允许系统管理员操作，恢复/彻底删除均写审计日志。
 */
class RecycleBinController extends Controller
{
    public function __construct(private readonly RecycleBinService $bin)
    {
    }

    public function index(): View
    {
        $this->ensureAdmin();

        return view('mes::system.admin.trash', [
            'items' => $this->bin->items(),
            'stats' => $this->bin->stats(),
            'types' => $this->bin->types(),
        ]);
    }

    public function restore(string $type, int $id): RedirectResponse
    {
        $this->ensureAdmin();
        $this->assertType($type);

        $label = $this->bin->restore($type, $id);
        AuditLog::record(AuditLog::ACTION_TRASH_RESTORE, "回收站恢复：{$label}", [
            'type' => $type, 'id' => $id,
        ]);

        return back()->with('status', "已恢复「{$label}」。");
    }

    public function forceDelete(string $type, int $id): RedirectResponse
    {
        $this->ensureAdmin();
        $this->assertType($type);

        $label = $this->bin->forceDelete($type, $id);
        AuditLog::record(AuditLog::ACTION_TRASH_FORCE_DELETE, "回收站彻底删除：{$label}", [
            'type' => $type, 'id' => $id,
        ]);

        return back()->with('status', "已彻底删除「{$label}」，不可再恢复。");
    }

    private function assertType(string $type): void
    {
        abort_unless(array_key_exists($type, $this->bin->types()), 404);
    }

    private function ensureAdmin(): void
    {
        if (! auth('mes')->user()?->hasRole('admin')) {
            abort(403, '系统页只对系统管理员开放。');
        }
    }
}
