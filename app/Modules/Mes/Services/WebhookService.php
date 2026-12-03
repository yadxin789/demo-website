<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\IntegrationWebhook;
use App\Modules\Mes\Models\IntegrationWebhookDelivery;
use Illuminate\Support\Facades\Http;

/**
 * 对外 Webhook 投递。
 *
 * 演示版同步投递（4 秒超时），不依赖队列；每次投递写一条日志，失败不阻断业务动作。
 * 签名：X-MES-Signature: sha256=HMAC-SHA256(rawBody, secret)。
 */
class WebhookService
{
    public const EVENTS = [
        'work_order.released' => '工单下达',
        'production.reported' => '工序报工',
        'material.issued' => '物料发料',
        'inspection.submitted' => '检验提交',
        'equipment.repair_requested' => '设备报修',
        'shift.confirmed' => '接班确认',
        'webhook.test' => '测试事件',
    ];

    public const ACTION_MAP = [
        AuditLog::ACTION_WORK_ORDER_RELEASE => 'work_order.released',
        AuditLog::ACTION_PRODUCTION_REPORT => 'production.reported',
        AuditLog::ACTION_MATERIAL_ISSUE => 'material.issued',
        AuditLog::ACTION_INSPECTION_SUBMIT => 'inspection.submitted',
        AuditLog::ACTION_EQUIPMENT_REPAIR => 'equipment.repair_requested',
        AuditLog::ACTION_SHIFT_CONFIRM => 'shift.confirmed',
    ];

    /** 审计动作触发对应 Webhook；没有订阅时零开销返回。 */
    public function dispatchForAudit(string $action, string $summary, array $context = []): void
    {
        $event = self::ACTION_MAP[$action] ?? null;

        if ($event === null) {
            return;
        }

        $this->dispatch($event, [
            'action' => $action,
            'summary' => $summary,
            'context' => $context,
            'actor_id' => auth('mes')->id(),
        ]);
    }

    /** @return array<int, IntegrationWebhookDelivery> */
    public function dispatch(string $event, array $data): array
    {
        $webhooks = IntegrationWebhook::query()
            ->where('active', true)
            ->get()
            ->filter(fn (IntegrationWebhook $webhook) => $webhook->listensTo($event));

        $deliveries = [];

        foreach ($webhooks as $webhook) {
            $deliveries[] = $this->deliver($webhook, $event, $data);
        }

        return $deliveries;
    }

    public function test(IntegrationWebhook $webhook): IntegrationWebhookDelivery
    {
        return $this->deliver($webhook, 'webhook.test', [
            'message' => 'MES Webhook 测试投递',
            'webhook' => $webhook->name,
        ]);
    }

    private function deliver(IntegrationWebhook $webhook, string $event, array $data): IntegrationWebhookDelivery
    {
        $payload = [
            'event' => $event,
            'occurred_at' => now()->toIso8601String(),
            'source' => 'mes',
            'data' => $data,
        ];

        $delivery = IntegrationWebhookDelivery::create([
            'webhook_id' => $webhook->id,
            'event' => $event,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 1,
        ]);

        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $body, (string) $webhook->secret);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-MES-Event' => $event,
                'X-MES-Delivery' => (string) $delivery->id,
                'X-MES-Signature' => $signature,
            ])->withBody($body, 'application/json')->timeout(4)->post($webhook->url);

            $ok = $response->successful();

            $delivery->update([
                'status' => $ok ? 'success' : 'failed',
                'response_code' => $response->status(),
                'response_body' => mb_substr($response->body(), 0, 1000),
                'error' => $ok ? null : 'HTTP '.$response->status(),
                'delivered_at' => now(),
            ]);

            $webhook->forceFill([
                'last_status' => $ok ? 'success' : 'failed',
                'last_sent_at' => now(),
                'failure_count' => $ok ? 0 : ((int) $webhook->failure_count + 1),
            ])->save();
        } catch (\Throwable $e) {
            $delivery->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 200),
                'delivered_at' => now(),
            ]);

            $webhook->forceFill([
                'last_status' => 'failed',
                'last_sent_at' => now(),
                'failure_count' => (int) $webhook->failure_count + 1,
            ])->save();
        }

        return $delivery;
    }
}
