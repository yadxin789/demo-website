<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\AiInsight;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Services\AiAssistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * MES AI 辅助中心（P2-06）。
 *
 * 排产建议、异常预测、知识问答、视觉预检四类分析。页面只展示已固化的分析单，
 * 不在浏览时重算；所有生成动作写审计，不自动改工单、设备或质检结论。
 */
class AiAssistController extends Controller
{
    public function __construct(private readonly AiAssistService $assist)
    {
    }

    public function index(): View
    {
        $me = auth('mes')->user();

        return view('mes::ai.assist.index', [
            'overview' => $this->assist->overview(),
            'canSchedule' => (bool) $me?->can('ai.schedule'),
            'canAnomaly' => (bool) $me?->can('ai.anomaly'),
            'canKnowledge' => (bool) $me?->can('ai.knowledge'),
            'canVision' => (bool) $me?->can('ai.vision'),
        ]);
    }

    public function runSchedule(): RedirectResponse
    {
        $me = auth('mes')->user();
        $insight = $this->assist->generateSchedule((string) $me?->username);
        $this->audit($insight, '生成排产建议');

        return redirect()->route('mes.ai.assist.show', $insight)
            ->with('status', "排产建议已生成：{$insight->insight_no}。");
    }

    public function runAnomaly(): RedirectResponse
    {
        $me = auth('mes')->user();
        $insight = $this->assist->generateAnomaly((string) $me?->username);
        $this->audit($insight, '生成异常预测');

        return redirect()->route('mes.ai.assist.show', $insight)
            ->with('status', "异常预测已生成：{$insight->insight_no}。");
    }

    public function show(AiInsight $insight): View
    {
        return view('mes::ai.assist.show', ['insight' => $insight]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
        ], [], ['question' => '问题']);

        $me = auth('mes')->user();
        $insight = $this->assist->answerKnowledge($data['question'], (string) $me?->username);
        $this->audit($insight, 'AI 知识问答');

        return redirect()->route('mes.ai.assist.show', $insight);
    }

    public function visionForm(): View
    {
        return view('mes::ai.assist.vision', [
            'recent' => AiInsight::query()->where('type', 'vision')->latest('generated_at')->limit(8)->get(),
            'orders' => \App\Modules\Mes\Models\WorkOrder::query()
                ->whereIn('status', ['released', 'in_progress'])
                ->orderByDesc('id')->limit(50)->get(['id', 'order_no']),
        ]);
    }

    public function vision(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'reference' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'work_order_id' => ['nullable', 'integer', 'exists:mes.work_orders,id'],
        ], [], [
            'image' => '检测图', 'reference' => '标准样图', 'work_order_id' => '关联工单',
        ]);

        $tmpDir = storage_path('app/mes-ai/incoming');
        File::ensureDirectoryExists($tmpDir, 0775, true);
        $token = Str::uuid()->toString();
        $checkName = $token . '-check.' . $request->file('image')->extension();
        $request->file('image')->move($tmpDir, $checkName);
        $checkPath = $tmpDir . DIRECTORY_SEPARATOR . $checkName;

        $refPath = null;
        if ($request->hasFile('reference')) {
            $refName = $token . '-ref.' . $request->file('reference')->extension();
            $request->file('reference')->move($tmpDir, $refName);
            $refPath = $tmpDir . DIRECTORY_SEPARATOR . $refName;
        }

        try {
            $me = auth('mes')->user();
            $insight = $this->assist->inspectImage(
                $checkPath,
                $refPath,
                (string) $me?->username,
                isset($data['work_order_id']) ? (int) $data['work_order_id'] : null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['image' => $e->getMessage()])->withInput();
        } finally {
            @unlink($checkPath);
            if ($refPath !== null) {
                @unlink($refPath);
            }
        }

        $this->audit($insight, '视觉质检预检');

        return redirect()->route('mes.ai.assist.show', $insight)
            ->with('status', "视觉预检完成：{$insight->insight_no}，结论「{$insight->title}」。");
    }

    public function image(AiInsight $insight, string $which): BinaryFileResponse
    {
        abort_unless($insight->type === 'vision', 404);
        $path = $which === 'reference'
            ? ($insight->payload['reference_path'] ?? null)
            : ($insight->payload['image_path'] ?? null);
        abort_unless(is_string($path) && str_starts_with($path, 'mes-ai/vision/'), 404);

        $absolute = storage_path('app/' . $path);
        abort_unless(is_file($absolute), 404);

        return response()->file($absolute);
    }

    public function acknowledge(Request $request, AiInsight $insight): RedirectResponse
    {
        $data = $request->validate([
            'ack_note' => ['nullable', 'string', 'max:300'],
        ], [], ['ack_note' => '处理说明']);

        $me = auth('mes')->user();
        $this->assist->acknowledge($insight, (string) $me?->username, $data['ack_note'] ?? null);
        $this->audit($insight, '确认 AI 分析', true);

        return redirect()->route('mes.ai.assist.show', $insight)->with('status', '已标记为已阅。');
    }

    private function audit(AiInsight $insight, string $action, bool $ack = false): void
    {
        AuditLog::record(AuditLog::ACTION_AI_INSIGHT, $action . ' ' . $insight->insight_no, [
            'insight_no' => $insight->insight_no,
            'type' => $insight->type,
            'risk_level' => $insight->risk_level,
            'score' => $insight->score !== null ? (float) $insight->score : null,
            'acked' => $ack,
        ]);
    }
}
