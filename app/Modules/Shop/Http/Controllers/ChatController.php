<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Models\ChatMessage;
use App\Modules\Shop\Models\ChatRoom;
use App\Modules\Shop\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 站内聊天：群聊与私聊。全员共享功能，不归属任何业务岗位。
 */
class ChatController extends Controller
{
    /**
     * 会话列表：当前用户加入的房间，附带最后一条消息与未读数。
     */
    public function index(Request $request): View
    {
        $rooms = ChatRoom::whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))
            ->with(['creator'])
            ->orderByDesc('last_message_at')
            ->get();

        $users = User::where('id', '!=', $request->user()->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        return view('shop::chat.index', compact('rooms', 'users'));
    }

    public function show(Request $request, ChatRoom $room): View
    {
        $this->authorizeMember($request, $room);

        $room->users()->updateExistingPivot($request->user()->id, ['read_at' => now()]);

        $messages = $room->messages()->with('sender')->limit(50)->get()->reverse()->values();

        return view('shop::chat.show', compact('room', 'messages'));
    }

    public function storeMessage(Request $request, ChatRoom $room): RedirectResponse
    {
        $this->authorizeMember($request, $room);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ], [], ['body' => '消息内容']);

        ChatMessage::create([
            'room_id' => $room->id,
            'sender_id' => $request->user()->id,
            'body' => $data['body'],
            'created_at' => now(),
        ]);

        $room->update(['last_message_at' => now()]);

        return redirect()->route('shop.chat.show', $room)->with('status', '消息已发送');
    }

    /**
     * 发起私聊：两人之间已有私聊会话则直接进入。
     */
    public function storeDirect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $target = User::findOrFail($data['target_user_id']);

        $room = ChatRoom::where('type', ChatRoom::TYPE_DIRECT)
            ->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))
            ->whereHas('users', fn ($query) => $query->where('users.id', $target->id))
            ->first();

        if (! $room) {
            $room = ChatRoom::create([
                'type' => ChatRoom::TYPE_DIRECT,
                'name' => null,
                'created_by' => $request->user()->id,
            ]);
            $room->users()->attach([$request->user()->id, $target->id]);
        }

        return redirect()->route('shop.chat.show', $room);
    }

    /**
     * 新建群聊。
     */
    public function storeGroup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $room = ChatRoom::create([
            'type' => ChatRoom::TYPE_GROUP,
            'name' => $data['name'],
            'created_by' => $request->user()->id,
        ]);

        $memberIds = array_unique(array_merge([$request->user()->id], $data['member_ids'] ?? []));
        $room->users()->attach($memberIds);

        return redirect()->route('shop.chat.show', $room)->with('status', '群聊已创建');
    }

    private function authorizeMember(Request $request, ChatRoom $room): void
    {
        $isMember = $room->users()->where('users.id', $request->user()->id)->exists();

        abort_unless($isMember, 403, '无权访问该会话');
    }
}
