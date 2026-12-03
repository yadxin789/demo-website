<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\MasterData;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\Tooling;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Services\ToolingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 工装 / 模具 / 夹具 / 量具台账（P1-01）。
 *
 * 列表按类别和关键字筛选，可只看预警；详情登记校准/保养/使用/维修履历。
 */
class ToolingController extends Controller
{
    public function __construct(private readonly ToolingService $service)
    {
    }

    public function index(Request $request): View
    {
        $category = (string) $request->query('category', '');
        $q = trim((string) $request->query('q', ''));
        $warnOnly = $request->boolean('warn');

        $items = Tooling::query()
            ->with('workCenter:id,code,name')
            ->when(array_key_exists($category, Tooling::CATEGORIES), fn ($query) => $query->where('category', $category))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")))
            ->orderBy('category')
            ->orderBy('code')
            ->get()
            ->when($warnOnly, fn ($all) => $all->filter(
                fn (Tooling $t) => $t->isLifeWarning() || in_array($t->dueState(), ['warn', 'overdue'], true)
            ));

        return view('mes::master.toolings.index', [
            'items' => $items,
            'stat' => $this->service->stats(),
            'category' => $category,
            'q' => $q,
            'warnOnly' => $warnOnly,
            'centers' => WorkCenter::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tooling = $this->service->create($this->validated($request));

        return redirect()
            ->route('mes.master.toolings.show', $tooling)
            ->with('status', '已建账 ' . $tooling->code . '，可登记首次校准/保养。');
    }

    public function show(Tooling $tooling): View
    {
        $tooling->load(['workCenter:id,code,name', 'records.performer:id,name']);

        return view('mes::master.toolings.show', [
            'tooling' => $tooling,
        ]);
    }

    public function update(Request $request, Tooling $tooling): RedirectResponse
    {
        $this->service->update($tooling, $this->validated($request, $tooling->id));

        return redirect()->route('mes.master.toolings.show', $tooling)->with('status', '台账信息已更新。');
    }

    public function storeRecord(Request $request, Tooling $tooling): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Tooling::RECORD_TYPES))],
            'performed_at' => ['required', 'date'],
            'result' => ['required', Rule::in(array_keys(Tooling::RESULTS))],
            'qty' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], [
            'type' => '履历类型',
            'performed_at' => '执行日期',
            'result' => '结果',
            'qty' => '模次',
        ]);

        $record = $this->service->addRecord($tooling, $data, auth('mes')->id());

        $message = $record->typeLabel() . '已登记';
        if ($tooling->status === 'expired') {
            $message .= '，当前状态为「已到期」，请维修/更换后再校准。';
        }

        return redirect()->route('mes.master.toolings.show', $tooling)->with('status', $message);
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('mes.toolings', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', Rule::in(array_keys(Tooling::CATEGORIES))],
            'spec' => ['nullable', 'string', 'max:120'],
            'work_center_id' => ['nullable', 'integer', 'exists:work_centers,id'],
            'location' => ['nullable', 'string', 'max:80'],
            'keeper' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in(array_keys(Tooling::STATUSES))],
            'life_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'life_used' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'life_unit' => ['required', Rule::in(['shots', 'days'])],
            'calibration_cycle_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'maintenance_cycle_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'certificate_no' => ['nullable', 'string', 'max:60'],
            'remark' => ['nullable', 'string', 'max:255'],
        ], [], [
            'code' => '编码',
            'name' => '名称',
            'category' => '类别',
            'life_limit' => '寿命上限',
            'calibration_cycle_days' => '校准周期',
            'maintenance_cycle_days' => '保养周期',
        ]);
    }
}
