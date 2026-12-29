<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomAlternateGroup;
use App\Modules\Erp\Models\Bom\BomDocument;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomQuoteTier;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 物料库：按六类筛选，展示被哪些工程引用、阶梯价、替代关系与文档。 */
class BomMaterialController extends Controller
{
    public function index(Request $request): View
    {
        $query = Material::query()->withCount(['mpns']);

        if ($major = $request->query('major')) {
            $query->where('category_code', $major);
        }

        if ($keyword = trim((string) $request->query('keyword'))) {
            $query->where(function ($builder) use ($keyword): void {
                $builder->where('material_code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhere('spec', 'like', "%{$keyword}%");
            });
        }

        $materials = $query->orderBy('material_code')->paginate(20)->withQueryString();
        $ids = $materials->pluck('id')->all();

        $usage = BomLine::query()->selectRaw('material_id, count(*) as total, sum(qty_per) as qty')
            ->whereIn('material_id', $ids)->groupBy('material_id')
            ->get()->keyBy('material_id');

        $tiers = BomQuoteTier::query()->selectRaw('material_id, count(*) as total, min(unit_price) as min_price')
            ->whereIn('material_id', $ids)->groupBy('material_id')
            ->get()->keyBy('material_id');

        return view('erp::bom.materials.index', [
            'materials' => $materials,
            'majors' => collect(BomCatalog::catalog())->mapWithKeys(fn (array $row): array => [$row[0] => $row[1]])->all(),
            'usage' => $usage,
            'tiers' => $tiers,
        ]);
    }

    public function show(Material $material): View
    {
        return view('erp::bom.materials.show', [
            'material' => $material->load(['mpns.supplier', 'category']),
            'usages' => BomLine::query()->with(['bomHeader.product'])
                ->where('material_id', $material->id)->orderByDesc('id')->limit(30)->get(),
            'quoteTiers' => BomQuoteTier::query()->with('supplier')->where('material_id', $material->id)->orderBy('moq')->get(),
            'documents' => BomDocument::query()->where('material_id', $material->id)->where('is_void', false)->get(),
            'alternateGroups' => BomAlternateGroup::query()->with(['header', 'items.material'])->where('material_id', $material->id)->get(),
            'categoryLabels' => BomCatalog::CATEGORY_LABELS,
        ]);
    }

    public function storeTier(Request $request, Material $material): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['nullable', 'exists:erp.suppliers,id'],
            'spn' => ['nullable', 'string', 'max:191'],
            'moq' => ['required', 'numeric', 'min:0.0001'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        BomQuoteTier::create($data + ['material_id' => $material->id]);

        return back()->with('success', '阶梯报价已新增。');
    }

    public function destroyTier(BomQuoteTier $tier): RedirectResponse
    {
        $tier->delete();

        return back()->with('success', '阶梯报价已删除。');
    }
}
