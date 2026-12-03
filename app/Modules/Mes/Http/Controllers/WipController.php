<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Services\OrgScope;
use App\Modules\Mes\Services\WipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 在制品（WIP）台账（MES P1-03）。
 *
 * 列表实时算，不落明细；每日汇总快照单独存，用于 7 日趋势。
 */
class WipController extends Controller
{
    public function __construct(
        private readonly WipService $wip,
        private readonly OrgScope $scope,
    ) {}

    public function index(Request $request): View
    {
        $all = $this->wip->rows();

        // 组织视角：WIP 是工序级数据，统一按工序工作中心所属组织过滤。
        if ($this->scope->hasScope()) {
            $centerIds = $this->scope->centerIds();
            $all = $all->whereIn('work_center_id', $centerIds)->values();
        }

        $stat = $this->wip->stats($all);

        $center = trim((string) $request->query('center', ''));
        $overdueOnly = $request->boolean('overdue');
        $q = trim((string) $request->query('q', ''));

        $rows = $all
            ->when($center !== '', fn ($c) => $c->where('work_center_code', $center))
            ->when($overdueOnly, fn ($c) => $c->where('overdue', true))
            ->when($q !== '', function ($c) use ($q) {
                $needle = mb_strtolower($q);

                return $c->filter(fn (array $r) => str_contains(mb_strtolower((string) $r['order_no']), $needle)
                    || str_contains(mb_strtolower((string) $r['product_name']), $needle)
                    || str_contains(mb_strtolower((string) $r['op_name']), $needle));
            })
            ->values();

        if ($this->scope->hasScope()) {
            // 有组织视角时，筛选器列出该组织全部工作中心，即使当前没有 WIP。
            $centers = WorkCenter::query()
                ->whereIn('id', $this->scope->centerIds())
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn ($wc) => ['code' => $wc->code, 'name' => $wc->name]);
        } else {
            $centers = $all->pluck('work_center_code')
                ->filter()
                ->unique()
                ->map(fn (string $code) => [
                    'code' => $code,
                    'name' => $all->firstWhere('work_center_code', $code)['work_center'] ?? $code,
                ]);
        }
        $centers = $centers->values();

        $snapshots = $this->wip->trend(7)->keyBy(fn ($s) => $s->snapshot_date->toDateString());
        $trend = collect(range(6, 0))->map(function (int $back) use ($snapshots) {
            $date = today()->subDays($back);
            $snap = $snapshots->get($date->toDateString());

            return [
                'date' => $date,
                'label' => $date->format('m-d'),
                'qty' => $snap?->wip_qty,
                'overdue' => $snap?->overdue_ops,
                'has' => $snap !== null,
            ];
        });

        return view('mes::wip.index', [
            'stat' => $stat,
            'rows' => $rows,
            'allCount' => $all->count(),
            'centers' => $centers,
            'center' => $center,
            'overdueOnly' => $overdueOnly,
            'q' => $q,
            'trend' => $trend,
            'overdueHours' => WipService::OVERDUE_HOURS,
            'warnHours' => WipService::WARN_HOURS,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
            'canManage' => auth('mes')->user()?->hasPermissionTo('wip.manage', 'mes') ?? false,
        ]);
    }

    public function snapshot(): RedirectResponse
    {
        $snap = $this->wip->recordSnapshot();

        return back()->with('status', "已记录 {$snap->snapshot_date->format('Y-m-d')} WIP 快照：在制 {$snap->wip_qty} 件，超期 {$snap->overdue_ops} 道工序。");
    }
}
