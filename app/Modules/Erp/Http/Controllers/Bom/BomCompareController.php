<?php

namespace App\Modules\Erp\Http\Controllers\Bom;

use App\Modules\Erp\Http\Controllers\Controller;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomSnapshot;
use App\Modules\Erp\Services\Bom\BomCompareService;
use App\Modules\Erp\Services\Bom\BomSnapshotService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 版本对比：默认"上一版快照 ↔ 当前清单"，也可指定两个快照。 */
class BomCompareController extends Controller
{
    public function __construct(
        protected BomCompareService $compare,
        protected BomSnapshotService $snapshots,
    ) {
    }

    public function index(Request $request, BomHeader $bom): View
    {
        $snapshots = $bom->snapshots()->orderByDesc('id')->get();
        $fromId = (int) $request->query('from', (string) ($snapshots->get(1)->id ?? $snapshots->first()->id ?? 0));
        $toId = (int) $request->query('to', '0');

        $from = $snapshots->firstWhere('id', $fromId);
        $toSnapshot = $toId > 0 ? $snapshots->firstWhere('id', $toId) : null;

        $diff = null;
        if ($from) {
            $diff = $this->compare->compare($from, $toSnapshot ?: $bom);
        }

        return view('erp::bom.compare', [
            'bom' => $bom,
            'snapshots' => $snapshots,
            'from' => $from,
            'toSnapshot' => $toSnapshot,
            'diff' => $diff,
            'integrity' => $from ? $this->snapshots->verifyIntegrity($from) : null,
        ]);
    }
}
