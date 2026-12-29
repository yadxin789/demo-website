<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomEcnRecord;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Services\Bom\BomEcnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** ECN 变更中心：列表、详情、新建、审批与生效（生效即升版并生成只读快照）。 */
class BomEcnController extends Controller
{
    public function __construct(
        protected BomEcnService $ecns,
    ) {
    }

    public function index(Request $request): View
    {
        $query = BomEcnRecord::query()->with(['header', 'approver', 'actor']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($bomId = $request->query('bom')) {
            $query->where('bom_header_id', (int) $bomId);
        }

        return view('erp::bom.ecns.index', [
            'ecns' => $query->orderByDesc('id')->paginate(15)->withQueryString(),
            'statuses' => BomEcnRecord::STATUSES,
            'bom' => $bomId ? BomHeader::query()->find((int) $bomId) : null,
        ]);
    }

    public function show(BomEcnRecord $ecn): View
    {
        $ecn->load(['header.product', 'approver', 'actor']);

        return view('erp::bom.ecns.show', [
            'ecn' => $ecn,
            'transitions' => BomEcnService::TRANSITIONS[$ecn->status] ?? [],
            'snapshot' => $ecn->snapshot_id ? $ecn->header->snapshots()->find($ecn->snapshot_id) : null,
        ]);
    }

    public function store(Request $request, BomHeader $bom): RedirectResponse
    {
        $data = $request->validate([
            'change_type' => ['required', 'in:add,remove,modify,replace'],
            'content' => ['required', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'effective_mode' => ['required', 'in:immediate,date,batch'],
            'effective_date' => ['nullable', 'date'],
            'batch_no' => ['nullable', 'string', 'max:64'],
            'impact' => ['nullable', 'string', 'max:1000'],
            'disposal' => ['nullable', 'string', 'max:1000'],
            'submit' => ['nullable'],
        ]);

        $ecn = $this->ecns->create($bom, $data);

        if ($request->boolean('submit')) {
            $this->ecns->transition($ecn, BomEcnRecord::PENDING);
        }

        return redirect()->route('erp.bom.ecns.show', $ecn)->with('success', 'ECN 已创建：' . $ecn->code);
    }

    public function transition(Request $request, BomEcnRecord $ecn): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'in:pending,approved,rejected,effective'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->ecns->transition($ecn, $data['to'], $data['note'] ?? null);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = match ($data['to']) {
            BomEcnRecord::PENDING => '已提交审批。',
            BomEcnRecord::APPROVED => 'ECN 已批准，可以执行生效。',
            BomEcnRecord::REJECTED => 'ECN 已驳回。',
            BomEcnRecord::EFFECTIVE => 'ECN 已生效：工程升版为 ' . $ecn->fresh()->affected_version . '，快照已留档。',
            default => '状态已更新。',
        };

        return back()->with('success', $message);
    }
}
