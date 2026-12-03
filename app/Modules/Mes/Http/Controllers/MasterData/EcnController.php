<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\MasterData;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\EcnLine;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Services\EcnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

/**
 * 工程变更 ECN（P0-05）：建单 → 变更行 → 提交评审 → 审批 → 生效。
 *
 * 读权限 master.view，写/审批/生效权限 master.manage；
 * 「生效」时由 EcnService 克隆当前版本并归档旧版本，历史工单不受影响。
 */
class EcnController extends Controller
{
    public function __construct(private readonly EcnService $service)
    {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');

        $ecns = Ecn::query()
            ->with(['product:id,code,name', 'applicant:id,name', 'bom:id,code,version', 'routing:id,code,version'])
            ->withCount('lines')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('ecn_no', 'like', "%{$q}%")
                        ->orWhere('title', 'like', "%{$q}%")
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"));
                });
            })
            ->when(array_key_exists($status, Ecn::STATUSES), fn ($query) => $query->where('status', $status))
            ->when(array_key_exists($type, Ecn::TYPES), fn ($query) => $query->where('type', $type))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('mes::master.ecns.index', [
            'ecns' => $ecns,
            'q' => $q,
            'status' => $status,
            'type' => $type,
            'stat' => [
                'total' => Ecn::query()->count(),
                'reviewing' => Ecn::query()->where('status', 'reviewing')->count(),
                'approved' => Ecn::query()->where('status', 'approved')->count(),
                'applied' => Ecn::query()->where('status', 'applied')->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $activeBoms = \App\Modules\Mes\Models\Bom::query()
            ->where('status', 'active')
            ->get(['id', 'product_material_id', 'code', 'version']);
        $activeRoutings = \App\Modules\Mes\Models\Routing::query()
            ->where('status', 'active')
            ->get(['id', 'product_material_id', 'code', 'version']);

        return view('mes::master.ecns.create', [
            'products' => Material::query()
                ->whereIn('category', ['finished', 'semi'])
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'category']),
            'presetProduct' => (int) $request->query('product', 0),
            'activeBoms' => $activeBoms->keyBy('product_material_id'),
            'activeRoutings' => $activeRoutings->keyBy('product_material_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Ecn::TYPES))],
            'product_material_id' => ['required', 'integer', 'exists:materials,id'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'change_desc' => ['nullable', 'string', 'max:2000'],
            'impact_note' => ['nullable', 'string', 'max:2000'],
            'effective_at' => ['nullable', 'date'],
        ], [], [
            'title' => '变更标题',
            'product_material_id' => '产品',
        ]);

        $ecn = $this->service->create($data, auth('mes')->id());

        return redirect()
            ->route('mes.master.ecns.show', $ecn)
            ->with('status', "变更单 {$ecn->ecn_no} 已创建，现在登记变更行。");
    }

    public function show(Ecn $ecn): View
    {
        $ecn->load([
            'product:id,code,name,unit', 'applicant:id,name', 'approver:id,name',
            'bom:id,code,version,effective_from,effective_to,status',
            'routing:id,code,version,effective_from,effective_to,status',
            'lines.material:id,code,name,unit', 'lines.workCenter:id,code,name',
        ]);

        return view('mes::master.ecns.show', [
            'ecn' => $ecn,
            'impact' => $this->service->impact($ecn),
            'bomVersions' => $this->service->bomVersions($ecn->product_material_id),
            'routingVersions' => $this->service->routingVersions($ecn->product_material_id),
            'components' => Material::query()
                ->whereIn('category', ['raw', 'semi'])
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'unit']),
            'centers' => WorkCenter::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function addBomLine(Request $request, Ecn $ecn): RedirectResponse
    {
        $data = $request->validate([
            'change_type' => ['required', Rule::in(['add', 'update', 'remove'])],
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'qty_per' => ['nullable', 'numeric', 'min:0.0001'],
            'loss_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'seq' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->addLine($ecn, $data + ['target' => 'bom']);

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', 'BOM 变更行已登记。');
    }

    public function addRoutingLine(Request $request, Ecn $ecn): RedirectResponse
    {
        $data = $request->validate([
            'change_type' => ['required', Rule::in(['add', 'update', 'remove'])],
            'op_no' => ['required', 'integer', 'min:1'],
            'op_name' => ['nullable', 'string', 'max:64'],
            'work_center_id' => ['nullable', 'integer', 'exists:work_centers,id'],
            'std_minutes' => ['nullable', 'numeric', 'min:0'],
            'inspection_required' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->addLine($ecn, $data + ['target' => 'routing']);

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', '工艺变更行已登记。');
    }

    public function removeLine(Ecn $ecn, EcnLine $line): RedirectResponse
    {
        $this->service->removeLine($ecn, $line);

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', '变更行已删除。');
    }

    public function submit(Ecn $ecn): RedirectResponse
    {
        $this->service->submit($ecn);

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', '已提交评审。');
    }

    public function approve(Request $request, Ecn $ecn): RedirectResponse
    {
        $this->service->approve($ecn, auth('mes')->id());

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', '审批通过，可以点「生效」生成新版本。');
    }

    public function reject(Request $request, Ecn $ecn): RedirectResponse
    {
        $reason = trim((string) $request->input('reject_reason', ''));
        if ($reason === '') {
            return back()->withErrors(['reject_reason' => '驳回要写原因。']);
        }

        $this->service->reject($ecn, auth('mes')->id(), $reason);

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', '已驳回。');
    }

    public function apply(Ecn $ecn): RedirectResponse
    {
        $result = $this->service->apply($ecn, auth('mes')->id());

        $parts = [];
        if ($result['bom']) {
            $parts[] = 'BOM ' . $result['bom']->code . '（' . $result['bom']->version . '）';
        }
        if ($result['routing']) {
            $parts[] = '工艺 ' . $result['routing']->code . '（' . $result['routing']->version . '）';
        }
        $msg = 'ECN 已生效，新版本：' . implode('、', $parts) . '。旧版本已归档。';
        if ($result['messages']) {
            $msg .= ' 提示：' . implode('；', $result['messages']);
        }

        return redirect()->route('mes.master.ecns.show', $ecn)->with('status', $msg);
    }
}
