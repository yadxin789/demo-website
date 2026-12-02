<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\Office\ChatClearState;
use App\Modules\Mes\Models\Office\ChatMessage;
use App\Modules\Mes\Models\Office\ChatRoom;
use App\Modules\Mes\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * MES 协同：消息通知（收件箱） + 聊天室（群聊/私聊）。2026-12-02 新增。
 *
 * 通知复用 mes 库既有 notifications 表（Laravel 标准结构），聊天为 mes 独有 chat_* 表。
 */
class OfficeController extends Controller
{
    private const ALL_ROOM_NAME = '全员频道';

    /* ==================== 消息通知 ==================== */

    public function notifications(): View
    {
        $me = (int) auth('mes')->id();

        $rows = DB::connection('mes')->table('notifications')
            ->where('notifiable_id', $me)
            ->orderByDesc('created_at')
            ->limit(80)
            ->get()
            ->map(function ($row) {
                $data = json_decode((string) $row->data, true) ?: [];

                return (object) [
                    'id' => (string) $row->id,
                    'title' => $data['title'] ?? ($data['message'] ?? '通知'),
                    'body' => $data['body'] ?? ($data['message'] ?? ''),
                    'level' => $data['level'] ?? 'info',
                    'from' => $data['from'] ?? '系统',
                    'read' => $row->read_at !== null,
                    'at' => $row->created_at,
                ];
            });

        return view('mes::office.notifications', [
            'rows' => $rows,
            'unread' => $rows->where('read', false)->count(),
            'isAdmin' => (bool) auth('mes')->user()?->hasRole('admin'),
            'members' => auth('mes')->user()?->hasRole('admin')
                ? User::query()->orderBy('id')->get(['id', 'name'])
                : collect(),
        ]);
    }

    public function notificationRead(string $id): RedirectResponse
    {
        DB::connection('mes')->table('notifications')
            ->where('id', $id)
            ->where('notifiable_id', (int) auth('mes')->id())
            ->update(['read_at' => now()]);

        return back()->with('status', '已标记为已读。');
    }

    public function notificationsReadAll(): RedirectResponse
    {
        DB::connection('mes')->table('notifications')
            ->where('notifiable_id', (int) auth('mes')->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', '全部通知已标记为已读。');
    }

    /** 管理员向指定成员（或全员）发站内通知。 */
    public function notifySend(Request $request): RedirectResponse
    {
        $me = auth('mes')->user();
        abort_unless($me?->hasRole('admin'), 403, '仅管理员可发通知。');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['nullable', 'string', 'max:500'],
            'level' => ['nullable', 'in:info,success,warning,danger'],
            'targets' => ['nullable', 'array'],
            'targets.*' => ['integer'],
        ], [], ['title' => '标题', 'body' => '正文', 'level' => '级别', 'targets' => '接收人']);

        $targetIds = collect($data['targets'] ?? [])->map(fn ($v) => (int) $v)->filter()->unique();
        if ($targetIds->isEmpty()) {
            $targetIds = User::query()->orderBy('id')->pluck('id');
        }

        $payload = json_encode([
            'title' => $data['title'],
            'body' => $data['body'] ?? '',
            'level' => $data['level'] ?? 'info',
            'from' => $me->name,
        ], JSON_UNESCAPED_UNICODE);

        foreach ($targetIds as $uid) {
            DB::connection('mes')->table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'mes.office.notice',
                'notifiable_type' => User::class,
                'notifiable_id' => (int) $uid,
                'data' => $payload,
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('status', '通知已发送给 ' . $targetIds->count() . ' 位成员。');
    }

    /** 导航角标用：当前用户未读数。 */
    public static function unreadCount(): int
    {
        if (! auth('mes')->check()) {
            return 0;
        }

        return (int) DB::connection('mes')->table('notifications')
            ->where('notifiable_id', (int) auth('mes')->id())
            ->whereNull('read_at')
            ->count();
    }

    /* ==================== 聊天室 ==================== */

    public function chat(): View
    {
        $me = (int) auth('mes')->id();
        $this->ensureAllRoom();

        $rooms = ChatRoom::query()->orderBy('id')->get();
        $members = User::query()->whereKeyNot($me)->orderBy('id')->get(['id', 'name']);

        return view('mes::office.chat', [
            'rooms' => $rooms,
            'members' => $members,
            'unread' => self::unreadCount(),
        ]);
    }

    public function chatShow(Request $request): View|RedirectResponse
    {
        $me = (int) auth('mes')->id();
        $this->ensureAllRoom();

        $roomParam = (int) $request->query('room', 0);
        $withUser = (int) $request->query('with', 0);

        if ($withUser > 0 && $withUser !== $me) {
            $room = $this->privateRoom($me, $withUser);
        } elseif ($roomParam > 0) {
            $room = ChatRoom::query()->findOrFail($roomParam);
            if ($room->room_type === 'system_private' && ! $this->canAccessPrivate($room, $me)) {
                abort(403);
            }
        } else {
            $room = ChatRoom::query()->where('room_type', 'system_all')->first();
        }

        $cleared = ChatClearState::query()
            ->where('room_id', $room->id)
            ->where('user_id', $me)
            ->value('last_cleared_message_id') ?? 0;

        $messages = $room->messages()
            ->where('id', '>', (int) $cleared)
            ->orderBy('id')
            ->limit(200)
            ->get();

        return view('mes::office.chat-room', [
            'room' => $room,
            'messages' => $messages,
            'isPrivate' => $room->room_type === 'system_private',
            'peerName' => $this->peerName($room, $me),
        ]);
    }

    public function chatSend(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:1000'],
        ], [], ['body' => '消息内容']);

        $room = ChatRoom::query()->findOrFail((int) $data['room_id']);
        $me = auth('mes')->user();

        if ($room->room_type === 'system_private' && ! $this->canAccessPrivate($room, (int) $me->id)) {
            abort(403);
        }

        ChatMessage::query()->create([
            'room_id' => $room->id,
            'user_id' => (int) $me->id,
            'user_name' => $me->name,
            'body' => trim($data['body']),
            'created_at' => now(),
        ]);

        return redirect()->route('mes.office.chat.show', ['room' => $room->id])->with('status', '已发送。');
    }

    public function chatClear(Request $request): RedirectResponse
    {
        $room = ChatRoom::query()->findOrFail((int) $request->input('room_id'));
        $me = (int) auth('mes')->id();

        if ($room->room_type === 'system_private' && ! $this->canAccessPrivate($room, $me)) {
            abort(403);
        }

        $last = (int) ChatMessage::query()->where('room_id', $room->id)->max('id');

        ChatClearState::query()->updateOrCreate(
            ['room_id' => $room->id, 'user_id' => $me],
            ['last_cleared_message_id' => $last]
        );

        return redirect()->route('mes.office.chat.show', ['room' => $room->id])
            ->with('status', '已清空我看到的聊天记录（不影响其他人）。');
    }

    private function ensureAllRoom(): ChatRoom
    {
        return ChatRoom::query()->firstOrCreate(
            ['room_type' => 'system_all'],
            ['name' => self::ALL_ROOM_NAME]
        );
    }

    private function privateRoom(int $me, int $peer): ChatRoom
    {
        $low = min($me, $peer);
        $high = max($me, $peer);
        $name = "系统私聊:{$low}:{$high}";

        return ChatRoom::query()->firstOrCreate(
            ['name' => $name],
            ['room_type' => 'system_private']
        );
    }

    private function canAccessPrivate(ChatRoom $room, int $me): bool
    {
        if (! preg_match('/^系统私聊:(\d+):(\d+)$/', (string) $room->name, $m)) {
            return false;
        }

        return in_array($me, [(int) $m[1], (int) $m[2]], true);
    }

    private function peerName(ChatRoom $room, int $me): string
    {
        if (preg_match('/^系统私聊:(\d+):(\d+)$/', (string) $room->name, $m)) {
            $peer = (int) $m[1] === $me ? (int) $m[2] : (int) $m[1];

            return (string) User::query()->whereKey($peer)->value('name') ?: ('成员 #' . $peer);
        }

        return (string) $room->name;
    }
}
