<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Services\Bom\BomProjectService;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** BOM 条目：六类子表的新增/修改/删除，以及物料选择器的联想查询。 */
class BomItemController extends Controller
{
    public function __construct(
        protected BomProjectService $projects,
    ) {
    }

    public function store(Request $request, BomHeader $bom): RedirectResponse
    {
        $data = $request->except(['_token']);
        $category = (string) ($data['category'] ?? 'electronic');
        $data['category'] = $category;

        try {
            $this->projects->addLine($bom, $data);
        } catch (RuntimeException $exception) {
            return redirect()->route('erp.bom.projects.show', ['bom' => $bom, 'tab' => $category])
                ->with('error', $exception->getMessage())
                ->withInput();
        }

        return redirect()->route('erp.bom.projects.show', ['bom' => $bom, 'tab' => $category])
            ->with('success', '条目已添加。');
    }

    public function update(Request $request, BomLine $item): RedirectResponse
    {
        $data = $request->except(['_token', '_method']);
        $category = (string) ($data['category'] ?? $item->category);

        try {
            $this->projects->updateLine($item, $data);
        } catch (RuntimeException $exception) {
            return redirect()->route('erp.bom.projects.show', ['bom' => $item->bom_header_id, 'tab' => $item->category])
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('erp.bom.projects.show', ['bom' => $item->bom_header_id, 'tab' => $category])
            ->with('success', '条目已更新。');
    }

    public function destroy(BomLine $item): RedirectResponse
    {
        $headerId = $item->bom_header_id;
        $category = $item->category;

        try {
            $this->projects->deleteLine($item);
        } catch (RuntimeException $exception) {
            return redirect()->route('erp.bom.projects.show', ['bom' => $headerId, 'tab' => $category])
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('erp.bom.projects.show', ['bom' => $headerId, 'tab' => $category])
            ->with('success', '条目已删除，行号已重排。');
    }

    /** 物料联想：返回 JSON，供新增/编辑表单的料号选择器使用。 */
    public function searchMaterials(Request $request): JsonResponse
    {
        $keyword = (string) $request->query('q', '');

        return response()->json(['data' => $this->projects->searchMaterials($keyword, 15)]);
    }

    /** 六类子表的字段字典（前端切子表时按需拉取，避免整页塞满六套表头）。 */
    public function fields(string $category): JsonResponse
    {
        if (! isset(BomCatalog::CATEGORY_LABELS[$category])) {
            return response()->json(['message' => '未知子表'], 404);
        }

        return response()->json([
            'category' => $category,
            'fields' => BomCatalog::writableFields($category),
            'subcategories' => BomCatalog::subcategoryOptions($category),
        ]);
    }
}
