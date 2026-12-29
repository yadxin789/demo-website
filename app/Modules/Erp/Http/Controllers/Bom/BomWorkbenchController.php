<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomDocument;
use App\Modules\Erp\Models\Bom\BomEcnRecord;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomQuoteTier;
use App\Modules\Erp\Services\Bom\BomCostService;
use App\Modules\Erp\Services\Bom\BomHealthService;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\View\View;

/** BOM 工作台：六类分布、工程状态、缺价与健康问题、待办 ECN、最近改动。 */
class BomWorkbenchController extends Controller
{
    public function __construct(
        protected BomCostService $cost,
        protected BomHealthService $health,
    ) {
    }

    public function index(): View
    {
        $boms = BomHeader::query()->with(['product', 'owner'])->withCount('lines')->orderByDesc('updated_at')->limit(8)->get();

        $categoryCounts = BomLine::query()
            ->selectRaw('category, count(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all();

        $totalLines = array_sum($categoryCounts);
        $missingPrice = BomLine::query()
            ->where(function ($query): void {
                $query->whereNull('unit_price')->orWhere('unit_price', 0);
            })
            ->whereNotExists(function ($query): void {
                $query->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('bom_quote_tiers')
                    ->whereColumn('bom_quote_tiers.material_id', 'bom_lines.material_id');
            })
            ->count();

        $kpis = [
            'projects' => BomHeader::query()->count(),
            'released' => BomHeader::query()->where('status', BomHeader::STATUS_RELEASED)->count(),
            'items' => $totalLines,
            'missing_price' => $missingPrice,
            'pending_ecn' => BomEcnRecord::query()->where('status', BomEcnRecord::STATUS_PENDING)->count(),
            'documents' => BomDocument::query()->where('is_void', false)->count(),
            'quote_tiers' => BomQuoteTier::query()->count(),
        ];

        $focus = BomHeader::query()->with('product')->whereIn('status', [BomHeader::STATUS_DRAFT, BomHeader::STATUS_REVIEW])->orderByDesc('updated_at')->first();
        $issues = $focus ? $this->health->check($focus) : [];
        $focusCost = $focus ? $this->cost->total($focus) : null;

        return view('erp::bom.workbench', [
            'kpis' => $kpis,
            'boms' => $boms,
            'categoryCounts' => $categoryCounts,
            'categoryLabels' => BomCatalog::CATEGORY_LABELS,
            'pendingEcns' => BomEcnRecord::query()->with(['header', 'actor'])->where('status', BomEcnRecord::STATUS_PENDING)->orderByDesc('id')->limit(6)->get(),
            'recentDocuments' => BomDocument::query()->with('header')->where('is_void', false)->orderByDesc('id')->limit(6)->get(),
            'focus' => $focus,
            'focusIssues' => array_slice($issues, 0, 6),
            'focusHealth' => $this->health->summary($issues),
            'focusCost' => $focusCost,
        ]);
    }
}
