<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomSetting;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Services\Bom\BomCostService;
use App\Modules\Erp\Services\Bom\BomEcnService;
use App\Modules\Erp\Services\Bom\BomHealthService;
use App\Modules\Erp\Services\Bom\BomProjectService;
use App\Modules\Erp\Services\Bom\BomSnapshotService;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * BOM 工程：列表、新建、详情（六类子表 / 层级 / 成本 / 健康 / 版本 / 变更 / 文档 / 替代）、
 * 校验与生命周期（评审 → 发布 → 归档，发布后只读）。
 */
class BomProjectController extends Controller
{
    public function __construct(
        protected BomProjectService $projects,
        protected BomCostService $cost,
        protected BomHealthService $health,
        protected BomSnapshotService $snapshots,
        protected BomEcnService $ecns,
    ) {
    }

    public function index(Request $request): View
    {
        $query = BomHeader::query()->with(['product', 'owner'])->withCount('lines');

        if ($keyword = trim((string) $request->query('keyword'))) {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('bom_code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $boms = $query->orderByDesc('id')->paginate(15)->withQueryString();

        $summary = [
            'total' => BomHeader::query()->count(),
            'draft' => BomHeader::query()->where('status', BomHeader::STATUS_DRAFT)->count(),
            'review' => BomHeader::query()->where('status', BomHeader::STATUS_REVIEW)->count(),
            'released' => BomHeader::query()->where('status', BomHeader::STATUS_RELEASED)->count(),
            'lines' => BomLine::query()->count(),
        ];

        return view('erp::bom.projects.index', [
            'boms' => $boms,
            'summary' => $summary,
            'products' => Material::query()->active()->orderBy('material_code')->limit(300)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_material_id' => ['required', 'exists:erp.materials,id'],
            'name' => ['nullable', 'string', 'max:128'],
            'version' => ['nullable', 'string', 'max:32'],
            'target_qty' => ['nullable', 'numeric', 'min:0.0001'],
            'owner_id' => ['nullable', 'integer'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        $header = $this->projects->create($data);

        return redirect()->route('erp.bom.projects.show', $header)
            ->with('success', 'BOM 工程 ' . $header->bom_code . ' 已创建。');
    }

    public function show(Request $request, BomHeader $bom): View
    {
        $tab = (string) $request->query('tab', 'electronic');
        $allowed = array_merge(array_keys(BomCatalog::CATEGORY_LABELS), ['tree', 'cost', 'health', 'versions', 'ecn', 'documents', 'alternates']);

        if (! in_array($tab, $allowed, true)) {
            $tab = 'electronic';
        }

        $bom->load(['product', 'owner', 'creator']);
        $lines = $bom->lines()->with(['material.category', 'material.mpns'])->get();
        $counts = BomCatalog::categoryCounts($lines);
        $cost = $this->cost->total($bom);
        $issues = $this->health->check($bom);
        $costByCategory = $cost['by_category'];

        $visible = in_array($tab, array_keys(BomCatalog::CATEGORY_LABELS), true)
            ? $lines->where('category', $tab)->values()
            : collect();

        return view('erp::bom.projects.show', [
            'bom' => $bom,
            'tab' => $tab,
            'lines' => $lines,
            'counts' => $counts,
            'subtotal' => $cost['total'],
            'missing' => $cost['missing'],
            'costLines' => $cost['lines'],
            'costByCategory' => $costByCategory,
            'issues' => $issues,
            'healthSummary' => $this->health->summary($issues),
            'visible' => $visible,
            'fields' => $tab && isset(BomCatalog::CATEGORY_LABELS[$tab]) ? BomCatalog::fieldsFor($tab) : [],
            'subcategoryOptions' => isset(BomCatalog::CATEGORY_LABELS[$tab]) ? BomCatalog::subcategoryOptions($tab) : [],
            'snapshots' => $bom->snapshots()->with('creator')->limit(20)->get(),
            'ecns' => $bom->ecns()->with('approver')->limit(20)->get(),
            'documents' => $bom->documents()->where('is_void', false)->with('uploader')->orderByDesc('id')->get(),
            'alternateGroups' => $bom->alternateGroups()->with(['material', 'items.material'])->get(),
            'tree' => $this->buildTree($lines),
            'features' => [
                'alternates' => BomSetting::enabled('alternates'),
                'ecn' => BomSetting::enabled('ecn'),
                'specs' => BomSetting::enabled('specs'),
                'quotes' => BomSetting::enabled('quotes'),
            ],
        ]);
    }

    public function update(Request $request, BomHeader $bom): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:128'],
            'owner_id' => ['nullable', 'integer'],
            'target_qty' => ['nullable', 'numeric', 'min:0.0001'],
            'effective_from' => ['nullable', 'date'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        $this->projects->updateHeader($bom, $data);

        return back()->with('success', '工程信息已更新。');
    }

    public function validateBom(BomHeader $bom): RedirectResponse
    {
        try {
            $errors = $this->projects->validate($bom);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return $errors === []
            ? back()->with('success', '校验通过，已写入校验和，可以发布或提交评审。')
            : back()->with('error', '校验未通过：' . implode(' ', array_slice($errors, 0, 5)));
    }

    public function review(BomHeader $bom): RedirectResponse
    {
        try {
            $this->projects->submitReview($bom);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', '已提交评审。');
    }

    public function release(BomHeader $bom): RedirectResponse
    {
        try {
            $this->projects->release($bom);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'BOM 已发布，工程转为只读；后续变更请走 ECN。');
    }

    public function reopen(BomHeader $bom): RedirectResponse
    {
        try {
            $this->projects->reopen($bom);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', '已退回草稿，修改后需要重新校验。');
    }

    public function archive(BomHeader $bom): RedirectResponse
    {
        $this->projects->archive($bom);

        return back()->with('success', '工程已归档。');
    }

    public function snapshot(BomHeader $bom): RedirectResponse
    {
        $snapshot = $this->snapshots->create($bom, (string) $bom->version . '-' . now()->format('YmdHis'));

        return back()->with('success', '已生成版本快照 ' . $snapshot->version . '（只读）。');
    }

    /**
     * 层级树：按 parent_id 组树，孤儿行按根节点展示。
     */
    protected function buildTree($lines): array
    {
        $byParent = [];
        $ids = $lines->pluck('id')->all();

        foreach ($lines as $line) {
            $parentId = $line->parent_id && in_array($line->parent_id, $ids, true) ? $line->parent_id : 0;
            $byParent[$parentId][] = $line;
        }

        $build = function (int $parentId, int $depth = 1) use (&$build, $byParent): array {
            $nodes = [];
            foreach ($byParent[$parentId] ?? [] as $line) {
                $nodes[] = ['line' => $line, 'depth' => $depth, 'children' => $build($line->id, $depth + 1)];
            }

            return $nodes;
        };

        return $build(0);
    }
}
