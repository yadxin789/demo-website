<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomAlternateGroup;
use App\Modules\Erp\Models\Bom\BomAlternateItem;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Services\Bom\BomProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** 替代料组：主料 + 备料（完全替代 / 有限替代），有限替代必须写适用条件。 */
class BomAlternateController extends Controller
{
    public function __construct(
        protected BomProjectService $projects,
    ) {
    }

    public function storeGroup(Request $request, BomHeader $bom): RedirectResponse
    {
        $this->projects->assertEditable($bom);

        $data = $request->validate([
            'material_id' => ['required', 'exists:erp.materials,id'],
            'title' => ['nullable', 'string', 'max:128'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $group = BomAlternateGroup::create([
            'bom_header_id' => $bom->id,
            'material_id' => $data['material_id'],
            'title' => $data['title'] ?: (Material::query()->find($data['material_id'])->name . ' 替代组'),
            'note' => $data['note'] ?? null,
        ]);

        BomAlternateItem::create([
            'group_id' => $group->id,
            'material_id' => $group->material_id,
            'is_primary' => true,
            'level' => BomAlternateItem::LEVEL_FULL,
            'priority' => 1,
        ]);

        return redirect()->route('erp.bom.projects.show', ['bom' => $bom, 'tab' => 'alternates'])
            ->with('success', '替代组已创建，请继续添加备料。');
    }

    public function storeItem(Request $request, BomAlternateGroup $group): RedirectResponse
    {
        $header = $group->header;
        $this->projects->assertEditable($header);

        $data = $request->validate([
            'material_id' => ['nullable', 'exists:erp.materials,id'],
            'mpn' => ['nullable', 'string', 'max:191'],
            'level' => ['required', 'in:full,limited'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:99'],
            'condition' => ['nullable', 'string', 'max:255'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($data['material_id']) && empty($data['mpn'])) {
            return back()->with('error', '备料必须选择内部料号或填写外部型号。');
        }

        if ($data['level'] === BomAlternateItem::LEVEL_LIMITED && empty($data['condition'])) {
            return back()->with('error', '有限替代必须填写适用条件。');
        }

        BomAlternateItem::create([
            'group_id' => $group->id,
            'material_id' => $data['material_id'] ?? null,
            'mpn' => $data['mpn'] ?? null,
            'level' => $data['level'],
            'priority' => $data['priority'] ?? ((int) $group->items()->max('priority') + 1),
            'condition' => $data['condition'] ?? null,
            'review_note' => $data['review_note'] ?? null,
        ]);

        return redirect()->route('erp.bom.projects.show', ['bom' => $header, 'tab' => 'alternates'])
            ->with('success', '备料已加入替代组。');
    }

    public function destroyGroup(BomAlternateGroup $group): RedirectResponse
    {
        $header = $group->header;

        if ($header === null) {
            return back()->with('error', '替代组不存在。');
        }

        try {
            $this->projects->assertEditable($header);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $group->items()->delete();
        $group->delete();

        return redirect()->route('erp.bom.projects.show', ['bom' => $header, 'tab' => 'alternates'])
            ->with('success', '替代组已删除。');
    }

    public function destroyItem(BomAlternateItem $alternate): RedirectResponse
    {
        $group = $alternate->group;
        $header = $group?->header;

        if ($header === null) {
            return back()->with('error', '替代组不存在。');
        }

        try {
            $this->projects->assertEditable($header);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($alternate->is_primary) {
            return back()->with('error', '主料行不能删除，请删除整组。');
        }

        $alternate->delete();

        return redirect()->route('erp.bom.projects.show', ['bom' => $header, 'tab' => 'alternates'])
            ->with('success', '备料已移除。');
    }
}
