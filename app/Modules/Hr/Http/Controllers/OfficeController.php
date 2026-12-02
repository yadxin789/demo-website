<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Models\Office\ChatClearState;
use App\Modules\Hr\Models\Office\ChatMessage;
use App\Modules\Hr\Models\Office\ChatRoom;
use App\Modules\Hr\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * HR 协同（2026-12-02）：消息通知中心 + 群聊/私聊聊天室。
 *
 * 只读写 hr.sqlite；房间、消息、清空游标均为本产品自有表，
 * 不与 ERP/PM/Shop/MES 共用任何模型或数据表。
 */
class OfficeController extends Controller
{
    /* ==================== 消息通知 ==================== */

    public function notifications(): View
    {
        $me = (int) auth('hr')->id();

        $rows = DB::connection('hr')->table('notifications')
            ->where('notifiable_id', $me)
            ->orderByDesc('created_at')
            ->limit(60)
            ->get()
            ->map(function ($n) {
                $payload = json_decode((string) $n->data, true) ?: [];

                return (object) [
                    'id' => $n->id,
                    'title' => $payload['title'] ?? '通知',
                    'body' => $payload['body'] ?? '',
                    'level' => $payload['level'] ?? 'info',
                    'from' => $payload['from'] ?? '系统',
                    'read_at' => $n->read_at,
                    'created_at' => $n->created_at,
                ];
            });

        return view('hr::office.notifications', [
            'rows' => $rows,
            'unread' => $rows->whereNull('read_at')->count(),
        ]);
    }

    public function notificationRead(string $id): RedirectResponse
    {
        $me = (int) auth('hr')->id();

        DB::connection('hr')->table('notifications')
            ->where('id', $id)
            ->where('notifiable_id', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('status', '已标记为已读。');
    }

    public function notificationsReadAll(): RedirectResponse
    {
        $me = (int) auth('hr')->id();

        $n = DB::connection('hr')->table('notifications')
            ->where('notifiable_id', $me)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('status', "已把 {$n} 条通知标为已读。");
    }

    /** 顶栏角标用：当前登录成员未读通知数。 */
    public static function unreadCount(): int
    {
        $me = auth('hr')->id();
        if ($me === null) {
            return 0;
        }

        return (int) DB::connection('hr')->table('notifications')
            ->where('notifiable_id', (int) $me)
            ->whereNull('read_at')
            ->count();
    }

    /* ==================== 聊天室 ==================== */

    public function chatRooms(Request $request): View
    {
        $withId = (int) $request->query('with', 0);
        $target = null;

        if ($withId > 0 && $withId !== (int) auth('hr')->id()) {
            $target = User::query()->where('status', 'active')->find($withId);
            if ($target === null) {
                return redirect()->route('hr.office.chat')
                    ->with('error', '该成员不存在或已停用。');
            }
            $room = $this->privateRoom($target->id);
        } else {
            $room = $this->systemRoom();
        }

        $messages = $this->loadMessages($room);

        $members = User::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'role_code', 'employee_no']);

        return view('hr::office.chat', [
            'room' => $room,
            'messages' => $messages,
            'members' => $members,
            'target' => $target,
            'withId' => $withId,
            'isPrivate' => $room->room_type === 'system_private',
        ]);
    }

    public function chatShow(ChatRoom $room): View|RedirectResponse
    {
        if ($room->room_type === 'system_private' && ! $this->inRoom($room)) {
            return redirect()->route('hr.office.chat');
        }
        if ($room->room_type !== 'system_all' && $room->room_type !== 'system_private') {
            return redirect()->route('hr.office.chat');
        }

        $messages = $this->loadMessages($room);
        $members = User::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'role_code', 'employee_no']);

        $other = null;
        if ($room->room_type === 'system_private') {
            $ids = $this->privateIds($room);
            $otherId = (int) collect($ids)->first(fn ($id) => $id !== (int) auth('hr')->id());
            $other = User::query()->where('status', 'active')->find($otherId);
        }

        return view('hr::office.chat', [
            'room' => $room,
            'messages' => $messages,
            'members' => $members,
            'target' => $other,
            'withId' => $other?->id ?? 0,
            'isPrivate' => $room->room_type === 'system_private',
        ]);
    }

    public function chatSend(Request $request, ChatRoom $room): RedirectResponse
    {
        if ($room->room_type === 'system_private' && ! $this->inRoom($room)) {
            return redirect()->route('hr.office.chat');
        }

        $request->validate([
            'content' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'max:10240'],
        ], [], ['content' => '消息内容', 'file' => '附件']);

        $content = trim((string) $request->input('content', ''));
        $hasFile = $request->hasFile('file');

        if ($content === '' && ! $hasFile) {
            return back()->with('error', '消息内容不能为空。');
        }

        $payload = [
            'room_id' => $room->id,
            'sender_id' => (int) auth('hr')->id(),
            'msg_type' => 'text',
            'content' => $content,
            'created_at' => now(),
        ];

        if ($hasFile) {
            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
            $name = now()->format('YmdHis') . '_' . Str::random(8) . '.' . $ext;
            $path = $file->storeAs('hr-chat/' . $room->id, $name, 'public');

            $payload['msg_type'] = str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'file';
            $payload['file_path'] = $path;
            $payload['file_name'] = $file->getClientOriginalName();
            $payload['file_size'] = (int) $file->getSize();
        }

        ChatMessage::query()->create($payload);

        return redirect()->route('hr.office.chat.room', ['room' => $room->id])
            ->with('status', '已发送。');
    }

    /** 清空我的留言板：只写本人游标，不删真实消息。 */
    public function chatClear(ChatRoom $room): RedirectResponse
    {
        if ($room->room_type === 'system_private' && ! $this->inRoom($room)) {
            return redirect()->route('hr.office.chat');
        }

        ChatClearState::query()->updateOrCreate(
            ['user_id' => (int) auth('hr')->id(), 'room_id' => $room->id],
            ['cleared_at' => now()]
        );

        return redirect()->route('hr.office.chat.room', ['room' => $room->id])
            ->with('status', '本页留言已清空，仅影响你自己的显示。');
    }

    /* ==================== 房间与消息 ==================== */

    private function loadMessages(ChatRoom $room)
    {
        $clear = ChatClearState::query()
            ->where('user_id', (int) auth('hr')->id())
            ->where('room_id', $room->id)
            ->value('cleared_at');

        return ChatMessage::query()
            ->with('sender:id,name,role_code')
            ->where('room_id', $room->id)
            ->when($clear, fn ($q) => $q->where('created_at', '>', $clear))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();
    }

    private function systemRoom(): ChatRoom
    {
        return ChatRoom::query()->firstOrCreate(
            ['room_name' => '系统全员聊天室'],
            ['room_type' => 'system_all', 'creator_id' => (int) auth('hr')->id()]
        );
    }

    private function privateRoom(int $otherId): ChatRoom
    {
        $ids = [(int) auth('hr')->id(), $otherId];
        sort($ids);

        return ChatRoom::query()->firstOrCreate(
            ['room_name' => '系统私聊:' . $ids[0] . ':' . $ids[1]],
            ['room_type' => 'system_private', 'creator_id' => (int) auth('hr')->id()]
        );
    }

    /** @return int[] */
    private function privateIds(ChatRoom $room): array
    {
        if (! preg_match('/^系统私聊:(\d+):(\d+)$/u', (string) $room->room_name, $m)) {
            return [];
        }

        return [(int) $m[1], (int) $m[2]];
    }

    private function inRoom(ChatRoom $room): bool
    {
        return in_array((int) auth('hr')->id(), $this->privateIds($room), true);
    }
}
