<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\System\WecomBinding;
use App\Modules\Mes\Models\System\WecomConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * MES 企业微信（2026-12-02）：成员绑定 + 管理员接入设置，配置存 mes 库。
 */
class WecomController extends Controller
{
    public function guide(): View
    {
        $config = WecomConfig::current();
        $binding = WecomBinding::query()->where('user_id', (int) auth('mes')->id())->first();

        return view('mes::wecom.guide', [
            'configured' => $config?->ready() === true,
            'binding' => $binding,
            'authorizeUrl' => $this->buildAuthorizeUrl($config),
        ]);
    }

    public function bind(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'wecom_userid' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9@._\-]{2,120}$/'],
        ], [], ['wecom_userid' => '企业微信 UserID']);

        WecomBinding::query()->updateOrCreate(
            ['user_id' => (int) auth('mes')->id()],
            ['wecom_userid' => $data['wecom_userid'], 'bound_at' => now()]
        );

        return redirect()->route('mes.wecom.guide')->with('status', '已绑定企业微信，工单与设备预警可同步推送。');
    }

    public function unbind(): RedirectResponse
    {
        WecomBinding::query()->where('user_id', (int) auth('mes')->id())->delete();

        return redirect()->route('mes.wecom.guide')->with('status', '已解除绑定。');
    }

    public function settings(): View
    {
        $this->denyUnlessAdmin();

        return view('mes::system.admin.wecom-setup', [
            'config' => WecomConfig::current(),
            'configured' => WecomConfig::current()?->ready() === true,
            'bound' => WecomBinding::query()->count(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->denyUnlessAdmin();

        $data = $request->validate([
            'corp_id' => ['required', 'string', 'max:80'],
            'agent_id' => ['required', 'string', 'max:40'],
            'secret' => ['nullable', 'string', 'max:300'],
            'callback_token' => ['nullable', 'string', 'max:80'],
            'aes_key' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'boolean'],
        ], [], [
            'corp_id' => '企业 ID（CorpID）', 'agent_id' => '应用 AgentId', 'secret' => '应用 Secret',
            'callback_token' => '回调 Token', 'aes_key' => '回调 EncodingAESKey', 'status' => '启用状态',
        ]);

        $config = WecomConfig::current();
        $payload = [
            'corp_id' => $data['corp_id'],
            'agent_id' => $data['agent_id'],
            'callback_token' => $data['callback_token'] ?? null,
            'aes_key' => $data['aes_key'] ?? null,
            'status' => (bool) ($data['status'] ?? false),
        ];
        if (! empty($data['secret'])) {
            $payload['secret'] = $data['secret'];
        }

        $config ? $config->update($payload) : WecomConfig::query()->create($payload);

        return redirect()->route('mes.wecom.settings')
            ->with('status', '企业微信配置已保存' . ($payload['status'] ? '并启用。' : '（当前未启用）。'));
    }

    private function buildAuthorizeUrl(?WecomConfig $config): ?string
    {
        if ($config === null || (string) $config->corp_id === '' || (string) $config->agent_id === '') {
            return null;
        }

        return 'https://open.weixin.qq.com/connect/oauth2/authorize?appid=' . urlencode((string) $config->corp_id)
            . '&redirect_uri=' . urlencode((string) config('app.url') . '/mes/wecom/callback')
            . '&response_type=code&scope=snsapi_base&state=mes#wechat_redirect';
    }

    private function denyUnlessAdmin(): void
    {
        $me = auth('mes')->user();
        if ($me === null || ! $me->hasRole('admin')) {
            abort(403, '仅系统管理员可配置企业微信。');
        }
    }
}
