<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Services\Bom\BomExportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 导出中心：六套模板 × xlsx/csv；标签打印单独走打印视图。 */
class BomExportController extends Controller
{
    public function __construct(
        protected BomExportService $exports,
    ) {
    }

    public function index(Request $request): View
    {
        $boms = BomHeader::query()->with('product')->orderByDesc('id')->limit(100)->get();
        $current = $request->query('bom') ? $boms->firstWhere('id', (int) $request->query('bom')) : $boms->first();

        return view('erp::bom.exports.index', [
            'boms' => $boms,
            'current' => $current,
            'types' => $this->exports->types(),
        ]);
    }

    public function download(Request $request, BomHeader $bom, string $type)
    {
        abort_unless(array_key_exists($type, $this->exports->types()), 404);

        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return $this->exports->download($bom, $type, $format);
    }

    public function labels(Request $request, BomHeader $bom): View
    {
        $copies = max(1, min(5, (int) $request->query('copies', (string) \App\Modules\Erp\Models\Bom\BomSetting::get('labels.copies', '1'))));

        return view('erp::bom.labels.print', [
            'bom' => $bom,
            'labels' => $this->exports->labelRows($bom, $copies),
            'copies' => $copies,
        ]);
    }
}
