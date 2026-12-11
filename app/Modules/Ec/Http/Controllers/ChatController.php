<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\EcChatClearState;
use App\Modules\Ec\Models\EcChatMessage;
use App\Modules\Ec\Models\EcChatRoom;
use App\Modules\Ec\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * EC 全员聊天室：页面与交互完全复用 PM 的「频道页 + 会话页」结构。
 *
 * 全员群 + 成员私聊；每位成员可单独清空自己看到的记录（不影响他人）。
 */
class ChatController extends Controller
{
    private const ALL_ROOM = '全员协作群';

    public function index(): View
    {
        $me = (int) auth('ec')->id();
        $all = $this->allRoom();

        $rooms = EcChatRoom::query()->orderBy('id')->get();
        $privateRooms = $rooms->filter(fn ($r) => $this->isPrivate($r) && $this->inRoom($r, $me));

        $members = User::query()->whereKeyNot($me)->orderBy('id')->get(['id', 'name']);

        return view('ec::chat.index', [
            'allRoom' => $all,
            'privateRooms' => $privateRooms,
            'members' => $members,
            'peerNames' => $this->peerNames($privateRooms, $me),
        ]);
    }

    public function show(Request $request): View|RedirectResponse
    {
        $me = (int) auth('ec')->id();
        $roomId = (int) $request->query('room', 0);
        $withUser = (int) $request->query('with', 0);

        if ($withUser > 0 && $withUser !== $me) {
            $room = $this->privateRoom($me, $withUser);
        } elseif ($roomId > 0) {
            $room = EcChatRoom::query()->findOrFail($roomId);
            if ($this->isPrivate($room) && ! $this->inRoom($room, $me)) {
                abort(403);
            }
        } else {
            $room = $this->allRoom();
        }

        $cleared = (int) (EcChatClearState::query()
            ->where('room_id', $room->id)->where('user_id', $me)
            ->value('last_cleared_message_id') ?? 0);

        $messages = EcChatMessage::query()
            ->where('room_id', $room->id)
            ->where('id', '>', $cleared)
            ->orderBy('id')
            ->limit(200)
            ->get();

        return view('ec::chat.show', [
            'room' => $room,
            'messages' => $messages,
            'title' => $this->titleFor($room, $me),
            'isPrivate' => $this->isPrivate($room),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:1000'],
        ], [], ['body' => '消息内容']);

        $room = EcChatRoom::query()->findOrFail((int) $data['room_id']);
        $me = auth('ec')->user();

        if ($this->isPrivate($room) && ! $this->inRoom($room, (int) $me->id)) {
            abort(403);
        }

        EcChatMessage::query()->create([
            'room_id' => $room->id,
            'user_id' => (int) $me->id,
            'user_name' => $me->name,
            'body' => trim($data['body']),
            'created_at' => now(),
        ]);

        return redirect()->route('ec.chat.show', ['room' => $room->id])->with('status', '已发送。');
    }

    public function clear(Request $request): RedirectResponse
    {
        $room = EcChatRoom::query()->findOrFail((int) $request->input('room_id'));
        $me = (int) auth('ec')->id();

        if ($this->isPrivate($room) && ! $this->inRoom($room, $me)) {
            abort(403);
        }

        $last = (int) EcChatMessage::query()->where('room_id', $room->id)->max('id');

        EcChatClearState::query()->updateOrCreate(
            ['room_id' => $room->id, 'user_id' => $me],
            ['last_cleared_message_id' => $last]
        );

        return redirect()->route('ec.chat.show', ['room' => $room->id])
            ->with('status', '已清空我看到的记录（不影响其他人）。');
    }

    private function allRoom(): EcChatRoom
    {
        return EcChatRoom::query()->firstOrCreate(
            ['room_type' => 'lobby_all'],
            ['name' => self::ALL_ROOM]
        );
    }

    private function privateRoom(int $me, int $peer): EcChatRoom
    {
        $low = min($me, $peer);
        $high = max($me, $peer);

        return EcChatRoom::query()->firstOrCreate(
            ['name' => "私聊:{$low}:{$high}"],
            ['room_type' => 'lobby_private']
        );
    }

    private function isPrivate(EcChatRoom $room): bool
    {
        return $room->room_type === 'lobby_private';
    }

    private function inRoom(EcChatRoom $room, int $me): bool
    {
        if (! preg_match('/^私聊:(\d+):(\d+)$/', (string) $room->name, $m)) {
            return false;
        }

        return in_array($me, [(int) $m[1], (int) $m[2]], true);
    }

    private function peerId(EcChatRoom $room, int $me): ?int
    {
        if (! preg_match('/^私聊:(\d+):(\d+)$/', (string) $room->name, $m)) {
            return null;
        }

        return (int) $m[1] === $me ? (int) $m[2] : (int) $m[1];
    }

    private function peerNames($rooms, int $me): array
    {
        $out = [];
        foreach ($rooms as $room) {
            $peer = $this->peerId($room, $me);
            if ($peer === null) {
                continue;
            }
            $out[$room->id] = (string) User::query()->whereKey($peer)->value('name') ?: ('成员#' . $peer);
        }

        return $out;
    }

    private function titleFor(EcChatRoom $room, int $me): string
    {
        $peer = $this->peerId($room, $me);
        if ($peer !== null) {
            return '私聊 · ' . ((string) User::query()->whereKey($peer)->value('name') ?: ('成员#' . $peer));
        }

        return (string) $room->name;
    }
}
