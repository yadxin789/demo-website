<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Lot;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Services\QuarantineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 不合格品隔离（P0-02）。
 *
 * 现场把判定不合格的批次/不良品推进隔离区（默认 RED-01），
 * 然后走 MRB 评审，结论落定后再动它——期间不允许流入下道工序。
 */
class QuarantineController extends Controller
{
    public function __construct(private readonly QuarantineService $quarantines)
    {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $q = trim((string) $request->query('q', ''));

        $list = Quarantine::query()
            ->with(['workOrder.product:id,code,name', 'material:id,code,name,unit', 'creator:id,name', 'defect:id,defect_code,qty'])
            ->when($status !== '', fn ($b) => $b->where('status', $status))
            ->when($q !== '', function ($b) use ($q) {
                $b->where(function ($inner) use ($q) {
                    $inner->where('quarantine_no', 'like', "%{$q}%")
                        ->orWhere('lot_no', 'like', "%{$q}%")
                        ->orWhere('defect_code', 'like', "%{$q}%")
                        ->orWhereHas('workOrder', fn ($w) => $w->where('order_no', 'like', "%{$q}%"));
                });
            })
            ->orderByRaw("case status when 'quarantined' then 0 when 'reviewing' then 1 else 2 end")
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stat = [
            'quarantined' => Quarantine::query()->where('status', 'quarantined')->count(),
            'reviewing' => Quarantine::query()->where('status', 'reviewing')->count(),
            'qty' => (float) Quarantine::query()->whereNotIn('status', Quarantine::FINAL)->sum('qty'),
            'closed_month' => Quarantine::query()
                ->whereIn('status', Quarantine::FINAL)
                ->whereBetween('closed_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ];

        return view('mes::quality.quarantines.index', [
            'list' => $list,
            'status' => $status,
            'q' => $q,
            'stat' => $stat,
            'statuses' => Quarantine::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        $lotNo = trim((string) $request->query('lot_no', ''));

        return view('mes::quality.quarantines.create', [
            'lots' => $this->quarantines->lotOptions(50),
            'lotNo' => $lotNo,
            'openDefects' => Defect::query()
                ->with('workOrder.product:id,code,name')
                ->where('status', '!=', 'closed')
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'work_order_id', 'defect_code', 'qty', 'cause']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lot_no' => ['nullable', 'string', 'max:64'],
            'defect_id' => ['nullable', 'integer', 'exists:mes.defects,id'],
            'qty' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:300'],
            'location' => ['nullable', 'string', 'max:64'],
        ], [], [
            'lot_no' => '批次号',
            'defect_id' => '不良记录',
            'qty' => '隔离数量',
            'location' => '隔离库位',
        ]);

        if (($data['lot_no'] ?? '') === '' && empty($data['defect_id'])) {
            return back()->withInput()->with('error', '至少要给一个批次号或选一条不良记录。');
        }

        $userId = auth('mes')->id();

        if (! empty($data['defect_id'])) {
            $defect = Defect::query()->with('workOrder.product:id,code,name,unit')->findOrFail($data['defect_id']);
            $q = $this->quarantines->openForDefect($defect, 'defect', null, $userId);

            return redirect()->route('mes.quality.quarantines.show', $q)
                ->with('status', "已隔离 {$q->quarantine_no}（{$q->qty} 件），等待 MRB 评审。");
        }

        $lot = Lot::query()->with('material:id,code,name,unit')->where('lot_no', $data['lot_no'])->first();
        if (! $lot) {
            return back()->withInput()->with('error', "批次 {$data['lot_no']} 不存在，请核对批次号。");
        }

        $q = $this->quarantines->open([
            'source_type' => 'lot',
            'lot_no' => $lot->lot_no,
            'work_order_id' => $lot->work_order_id,
            'material_id' => $lot->material_id,
            'qty' => (float) $data['qty'],
            'unit' => $lot->material?->unit,
            'reason' => $data['reason'] ?? null,
            'location' => $data['location'] ?? 'RED-01',
            'remark' => '由批次直接隔离',
        ], $userId);

        return redirect()->route('mes.quality.quarantines.show', $q)
            ->with('status', "批次 {$lot->lot_no} 已进入隔离区（{$q->quarantine_no}）。");
    }

    public function show(Quarantine $quarantine): View
    {
        $quarantine->load([
            'workOrder.product:id,code,name,unit',
            'material:id,code,name,unit',
            'defect.operation:id,op_no,op_name',
            'inspection:id,inspection_no,result,inspected_at',
            'creator:id,name',
            'reviews' => fn ($q) => $q->with(['chair:id,name', 'decider:id,name'])->orderByDesc('id'),
        ]);

        return view('mes::quality.quarantines.show', [
            'q' => $quarantine,
            'statuses' => Quarantine::STATUSES,
            'conclusions' => \App\Modules\Mes\Models\MrbReview::CONCLUSIONS,
            'users' => $this->quarantines->userOptions(),
        ]);
    }

    public function release(Request $request, Quarantine $quarantine): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $res = $this->quarantines->release($quarantine, $data['note'] ?? null, auth('mes')->id());

        return redirect()->route('mes.quality.quarantines.show', $quarantine)
            ->with($res['ok'] ? 'status' : 'error', $res['message']);
    }
}
