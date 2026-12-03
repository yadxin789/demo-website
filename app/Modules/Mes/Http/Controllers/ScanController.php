<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\Lot;
use App\Modules\Mes\Models\ScanEvent;
use App\Modules\Mes\Services\MesScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 扫码采集（MES，2026-12-03 P0 条码/RFID 采集的第一步）。
 *
 * index   ：扫码工作台，摄像头 / 扫码枪 / 手输都能进，解析完给快捷动作
 * resolve ：AJAX 解析（给页面实时回显，也方便以后接 PDA）
 * bind    ：父子批次绑定，写回 lots.parent_lot_no（沿用现有追溯链）
 *
 * 只做采集与跳转，不在本页直接写报工/领料/入库业务数据，
 * 避免和既有 service 的校验逻辑重复。
 */
class ScanController extends Controller
{
    public function __construct(private readonly MesScanService $scan)
    {
    }

    public function index(Request $request): View
    {
        $code = trim((string) $request->query('code', ''));
        $type = trim((string) $request->query('type', ''));

        $hit = null;
        if ($code !== '') {
            if ($type !== '') {
                $code = $type . ':' . $code;
            }
            $hit = $this->scan->resolveAndRecord($code, 'resolve', auth('mes')->id());
        }

        $recent = ScanEvent::query()
            ->with('user:id,name')
            ->recent(15)
            ->get();

        return view('mes::scan.index', [
            'code' => $code,
            'hit' => $hit,
            'recent' => $recent,
            'stat' => [
                'today' => ScanEvent::query()->whereDate('created_at', now()->toDateString())->count(),
                'orders' => ScanEvent::query()->where('code_type', 'work_order')->count(),
                'lots' => ScanEvent::query()->where('code_type', 'lot')->count(),
                'materials' => ScanEvent::query()->where('code_type', 'material')->count(),
            ],
            'recentLots' => Lot::query()
                ->with('material:id,code,name,unit')
                ->latest('id')
                ->limit(8)
                ->get(['id', 'lot_no', 'material_id', 'qty', 'parent_lot_no']),
        ]);
    }

    /** 解析接口（JSON），供扫码枪/摄像头即时回显 */
    public function resolve(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:200']]);
        $hit = $this->scan->resolveAndRecord($data['code'], 'lookup', auth('mes')->id());

        return response()->json($hit);
    }

    /** 父子批次绑定：子批次记父批次，形成追溯链 */
    public function bind(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'parent_code' => ['required', 'string', 'max:120'],
            'child_code' => ['required', 'string', 'max:120'],
        ], [], ['parent_code' => '父批次', 'child_code' => '子批次']);

        $parent = $this->scan->resolve($data['parent_code']);
        $child = $this->scan->resolve($data['child_code']);

        if ($parent['code_type'] !== 'lot' || $child['code_type'] !== 'lot') {
            return redirect()->route('mes.scan.index')->withInput()->with('error', '父、子两个码都必须是已存在的批次号（LOT-…）。');
        }

        $parentLot = Lot::query()->whereKey($parent['ref_id'])->first();
        $childLot = Lot::query()->whereKey($child['ref_id'])->first();

        if (! $parentLot || ! $childLot) {
            return redirect()->route('mes.scan.index')->withInput()->with('error', '批次不存在，请核对。');
        }

        if ($parentLot->lot_no === $childLot->lot_no) {
            return redirect()->route('mes.scan.index')->withInput()->with('error', '父批次和子批次不能是同一批。');
        }

        // 防止成环：父批次的祖先链里不能出现子批次
        $cursor = $parentLot;
        $hops = 0;
        while ($cursor && $cursor->parent_lot_no !== null && $hops < 50) {
            if ($cursor->parent_lot_no === $childLot->lot_no) {
                return redirect()->route('mes.scan.index')->withInput()->with('error', '绑定会形成循环追溯链，已拒绝。');
            }
            $cursor = Lot::query()->where('lot_no', $cursor->parent_lot_no)->first();
            $hops++;
        }

        $childLot->parent_lot_no = $parentLot->lot_no;
        $childLot->save();

        $this->scan->record([
            'code' => $childLot->lot_no,
            'code_type' => 'lot',
            'ref_type' => 'lot',
            'ref_id' => (int) $childLot->id,
            'payload' => ['parent' => $parentLot->lot_no, 'child' => $childLot->lot_no],
        ], 'bind', auth('mes')->id());

        return redirect()
            ->route('mes.scan.index', ['code' => 'LOT:' . $childLot->lot_no])
            ->with('status', sprintf('已把 %s 记为 %s 的子批次。', $childLot->lot_no, $parentLot->lot_no));
    }
}

