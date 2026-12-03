<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Factory;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionLine;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\Workshop;
use App\Modules\Mes\Services\OrgScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 多工厂 / 多车间 / 多产线（MES P1-05）。
 *
 * 组织树、范围内 KPI、组织维护、工作中心归属，以及全局“组织视角”切换。
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly OrgScope $scope) {}

    public function index(): View
    {
        $factories = Factory::query()
            ->with(['workshops' => fn ($q) => $q->with(['lines.workCenters', 'workCenters'])])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $centerCount = 0;
        foreach ($factories as $factory) {
            $factoryCenters = $factory->workCenters->pluck('id');
            $factory->setAttribute('center_count', $factoryCenters->count());
            $factory->setAttribute('line_count', $factory->workshops->sum(fn ($w) => $w->lines->count()));
            $factory->setAttribute('open_orders', WorkOrder::query()
                ->where('factory_id', $factory->id)
                ->whereIn('status', ['released', 'in_progress'])
                ->count());
            $factory->setAttribute('equipment_count', Equipment::query()
                ->whereIn('work_center_id', $factoryCenters)
                ->count());
            $factory->setAttribute('pending_inspections', Inspection::query()
                ->whereNull('result')
                ->whereHas('workOrder', fn ($q) => $q->where('factory_id', $factory->id))
                ->count());

            foreach ($factory->workshops as $workshop) {
                $ids = $workshop->workCenters->pluck('id');
                $workshop->setAttribute('center_count', $ids->count());
                $workshop->setAttribute('open_orders', WorkOrder::query()
                    ->whereHas('operations.workCenter', fn ($q) => $q->whereIn('id', $ids))
                    ->whereIn('status', ['released', 'in_progress'])
                    ->count());
                $workshop->setAttribute('equipment_count', Equipment::query()->whereIn('work_center_id', $ids)->count());

                foreach ($workshop->lines as $line) {
                    $lineCenters = $line->workCenters->pluck('id');
                    $line->setAttribute('center_count', $lineCenters->count());
                    $line->setAttribute('open_orders', WorkOrder::query()
                        ->whereHas('operations.workCenter', fn ($q) => $q->whereIn('id', $lineCenters))
                        ->whereIn('status', ['released', 'in_progress'])
                        ->count());
                    $line->setAttribute('capacity', $line->capacity ?: $line->workCenters->sum('daily_capacity'));
                    $centerCount += $lineCenters->count();
                }
            }
        }

        $centers = WorkCenter::query()
            ->with(['line:id,code,name,workshop_id', 'line.workshop:id,code,name,factory_id', 'factory:id,code,name'])
            ->orderBy('code')
            ->get();

        return view('mes::organization.index', [
            'factories' => $factories,
            'centers' => $centers,
            'lines' => ProductionLine::query()->with('workshop:id,name')->orderBy('id')->get(),
            'workshops' => Workshop::query()->with('factory:id,name')->orderBy('id')->get(),
            'factoryOptions' => Factory::query()->orderBy('sort')->get(['id', 'name']),
            'scopeStats' => $this->scope->stats(),
            'totals' => [
                'factories' => $factories->count(),
                'workshops' => $factories->sum(fn ($f) => $f->workshops->count()),
                'lines' => $factories->sum(fn ($f) => $f->workshops->sum(fn ($w) => $w->lines->count())),
                'centers' => $centerCount,
            ],
            'canManage' => auth('mes')->user()?->hasPermissionTo('org.manage', 'mes') ?? false,
            'orgLabel' => $this->scope->label(),
            'orgScoped' => $this->scope->hasScope(),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $scope = (string) $request->input('scope', 'all');
        if ($scope === 'all') {
            session()->forget(OrgScope::SESSION_KEY);

            return back()->with('status', '组织视角已切回全部工厂。');
        }

        if (! preg_match('/^(factory|workshop|line):(\d+)$/', $scope, $m)) {
            return back()->with('error', '组织视角参数无效。');
        }

        $id = (int) $m[2];
        $exists = match ($m[1]) {
            'factory' => Factory::query()->whereKey($id)->exists(),
            'workshop' => Workshop::query()->whereKey($id)->exists(),
            'line' => ProductionLine::query()->whereKey($id)->exists(),
        };
        if (! $exists) {
            return back()->with('error', '所选组织不存在。');
        }

        session([OrgScope::SESSION_KEY => $m[1].':'.$id]);

        return back()->with('status', '组织视角已切换。');
    }

    public function storeFactory(Request $request): RedirectResponse
    {
        Factory::query()->create($this->factoryData($request));

        return back()->with('status', '工厂已新增。');
    }

    public function updateFactory(Request $request, Factory $factory): RedirectResponse
    {
        $factory->fill($this->factoryData($request, $factory->id))->save();

        return back()->with('status', '工厂已更新。');
    }

    public function storeWorkshop(Request $request): RedirectResponse
    {
        Workshop::query()->create($this->workshopData($request));

        return back()->with('status', '车间已新增。');
    }

    public function updateWorkshop(Request $request, Workshop $workshop): RedirectResponse
    {
        $workshop->fill($this->workshopData($request, $workshop->id))->save();

        return back()->with('status', '车间已更新。');
    }

    public function storeLine(Request $request): RedirectResponse
    {
        ProductionLine::query()->create($this->lineData($request));

        return back()->with('status', '产线已新增。');
    }

    public function updateLine(Request $request, ProductionLine $line): RedirectResponse
    {
        $line->fill($this->lineData($request, $line->id))->save();

        return back()->with('status', '产线已更新。');
    }

    public function assignCenter(Request $request, WorkCenter $center): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer', 'exists:mes.production_lines,id'],
        ], [], ['line_id' => '产线']);

        $line = ProductionLine::query()->with('workshop.factory')->findOrFail((int) $data['line_id']);
        $center->fill([
            'factory_id' => $line->workshop?->factory_id,
            'workshop_id' => $line->workshop_id,
            'line_id' => $line->id,
            'workshop' => $line->name,
        ])->save();

        return back()->with('status', "工作中心 {$center->code} 已归到 {$line->name}。");
    }

    public function toggle(string $type, int $id): RedirectResponse
    {
        $model = match ($type) {
            'factory' => Factory::query()->findOrFail($id),
            'workshop' => Workshop::query()->findOrFail($id),
            'line' => ProductionLine::query()->findOrFail($id),
        };

        $model->status = $model->status === 'active' ? 'disabled' : 'active';
        $model->save();

        return back()->with('status', "{$model->name} 已".($model->status === 'active' ? '启用' : '停用').'。');
    }

    /** @return array<string, mixed> */
    private function factoryData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('mes.factories', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:200'],
            'manager' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ], [], ['code' => '工厂编码', 'name' => '工厂名称']);
    }

    /** @return array<string, mixed> */
    private function workshopData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'factory_id' => ['required', 'integer', 'exists:mes.factories,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('mes.workshops', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:120'],
            'manager' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ], [], ['factory_id' => '所属工厂', 'code' => '车间编码', 'name' => '车间名称']);
    }

    /** @return array<string, mixed> */
    private function lineData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'workshop_id' => ['required', 'integer', 'exists:mes.workshops,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('mes.production_lines', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:120'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ], [], ['workshop_id' => '所属车间', 'code' => '产线编码', 'name' => '产线名称']);
    }
}
