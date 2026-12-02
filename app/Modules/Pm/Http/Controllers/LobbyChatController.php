<?php

declare(strict_types=1);

namespace App\Modules\Pm\Http\Controllers;

use App\Modules\Pm\Models\LobbyChatClearState;
use App\Modules\Pm\Models\LobbyChatMessage;
use App\Modules\Pm\Models\LobbyChatRoom;
use App\Modules\Pm\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PM 全员聊天室（2026-12-02）：研发大厅群聊 + 成员私聊。
 *
 * 与项目内消息（project_messages）相互独立：这里不归属任何项目。
 */
class LobbyChatController extends Controller
{
    private const ALL_ROOM = '研发大厅';

    public function index(): View
    {
        $me = (int) auth()->id();
        $all = $this->allRoom();

        $rooms = LobbyChatRoom::query()->orderBy('id')->get();
        $privateRooms = $rooms->filter(fn ($r) => $this->isPrivate($r) && $this->inRoom($r, $me));

        $members = User::query()->whereKeyNot($me)->orderBy('id')->get(['id', 'name']);

        return view('pm::lobby-chat.index', [
            'allRoom' => $all,
            'privateRooms' => $privateRooms,
            'members' => $members,
            'peerNames' => $this->peerNames($privateRooms, $me),
        ]);
    }

    public function show(Request $request): View|RedirectResponse
    {
        $me = (int) auth()->id();
        $roomId = (int) $request->query('room', 0);
        $withUser = (int) $request->query('with', 0);

        if ($withUser > 0 && $withUser !== $me) {
            $room = $this->privateRoom($me, $withUser);
        } elseif ($roomId > 0) {
            $room = LobbyChatRoom::query()->findOrFail($roomId);
            if ($this->isPrivate($room) && ! $this->inRoom($room, $me)) {
                abort(403);
            }
        } else {
            $room = $this->allRoom();
        }

        $cleared = (int) (LobbyChatClearState::query()
            ->where('room_id', $room->id)->where('user_id', $me)
            ->value('last_cleared_message_id') ?? 0);

        $messages = LobbyChatMessage::query()
            ->where('room_id', $room->id)
            ->where('id', '>', $cleared)
            ->orderBy('id')
            ->limit(200)
            ->get();

        return view('pm::lobby-chat.show', [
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

        $room = LobbyChatRoom::query()->findOrFail((int) $data['room_id']);
        $me = auth()->user();

        if ($this->isPrivate($room) && ! $this->inRoom($room, (int) $me->id)) {
            abort(403);
        }

        LobbyChatMessage::query()->create([
            'room_id' => $room->id,
            'user_id' => (int) $me->id,
            'user_name' => $me->name,
            'body' => trim($data['body']),
            'created_at' => now(),
        ]);

        return redirect()->route('pm.lobby-chat.show', ['room' => $room->id])->with('success', '已发送。');
    }

    public function clear(Request $request): RedirectResponse
    {
        $room = LobbyChatRoom::query()->findOrFail((int) $request->input('room_id'));
        $me = (int) auth()->id();

        if ($this->isPrivate($room) && ! $this->inRoom($room, $me)) {
            abort(403);
        }

        $last = (int) LobbyChatMessage::query()->where('room_id', $room->id)->max('id');

        LobbyChatClearState::query()->updateOrCreate(
            ['room_id' => $room->id, 'user_id' => $me],
            ['last_cleared_message_id' => $last]
        );

        return redirect()->route('pm.lobby-chat.show', ['room' => $room->id])
            ->with('success', '已清空我看到的记录（不影响其他人）。');
    }

    private function allRoom(): LobbyChatRoom
    {
        return LobbyChatRoom::query()->firstOrCreate(
            ['room_type' => 'lobby_all'],
            ['name' => self::ALL_ROOM]
        );
    }

    private function privateRoom(int $me, int $peer): LobbyChatRoom
    {
        $low = min($me, $peer);
        $high = max($me, $peer);

        return LobbyChatRoom::query()->firstOrCreate(
            ['name' => "私聊:{$low}:{$high}"],
            ['room_type' => 'lobby_private']
        );
    }

    private function isPrivate(LobbyChatRoom $room): bool
    {
        return $room->room_type === 'lobby_private';
    }

    private function inRoom(LobbyChatRoom $room, int $me): bool
    {
        if (! preg_match('/^私聊:(\d+):(\d+)$/', (string) $room->name, $m)) {
            return false;
        }

        return in_array($me, [(int) $m[1], (int) $m[2]], true);
    }

    private function peerId(LobbyChatRoom $room, int $me): ?int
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

    private function titleFor(LobbyChatRoom $room, int $me): string
    {
        $peer = $this->peerId($room, $me);
        if ($peer !== null) {
            return '私聊 · ' . ((string) User::query()->whereKey($peer)->value('name') ?: ('成员#' . $peer));
        }

        return (string) $room->name;
    }
}
