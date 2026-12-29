<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Services\Bom\BomEngineeringImportService;
use App\Modules\Erp\Services\Bom\BomProjectService;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** 六类子表导入向导：上传 → 列对位与归类预览 → 确认入工程。 */
class BomEngineeringImportController extends Controller
{
    public function __construct(
        protected BomEngineeringImportService $imports,
        protected BomProjectService $projects,
    ) {
    }

    public function create(BomHeader $bom): View
    {
        return view('erp::bom.import.upload', [
            'bom' => $bom,
            'categories' => BomCatalog::CATEGORY_LABELS,
        ]);
    }

    public function stage(Request $request, BomHeader $bom): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:electronic,plastic,hardware,assembly,auxiliary,packaging'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        try {
            $this->projects->assertEditable($bom);
            $token = $this->imports->stage($request->file('file'), $data['category']);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('erp.bom.import.engineering.preview', ['bom' => $bom, 'token' => $token]);
    }

    public function preview(Request $request, BomHeader $bom, string $token): View
    {
        $entry = $this->imports->staged($token);

        if (! $entry) {
            return view('erp::bom.import.preview', ['bom' => $bom, 'missing' => true, 'token' => $token]);
        }

        $category = (string) ($request->query('category') ?: $entry['category']);
        $tool = $request->query('tool');
        $mapping = (array) $request->query('mapping', []);

        try {
            $info = $this->imports->preview($this->imports->absolutePath($token), $category, $mapping, $tool);
        } catch (RuntimeException $exception) {
            return view('erp::bom.import.preview', ['bom' => $bom, 'missing' => true, 'message' => $exception->getMessage(), 'token' => $token]);
        }

        return view('erp::bom.import.preview', [
            'bom' => $bom,
            'token' => $token,
            'file' => $entry,
            'category' => $category,
            'categories' => BomCatalog::CATEGORY_LABELS,
            'info' => $info,
            'profiles' => BomCatalog::profiles(BomCatalog::fields()[$category]['family'] ?? 'generic'),
        ]);
    }

    public function confirm(Request $request, BomHeader $bom, string $token): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:electronic,plastic,hardware,assembly,auxiliary,packaging'],
            'tool' => ['nullable', 'string', 'max:32'],
            'mapping' => ['nullable', 'array'],
            'create_materials' => ['nullable'],
        ]);

        try {
            $this->projects->assertEditable($bom);
            $stats = $this->imports->import(
                $bom,
                $this->imports->absolutePath($token),
                $data['category'],
                (array) ($data['mapping'] ?? []),
                ['tool' => $data['tool'] ?? 'generic', 'create_materials' => $request->boolean('create_materials')]
            );
            $this->imports->forget($token);
        } catch (RuntimeException $exception) {
            return redirect()->route('erp.bom.projects.show', ['bom' => $bom, 'tab' => $data['category']])
                ->with('error', $exception->getMessage());
        }

        $message = "导入完成：成功 {$stats['imported']} 行，跳过 {$stats['skipped']} 行，自动建料号 {$stats['created_materials']} 个。";
        if ($stats['errors'] !== []) {
            $message .= ' 跳过原因：' . implode('；', array_slice($stats['errors'], 0, 3));
        }

        return redirect()->route('erp.bom.projects.show', ['bom' => $bom, 'tab' => $data['category']])
            ->with($stats['imported'] > 0 ? 'success' : 'error', $message);
    }
}
