<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Models\Ai\AiConversation;
use App\Modules\Hr\Models\Ai\AiMessage;
use App\Modules\Hr\Models\Ai\AiProvider;
use App\Modules\Hr\Services\HrAiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * HR AI（2026-12-02）：助手对话 + 管理员开通设置。
 *
 * 与其它四个产品的 AI 完全独立：自有 ai_* 表、自有服务商配置、自有 Service。
 */
class AiController extends Controller
{
    public function __construct(private readonly HrAiService $ai)
    {
    }

    /** 已配置直接进对话，未配置进引导页。 */
    public function welcome(): View|RedirectResponse
    {
        return $this->ai->isConfigured()
            ? redirect()->route('hr.ai.chat')
            : redirect()->route('hr.ai.notice');
    }

    public function notice(): View
    {
        return view('hr::ai.notice', [
            'isAdmin' => (bool) auth('hr')->user()?->hasRole('admin'),
            'providers' => AiProvider::query()->orderBy('id')->get(),
        ]);
    }

    public function chat(Request $request): View|RedirectResponse
    {
        if (! $this->ai->isConfigured()) {
            return redirect()->route('hr.ai.notice');
        }

        $me = (int) auth('hr')->id();

        $conversations = AiConversation::query()
            ->where('user_id', $me)
            ->orderByDesc('updated_at')
            ->get();

        $selected = null;
        $selectedId = (int) $request->query('c', 0);
        if ($selectedId > 0) {
            $selected = $conversations->firstWhere('id', $selectedId);
        }
        $selected ??= $conversations->first();

        $messages = $selected ? $selected->messages()->get() : collect();

        return view('hr::ai.chat', [
            'conversations' => $conversations,
            'selected' => $selected,
            'messages' => $messages,
            'provider' => $this->ai->currentProvider(),
        ]);
    }

    public function newConversation(): RedirectResponse
    {
        $conv = AiConversation::query()->create([
            'user_id' => (int) auth('hr')->id(),
            'title' => '新的会话',
        ]);

        return redirect()->route('hr.ai.chat', ['c' => $conv->id]);
    }

    public function ask(Request $request): RedirectResponse
    {
        if (! $this->ai->isConfigured()) {
            return redirect()->route('hr.ai.notice');
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'conversation_id' => ['nullable', 'integer'],
        ], [], ['question' => '问题']);

        $me = (int) auth('hr')->id();
        $conv = null;

        if (! empty($data['conversation_id'])) {
            $conv = AiConversation::query()
                ->where('user_id', $me)
                ->find((int) $data['conversation_id']);
        }
        $conv ??= AiConversation::query()->create([
            'user_id' => $me,
            'title' => mb_substr($data['question'], 0, 30),
        ]);

        $history = $conv->messages()
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->map(fn (AiMessage $m) => ['role' => $m->role, 'content' => (string) $m->content])
            ->all();

        AiMessage::query()->create([
            'conversation_id' => $conv->id,
            'role' => 'user',
            'content' => $data['question'],
            'created_at' => now(),
        ]);

        $result = $this->ai->ask($data['question'], $history);

        AiMessage::query()->create([
            'conversation_id' => $conv->id,
            'role' => 'assistant',
            'content' => ($result['ok'] ? '' : '⚠️ ') . $result['content'],
            'created_at' => now(),
        ]);

        if (($conv->title === '新的会话') && $conv->messages()->count() <= 2) {
            $conv->update(['title' => mb_substr($data['question'], 0, 30)]);
        }
        $conv->touch();

        return redirect()->route('hr.ai.chat', ['c' => $conv->id])
            ->with($result['ok'] ? 'status' : 'error', $result['ok'] ? '已收到回答。' : $result['content']);
    }

    public function clearConversation(Request $request, AiConversation $conversation): RedirectResponse
    {
        abort_unless((int) $conversation->user_id === (int) auth('hr')->id(), 403);
        $conversation->messages()->delete();

        return redirect()->route('hr.ai.chat', ['c' => $conversation->id])->with('status', '会话已清空。');
    }

    public function destroyConversation(AiConversation $conversation): RedirectResponse
    {
        abort_unless((int) $conversation->user_id === (int) auth('hr')->id(), 403);
        $conversation->messages()->delete();
        $conversation->delete();

        return redirect()->route('hr.ai.chat')->with('status', '会话已删除。');
    }

    /* ==================== 管理员：AI 开通与设置 ==================== */

    public function settings(): View
    {
        $this->denyUnlessAdmin();

        return view('hr::admin.ai-settings', [
            'providers' => AiProvider::query()->orderBy('id')->get(),
            'configured' => $this->ai->isConfigured(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->denyUnlessAdmin();

        $data = $this->validateProvider($request);

        $provider = AiProvider::query()->create($data);

        return redirect()->route('hr.ai.settings')
            ->with('status', "服务商「{$provider->name}」已保存并启用。");
    }

    public function update(Request $request, AiProvider $provider): RedirectResponse
    {
        $this->denyUnlessAdmin();

        $data = $this->validateProvider($request, $provider);
        $provider->update($data);

        return redirect()->route('hr.ai.settings')->with('status', "服务商「{$provider->name}」已更新。");
    }

    public function toggle(AiProvider $provider): RedirectResponse
    {
        $this->denyUnlessAdmin();

        $provider->update(['status' => ! $provider->status]);

        return redirect()->route('hr.ai.settings')
            ->with('status', "服务商「{$provider->name}」已" . ($provider->status ? '启用' : '停用') . '。');
    }

    public function test(AiProvider $provider): RedirectResponse
    {
        $this->denyUnlessAdmin();

        $result = $this->ai->test($provider);

        return redirect()->route('hr.ai.settings')
            ->with($result['ok'] ? 'status' : 'error', $result['content']);
    }

    /** @return array<string, mixed> */
    private function validateProvider(Request $request, ?AiProvider $existing = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'provider_code' => ['required', 'string', 'max:40', 'alpha_dash'],
            'api_base' => ['required', 'url', 'max:200'],
            'model' => ['required', 'string', 'max:80'],
            'api_key' => [$existing ? 'nullable' : 'required', 'string', 'max:500'],
            'status' => ['nullable', 'boolean'],
        ], [], [
            'name' => '显示名称', 'provider_code' => '编码', 'api_base' => 'API 地址',
            'model' => '模型', 'api_key' => 'API Key', 'status' => '状态',
        ]);

        $payload = [
            'name' => $data['name'],
            'provider_code' => $data['provider_code'],
            'api_base' => $data['api_base'],
            'model' => $data['model'],
            'status' => (bool) ($data['status'] ?? true),
        ];
        if (! empty($data['api_key'])) {
            $payload['api_key'] = $data['api_key'];
        }

        return $payload;
    }

    private function denyUnlessAdmin(): void
    {
        $me = auth('hr')->user();

        if ($me === null || ! $me->hasRole('admin')) {
            abort(403, '仅系统管理员可配置 AI。');
        }
    }
}
