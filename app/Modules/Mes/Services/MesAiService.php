<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Ai\AiProvider;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MES 自己的 AI 调用层（2026-12-02）：OpenAI 兼容协议，只读本系统数据。
 */
class MesAiService
{
    public function currentProvider(): ?AiProvider
    {
        return AiProvider::query()->where('status', true)->orderBy('id')->first();
    }

    public function isConfigured(): bool
    {
        return $this->currentProvider()?->ready() === true;
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{ok: bool, content: string}
     */
    public function ask(string $question, array $history = []): array
    {
        $provider = $this->currentProvider();

        if ($provider === null || ! $provider->ready()) {
            return ['ok' => false, 'content' => 'AI 尚未开通，请管理员在「AI 开通与设置」配置服务商。'];
        }

        $messages = [['role' => 'system', 'content' => $this->systemPrompt()]];
        foreach ($history as $item) {
            if (isset($item['role'], $item['content']) && $item['content'] !== '') {
                $messages[] = ['role' => $item['role'], 'content' => $item['content']];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        try {
            $response = Http::acceptJson()->withToken((string) $provider->api_key)->timeout(90)
                ->post($this->chatUrl($provider), [
                    'model' => $provider->model,
                    'messages' => $messages,
                    'temperature' => 0.2,
                    'max_tokens' => 1200,
                ]);
        } catch (\Throwable $e) {
            Log::warning('MES AI 请求异常', ['error' => $e->getMessage()]);

            return ['ok' => false, 'content' => 'AI 服务连接异常：' . $e->getMessage()];
        }

        if ($response->failed()) {
            return ['ok' => false, 'content' => 'AI 服务返回错误（HTTP ' . $response->status() . '）：' . $this->shortBody($response->body())];
        }

        $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

        return ['ok' => true, 'content' => $content !== '' ? $content : '（模型返回为空）'];
    }

    public function test(AiProvider $provider): array
    {
        if (! $provider->ready()) {
            return ['ok' => false, 'content' => '未启用，或 API 地址 / 模型 / Key 未填完整。'];
        }

        try {
            $response = Http::acceptJson()->withToken((string) $provider->api_key)->timeout(30)
                ->post($this->chatUrl($provider), [
                    'model' => $provider->model,
                    'messages' => [
                        ['role' => 'system', 'content' => '你是连接测试助手。'],
                        ['role' => 'user', 'content' => '请只回复四个字：连接成功'],
                    ],
                    'temperature' => 0,
                    'max_tokens' => 32,
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'content' => '连接异常：' . $e->getMessage()];
        }

        if ($response->failed()) {
            return ['ok' => false, 'content' => '连接失败（HTTP ' . $response->status() . '）：' . $this->shortBody($response->body())];
        }

        $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

        return ['ok' => true, 'content' => '连接成功，模型回复：' . mb_substr($content ?: '（空）', 0, 80)];
    }

    private function systemPrompt(): string
    {
        $wo = WorkOrder::query();
        $facts = [
            '工单总数' => (clone $wo)->count(),
            '待下达(draft)' => (clone $wo)->where('status', 'draft')->count(),
            '已下达(released)' => (clone $wo)->where('status', 'released')->count(),
            '生产中(in_progress)' => (clone $wo)->where('status', 'in_progress')->count(),
            '设备总数' => Equipment::query()->count(),
            '运行中设备' => Equipment::query()->where('status', 'running')->count(),
            '维修中设备' => Equipment::query()->where('status', 'repairing')->count(),
            '质检记录' => Inspection::query()->count(),
        ];

        $lines = [];
        foreach ($facts as $k => $v) {
            $lines[] = "- {$k}：{$v}";
        }
        $snapshot = implode("\n", $lines);

        return "你是「生产制造 MES」演示系统的 AI 助手，服务对象是计划员、班组长、质检与设备管理员。今天是 " . now()->format('Y-m-d') . "。\n"
            . "\n【当前数据库口径（只读快照）】\n{$snapshot}\n"
            . "\n【回答规则】\n"
            . "1. 数字只能引用上面的快照或用户提供的信息；不确定就提示去对应页面（工单/质检/设备/报表）核对，禁止编造产量、良率、OEE。\n"
            . "2. 你只做查询、解释与建议，不能声称已下达工单、报工、判检或维修设备。\n"
            . "3. 涉及排产、良率、设备停机等结论时，说明口径（时间范围、统计对象）与可能偏差。\n"
            . "4. 用简洁中文回答，先结论后依据；不要输出 API Key 等敏感信息。\n"
            . "5. 安全相关（设备检修、危险工序）必须提示按作业指导书与安全规程执行。";
    }

    private function chatUrl(AiProvider $provider): string
    {
        $base = rtrim((string) $provider->api_base, '/');

        return str_ends_with($base, '/chat/completions') ? $base : $base . '/chat/completions';
    }

    private function shortBody(string $body): string
    {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $message = $decoded['error']['message'] ?? $decoded['message'] ?? null;
            if (is_string($message) && $message !== '') {
                return mb_substr($message, 0, 300);
            }
        }

        return mb_substr(trim(strip_tags($body)), 0, 300);
    }
}
