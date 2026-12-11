<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 站内聊天室：全员群 + 本部门群，消息只落 ec.sqlite，不接外部 IM。
 */
class ChatController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $rooms = $this->rooms();
        $code = (string) $request->query('room', 'all');

        if (! collect($rooms)->contains(fn (array $room) => $room['code'] === $code)) {
            return redirect()->route('ec.chat');
        }

        $messages = $this->db()->table('ec_chat_messages as m')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.room_code', $code)
            ->orderBy('m.id')
            ->limit(200)
            ->get(['m.id', 'm.body', 'm.user_id', 'm.created_at', 'u.name as user_name', 'u.avatar_path']);

        $room = collect($rooms)->firstWhere('code', $code);

        return view('ec::chat.index', [
            'rooms' => $rooms,
            'room' => $room,
            'messages' => $messages,
            'me' => auth('ec')->id(),
        ]);
    }

    public function send(Request $request, string $room): RedirectResponse
    {
        abort_unless(collect($this->rooms())->contains(fn (array $item) => $item['code'] === $room), 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:500'],
        ], [], ['body' => '消息内容']);

        $this->db()->table('ec_chat_messages')->insert([
            'room_code' => $room,
            'user_id' => auth('ec')->id(),
            'body' => trim($data['body']),
            'created_at' => now(),
        ]);

        return redirect()->route('ec.chat', ['room' => $room])->with('status', '消息已发送');
    }

    /** @return array<int, array{code: string, name: string, scope: string}> */
    private function rooms(): array
    {
        $user = auth('ec')->user();
        $rooms = [
            ['code' => 'all', 'name' => '全员协作群', 'scope' => '全公司'],
        ];

        if ($user?->department) {
            $rooms[] = [
                'code' => 'dept-' . $user->department_id,
                'name' => $user->department->name . '协作群',
                'scope' => '本部门',
            ];
        }

        return $rooms;
    }
}
