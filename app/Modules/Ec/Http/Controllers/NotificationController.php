<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public static function unreadCount(): int
    {
        $userId = auth('ec')->id();

        if (! $userId) {
            return 0;
        }

        return (int) DB::connection('ec')->table('ec_notifications')
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function index(): View
    {
        $rows = $this->db()->table('ec_notifications')
            ->where('user_id', auth('ec')->id())
            ->orderByDesc('id')
            ->paginate(10);

        return view('ec::notification.index', [
            'rows' => $rows,
            'unread' => self::unreadCount(),
        ]);
    }

    public function read(int $id): RedirectResponse
    {
        $this->db()->table('ec_notifications')
            ->where('user_id', auth('ec')->id())
            ->where('id', $id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', '消息已标记为已读');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->db()->table('ec_notifications')
            ->where('user_id', auth('ec')->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', '全部消息已读');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->db()->table('ec_notifications')
            ->where('user_id', auth('ec')->id())
            ->where('id', $id)
            ->delete();

        return back()->with('status', '消息已删除');
    }
}
