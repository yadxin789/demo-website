<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Ai\AiProvider;
use App\Modules\Hr\Models\AttendanceException;
use App\Modules\Hr\Models\Department;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeContract;
use App\Modules\Hr\Models\Leave;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HR 自己的 AI 调用层（2026-12-02）。
 *
 * 只读本产品数据，不做跨系统调用；OpenAI 兼容协议。
 */
class HrAiService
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
            return ['ok' => false, 'content' => 'AI 尚未开通，请管理员在「AI 开通与设置」中配置服务商。'];
        }

        $messages = [['role' => 'system', 'content' => $this->systemPrompt()]];
        foreach ($history as $item) {
            if (isset($item['role'], $item['content']) && $item['content'] !== '') {
                $messages[] = ['role' => $item['role'], 'content' => $item['content']];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        try {
            $response = Http::acceptJson()
                ->withToken((string) $provider->api_key)
                ->timeout(90)
                ->post($this->chatUrl($provider), [
                    'model' => $provider->model,
                    'messages' => $messages,
                    'temperature' => 0.2,
                    'max_tokens' => 1200,
                ]);
        } catch (\Throwable $e) {
            Log::warning('HR AI 请求异常', ['error' => $e->getMessage()]);

            return ['ok' => false, 'content' => 'AI 服务连接异常：' . $e->getMessage()];
        }

        if ($response->failed()) {
            return [
                'ok' => false,
                'content' => 'AI 服务返回错误（HTTP ' . $response->status() . '）：' . $this->shortBody($response->body()),
            ];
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
            $response = Http::acceptJson()
                ->withToken((string) $provider->api_key)
                ->timeout(30)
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

    /** 把本产品当前的关键口径喂给模型，避免它编造数字。 */
    private function systemPrompt(): string
    {
        $today = now()->format('Y-m-d');

        $facts = [
            '在册员工' => Employee::query()->count(),
            '部门数' => Department::query()->count(),
            '考勤异常记录' => AttendanceException::query()->count(),
            '合同记录' => EmployeeContract::query()->count(),
            '请假单' => Leave::query()->count(),
        ];

        $lines = [];
        foreach ($facts as $k => $v) {
            $lines[] = "- {$k}：{$v}";
        }
        $snapshot = implode("\n", $lines);

        return "你是「人事管理 HR」演示系统的 AI 助手，服务对象是企业 HR 与部门主管。今天是 {$today}。\n"
            . "\n【当前数据库口径（只读快照）】\n{$snapshot}\n"
            . "\n【回答规则】\n"
            . "1. 涉及人数、考勤、薪资、合同等数字，只能引用上面的快照或用户提供的信息；不确定就说「需要去对应页面核对」，禁止编造。\n"
            . "2. 你只能查询和解释，不能声称已新增、修改、审批或发放任何数据；需要变更时引导用户去对应业务页面。\n"
            . "3. 用简洁中文回答，先给结论，再给依据与口径（时间范围、统计对象）。\n"
            . "4. 不要输出 API Key、密码、身份证号、手机号、银行卡号等敏感信息。\n"
            . "5. 遇到劳动法、薪酬合规等专业问题，给出通用建议并提示以当地法规和公司制度为准。";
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
