<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\System;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\EquipmentTelemetry;
use App\Modules\Mes\Models\IntegrationApiToken;
use App\Modules\Mes\Models\IntegrationWebhook;
use App\Modules\Mes\Models\IntegrationWebhookDelivery;
use App\Modules\Mes\Services\WebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 后台 · 系统集成接口。
 *
 * 管理对外 API Token、Webhook 订阅、投递日志与 IoT 遥测；仅系统管理员可进入。
 */
class IntegrationController extends Controller
{
    public function index(): View
    {
        $this->ensureAdmin();

        $tokens = IntegrationApiToken::query()->orderByDesc('id')->limit(20)->get();
        $webhooks = IntegrationWebhook::query()->orderByDesc('id')->get();
        $deliveries = IntegrationWebhookDelivery::query()
            ->with('webhook:id,name')
            ->orderByDesc('id')
            ->limit(15)
            ->get();
        $telemetry = EquipmentTelemetry::query()->orderByDesc('recorded_at')->limit(15)->get();

        $since = now()->subDay();
        $success24 = IntegrationWebhookDelivery::query()->where('created_at', '>=', $since)->where('status', 'success')->count();
        $failed24 = IntegrationWebhookDelivery::query()->where('created_at', '>=', $since)->where('status', 'failed')->count();
        $telemetry24 = EquipmentTelemetry::query()->where('recorded_at', '>=', $since)->count();
        $telemetryDevices = EquipmentTelemetry::query()->where('recorded_at', '>=', $since)->distinct()->count('equipment_code');

        return view('mes::system.admin.integrations', [
            'tokens' => $tokens,
            'webhooks' => $webhooks,
            'deliveries' => $deliveries,
            'telemetry' => $telemetry,
            'stats' => [
                'active_tokens' => $tokens->where('active', true)->count(),
                'active_webhooks' => $webhooks->where('active', true)->count(),
                'success24' => $success24,
                'failed24' => $failed24,
                'telemetry24' => $telemetry24,
                'telemetry_devices' => $telemetryDevices,
            ],
            'events' => array_diff_key(WebhookService::EVENTS, ['webhook.test' => true]),
            'issuedToken' => session('issued_token'),
            'issuedTokenName' => session('issued_token_name'),
            'issuedWebhookSecret' => session('issued_webhook_secret'),
        ]);
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(['read', 'write', 'iot'])],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ], [], ['name' => 'Token 名称', 'abilities' => '权限域', 'expires_at' => '有效期']);

        $plain = 'mes_'.Str::random(40);
        IntegrationApiToken::create([
            'name' => $data['name'],
            'prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'abilities' => array_values($data['abilities']),
            'active' => true,
            'expires_at' => $data['expires_at'] ?? null,
            'created_by' => auth('mes')->id(),
        ]);

        AuditLog::record(AuditLog::ACTION_INTEGRATION_TOKEN_CREATE, '创建集成 API Token：'.$data['name'], [
            'abilities' => array_values($data['abilities']),
        ]);

        return back()
            ->with('status', 'Token 已创建。明文只显示这一次，请立即复制保存。')
            ->with('issued_token', $plain)
            ->with('issued_token_name', $data['name']);
    }

    public function revokeToken(IntegrationApiToken $token): RedirectResponse
    {
        $this->ensureAdmin();

        $token->forceFill(['active' => false])->save();

        AuditLog::record(AuditLog::ACTION_INTEGRATION_TOKEN_REVOKE, '撤销集成 API Token：'.$token->name, [
            'token_id' => $token->id,
        ]);

        return back()->with('status', 'Token 已撤销，后续请求将返回 401。');
    }

    public function storeWebhook(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'url' => ['required', 'url:http,https', 'max:255'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(array_diff_key(WebhookService::EVENTS, ['webhook.test' => true])))],
            'secret' => ['nullable', 'string', 'min:16', 'max:64'],
            'description' => ['nullable', 'string', 'max:200'],
        ], [], ['name' => '订阅名称', 'url' => '回调地址', 'events' => '订阅事件', 'secret' => '签名密钥']);

        $secret = $data['secret'] ?? 'whsec_'.Str::random(32);

        IntegrationWebhook::create([
            'name' => $data['name'],
            'url' => $data['url'],
            'secret' => $secret,
            'events' => array_values($data['events']),
            'active' => $request->boolean('active', true),
            'description' => $data['description'] ?? null,
            'created_by' => auth('mes')->id(),
        ]);

        AuditLog::record(AuditLog::ACTION_INTEGRATION_WEBHOOK_CREATE, '创建 Webhook 订阅：'.$data['name'], [
            'url' => $data['url'],
            'events' => array_values($data['events']),
        ]);

        return back()
            ->with('status', 'Webhook 订阅已保存。')
            ->with('issued_webhook_secret', $secret);
    }

    public function updateWebhook(Request $request, IntegrationWebhook $webhook): RedirectResponse
    {
        $this->ensureAdmin();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'url' => ['required', 'url:http,https', 'max:255'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(array_diff_key(WebhookService::EVENTS, ['webhook.test' => true])))],
            'secret' => ['nullable', 'string', 'min:16', 'max:64'],
            'description' => ['nullable', 'string', 'max:200'],
        ], [], ['name' => '订阅名称', 'url' => '回调地址', 'events' => '订阅事件', 'secret' => '签名密钥']);

        $webhook->fill([
            'name' => $data['name'],
            'url' => $data['url'],
            'events' => array_values($data['events']),
            'description' => $data['description'] ?? $webhook->description,
            'active' => $request->boolean('active', $webhook->active),
        ]);

        if (isset($data['secret'])) {
            $webhook->secret = $data['secret'];
        }

        $webhook->save();

        AuditLog::record(AuditLog::ACTION_INTEGRATION_WEBHOOK_UPDATE, '更新 Webhook 订阅：'.$webhook->name, [
            'webhook_id' => $webhook->id,
        ]);

        return back()->with('status', 'Webhook 订阅已更新。');
    }

    public function toggleWebhook(IntegrationWebhook $webhook): RedirectResponse
    {
        $this->ensureAdmin();

        $webhook->forceFill(['active' => ! $webhook->active])->save();

        AuditLog::record(AuditLog::ACTION_INTEGRATION_WEBHOOK_TOGGLE, '切换 Webhook 订阅状态：'.$webhook->name, [
            'webhook_id' => $webhook->id,
            'active' => $webhook->active,
        ]);

        return back()->with('status', $webhook->active ? 'Webhook 已启用。' : 'Webhook 已停用。');
    }

    public function testWebhook(IntegrationWebhook $webhook, WebhookService $webhooks): RedirectResponse
    {
        $this->ensureAdmin();

        $delivery = $webhooks->test($webhook);

        AuditLog::record(AuditLog::ACTION_INTEGRATION_WEBHOOK_TEST, '测试 Webhook：'.$webhook->name, [
            'webhook_id' => $webhook->id,
            'delivery_id' => $delivery->id,
            'status' => $delivery->status,
            'response_code' => $delivery->response_code,
        ]);

        return $delivery->status === 'success'
            ? back()->with('status', "测试投递成功（HTTP {$delivery->response_code}）。")
            : back()->with('error', "测试投递失败：{$delivery->error}");
    }

    public function deleteWebhook(IntegrationWebhook $webhook): RedirectResponse
    {
        $this->ensureAdmin();

        $name = $webhook->name;
        $webhook->delete();

        AuditLog::record(AuditLog::ACTION_INTEGRATION_WEBHOOK_DELETE, '删除 Webhook 订阅：'.$name);

        return back()->with('status', 'Webhook 订阅已删除。');
    }

    private function ensureAdmin(): void
    {
        if (! auth('mes')->user()?->hasRole('admin')) {
            abort(403, '系统集成接口只对系统管理员开放。');
        }
    }
}
