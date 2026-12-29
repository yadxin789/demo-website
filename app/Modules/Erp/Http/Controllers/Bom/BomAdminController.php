<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomCategory;
use App\Modules\Erp\Models\Bom\BomCodeRule;
use App\Modules\Erp\Models\Bom\BomSetting;
use App\Modules\Erp\Models\Bom\BomTemplate;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** BOM 管理端：设置项、分类目录、料号编码规则、物料模板（DSL）。 */
class BomAdminController extends Controller
{
    public function settings(): View
    {
        $settings = [];
        foreach (array_keys(BomSetting::DEFAULTS) as $key) {
            $settings[$key] = BomSetting::get($key, '');
        }

        return view('erp::bom.admin.settings', ['settings' => $settings]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        foreach (array_keys(BomSetting::DEFAULTS) as $key) {
            if (str_starts_with($key, 'features.')) {
                BomSetting::put($key, $request->boolean($key) ? '1' : '0');
                continue;
            }

            if ($request->has($key)) {
                BomSetting::put($key, (string) $request->input($key));
            }
        }

        return back()->with('success', '设置已保存。');
    }

    public function categories(): View
    {
        $custom = BomCategory::query()->orderBy('sort_order')->get();

        return view('erp::bom.admin.categories', [
            'catalog' => BomCatalog::catalog(),
            'custom' => $custom,
            'majors' => collect(BomCatalog::catalog())->mapWithKeys(fn (array $row): array => [$row[0] => $row[1]])->all(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'major_code' => ['required', 'string', 'max:8'],
            'major_name' => ['required', 'string', 'max:32'],
            'mid_code' => ['nullable', 'string', 'max:8'],
            'mid_name' => ['nullable', 'string', 'max:64'],
            'small_code' => ['nullable', 'string', 'max:8'],
            'small_name' => ['nullable', 'string', 'max:64'],
        ]);

        $path = implode('/', array_filter([$data['major_code'], $data['mid_code'] ?? null, $data['small_code'] ?? null]));

        BomCategory::create($data + [
            'path' => $path,
            'sort_order' => (int) BomCategory::query()->max('sort_order') + 1,
            'is_custom' => true,
        ]);

        return back()->with('success', '分类节点已新增：' . $path);
    }

    public function destroyCategory(BomCategory $category): RedirectResponse
    {
        if (! $category->is_custom) {
            return back()->with('error', '内置分类不可删除。');
        }

        $category->delete();

        return back()->with('success', '自定义分类已删除。');
    }

    public function coding(): View
    {
        return view('erp::bom.admin.coding', [
            'rules' => BomCodeRule::query()->orderBy('major_code')->get(),
            'majors' => collect(BomCatalog::catalog())->mapWithKeys(fn (array $row): array => [$row[0] => $row[1]])->all(),
        ]);
    }

    public function updateRule(Request $request, BomCodeRule $rule): RedirectResponse
    {
        $data = $request->validate([
            'prefix' => ['required', 'string', 'max:16'],
            'digits' => ['required', 'integer', 'min:3', 'max:10'],
            'next_seq' => ['required', 'integer', 'min:1'],
        ]);

        $rule->forceFill($data)->save();

        return back()->with('success', '编码规则已更新。');
    }

    public function templates(): View
    {
        return view('erp::bom.admin.templates', [
            'templates' => BomTemplate::query()->orderByDesc('is_builtin')->orderBy('name')->get(),
            'categories' => BomCatalog::CATEGORY_LABELS,
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'category_key' => ['nullable', 'string', 'max:64'],
            'version' => ['nullable', 'string', 'max:16'],
            'schema' => ['required', 'string'],
        ]);

        $schema = json_decode($data['schema'], true);
        if (! is_array($schema) || ! isset($schema['fields'])) {
            return back()->with('error', '模板 JSON 必须包含 fields 数组。');
        }

        BomTemplate::create([
            'name' => $data['name'],
            'category_key' => $data['category_key'] ?? null,
            'version' => $data['version'] ?? '1.0.0',
            'schema' => $schema,
            'meta' => ['author' => auth()->user()?->name, 'source' => 'custom'],
            'is_builtin' => false,
        ]);

        return back()->with('success', '模板已保存。');
    }

    public function validateTemplate(Request $request, BomTemplate $template): RedirectResponse
    {
        $parameters = json_decode((string) $request->input('parameters', '{}'), true);

        if (! is_array($parameters)) {
            return back()->with('error', '参数 JSON 格式不正确。');
        }

        $result = $template->validateParameters($parameters);

        if ($result['errors'] !== []) {
            return back()->with('error', '校验失败：' . implode('；', $result['errors']));
        }

        return back()->with('success', $result['warnings'] === []
            ? '参数校验通过。'
            : '参数校验通过，告警：' . implode('；', $result['warnings']));
    }
}
