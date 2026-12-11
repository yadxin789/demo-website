<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcAiService;
use App\Modules\Ec\Support\EcWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiController extends Controller
{
    public function index(EcAiService $ai): View
    {
        $user = auth('ec')->user();

        return view('ec::ai.chat', [
            'roleLabel' => EcWorkspace::label(EcWorkspace::role($user)),
            'suggestions' => $ai->suggestions($user),
            'thread' => session('ec_ai_thread', []),
        ]);
    }

    public function ask(Request $request, EcAiService $ai): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ], [], ['question' => '问题']);

        $user = auth('ec')->user();
        $thread = session('ec_ai_thread', []);
        $thread[] = ['role' => 'user', 'text' => trim($data['question']), 'at' => now()->format('H:i')];
        $thread[] = ['role' => 'ai', 'text' => $ai->answer($user, $data['question']), 'at' => now()->format('H:i')];

        session(['ec_ai_thread' => array_slice($thread, -20)]);

        return redirect()->route('ec.ai');
    }

    public function clear(): RedirectResponse
    {
        session()->forget('ec_ai_thread');

        return redirect()->route('ec.ai')->with('status', 'AI 会话已清空');
    }
}
