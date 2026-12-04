<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\RecallDrill;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Services\RecallService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 召回演练（P2-05）。
 *
 * 输入可疑批次 → 实时展开下游批次 / 工单 / 入库 / 隔离 / NG 检验 → 固化为演练单 → 关闭归档。
 */
class RecallController extends Controller
{
    public function __construct(private readonly RecallService $service)
    {
    }

    public function index(Request $request): View
    {
        $lotNo = trim((string) $request->query('lot', ''));
        $overview = $this->service->overview();

        return view('mes::recalls.index', [
            'summary' => $overview['summary'],
            'drills' => RecallDrill::query()->latest('issued_at')->latest('id')->paginate(15)->withQueryString(),
            'lotNo' => $lotNo,
            'preview' => $lotNo !== '' ? $this->service->scope($lotNo) : null,
            'canManage' => auth('mes')->user()?->can('recall.manage') ?? false,
            'triggers' => RecallDrill::TRIGGERS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lot_no' => ['required', 'string', 'max:64'],
            'trigger_type' => ['required', 'string', 'in:'.implode(',', array_keys(RecallDrill::TRIGGERS))],
            'reason' => ['required', 'string', 'max:300'],
        ], [], ['lot_no' => '可疑批次号', 'trigger_type' => '触发类型', 'reason' => '触发原因']);

        $drill = $this->service->createDrill($data['lot_no'], $data['trigger_type'], $data['reason'], $this->user());

        return redirect()->route('mes.recalls.show', $drill)
            ->with('status', "召回演练 {$drill->drill_no} 已发起，影响范围已固化。");
    }

    public function show(RecallDrill $drill): View
    {
        return view('mes::recalls.show', [
            'drill' => $drill,
            'snapshot' => $drill->snapshot ?? [],
            'canManage' => auth('mes')->user()?->can('recall.manage') ?? false,
        ]);
    }

    public function close(Request $request, RecallDrill $drill): RedirectResponse
    {
        $data = $request->validate(['close_note' => ['required', 'string', 'max:300']], [], ['close_note' => '关闭说明']);

        $this->service->close($drill, $this->user(), $data['close_note']);

        return redirect()->route('mes.recalls.show', $drill)
            ->with('status', '召回演练已关闭并归档。');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth('mes')->user();

        return $user;
    }
}
