<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\Factory;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\ProductionLine;
use App\Modules\Mes\Models\WorkCenter;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;

/**
 * 组织视角（MES P1-05）。
 *
 * 会话里只存 `factory:{id}` / `workshop:{id}` / `line:{id}`，为空表示全部组织。
 * 列表页按视角过滤：工单看所属工厂；车间/产线看工序工作中心；设备看工作中心；
 * 检验单在工厂视角看工单所属工厂，在车间/产线视角看检验工序所在工作中心。
 */
class OrgScope
{
    public const SESSION_KEY = 'mes_org_scope';

    /** @var array{type:string, id:int, name:string, parent:string|null}|null */
    private ?array $selection = null;

    private bool $resolved = false;

    /** @return array{type:string, id:int, name:string, parent:string|null}|null */
    public function current(): ?array
    {
        if ($this->resolved) {
            return $this->selection;
        }
        $this->resolved = true;

        $raw = (string) session(self::SESSION_KEY, '');
        if (! preg_match('/^(factory|workshop|line):(\d+)$/', $raw, $m)) {
            return null;
        }

        $id = (int) $m[2];
        if ($m[1] === 'factory') {
            $node = Factory::query()->find($id);
            $this->selection = $node ? ['type' => 'factory', 'id' => $id, 'name' => $node->name, 'parent' => null] : null;
        } elseif ($m[1] === 'workshop') {
            $node = Workshop::query()->with('factory:id,name')->find($id);
            $this->selection = $node ? ['type' => 'workshop', 'id' => $id, 'name' => $node->name, 'parent' => $node->factory?->name] : null;
        } else {
            $node = ProductionLine::query()->with('workshop:id,name')->find($id);
            $this->selection = $node ? ['type' => 'line', 'id' => $id, 'name' => $node->name, 'parent' => $node->workshop?->name] : null;
        }

        if ($this->selection === null) {
            session()->forget(self::SESSION_KEY);
        }

        return $this->selection;
    }

    public function hasScope(): bool
    {
        return $this->current() !== null;
    }

    public function type(): ?string
    {
        return $this->current()['type'] ?? null;
    }

    public function id(): ?int
    {
        return $this->current()['id'] ?? null;
    }

    public function label(): string
    {
        $current = $this->current();
        if ($current === null) {
            return '全部工厂 · 全车间';
        }

        return $current['parent'] ? $current['parent'].' · '.$current['name'] : $current['name'];
    }

    public function shortLabel(): string
    {
        return $this->current()['name'] ?? '多工厂演示';
    }

    public function factoryId(): ?int
    {
        $current = $this->current();
        if ($current === null) {
            return null;
        }

        return match ($current['type']) {
            'factory' => $current['id'],
            'workshop' => Workshop::query()->whereKey($current['id'])->value('factory_id'),
            'line' => ProductionLine::query()->with('workshop:id,factory_id')->find($current['id'])?->workshop?->factory_id,
        };
    }

    public function optionValue(): string
    {
        $current = $this->current();

        return $current ? $current['type'].':'.$current['id'] : 'all';
    }

    /** @return array<int, int> */
    public function lineIds(): array
    {
        $current = $this->current();
        $q = ProductionLine::query();
        if ($current !== null) {
            match ($current['type']) {
                'factory' => $q->whereHas('workshop', fn (Builder $w) => $w->where('factory_id', $current['id'])),
                'workshop' => $q->where('workshop_id', $current['id']),
                'line' => $q->whereKey($current['id']),
            };
        }

        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, int> */
    public function centerIds(): array
    {
        $current = $this->current();
        if ($current === null) {
            return WorkCenter::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $q = WorkCenter::query();
        match ($current['type']) {
            'factory' => $q->where('factory_id', $current['id']),
            'workshop' => $q->where('workshop_id', $current['id']),
            'line' => $q->where('line_id', $current['id']),
        };

        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function applyWorkOrders(Builder $query): Builder
    {
        $query = app(DataScope::class)->applyWorkOrders($query);

        $current = $this->current();
        if ($current === null) {
            return $query;
        }

        if ($current['type'] === 'factory') {
            return $query->where('factory_id', $current['id']);
        }

        return $query->whereHas('operations.workCenter', fn (Builder $q) => $q->whereIn('id', $this->centerIds()));
    }

    public function applyEquipments(Builder $query): Builder
    {
        return $this->hasScope()
            ? $query->whereIn('work_center_id', $this->centerIds())
            : $query;
    }

    public function applyInspections(Builder $query): Builder
    {
        $query = app(DataScope::class)->applyInspections($query);

        $current = $this->current();
        if ($current === null) {
            return $query;
        }

        if ($current['type'] === 'factory') {
            return $query->whereHas('workOrder', fn (Builder $q) => $q->where('factory_id', $current['id']));
        }

        return $query->whereHas('operation.workCenter', fn (Builder $q) => $q->whereIn('id', $this->centerIds()));
    }

    /** @return array{centers:int, open_orders:int, equipments:int, pending_inspections:int} */
    public function stats(): array
    {
        $orders = $this->applyWorkOrders(WorkOrder::query());
        $equipments = $this->applyEquipments(Equipment::query());
        $inspections = $this->applyInspections(Inspection::query());

        return [
            'centers' => count($this->centerIds()),
            'open_orders' => (clone $orders)->whereIn('status', ['released', 'in_progress'])->count(),
            'equipments' => (clone $equipments)->count(),
            'pending_inspections' => (clone $inspections)->whereNull('result')->count(),
        ];
    }

    public function factories()
    {
        return Factory::query()->where('status', 'active')->with(['workshops.lines'])->orderBy('sort')->orderBy('id')->get();
    }

    public function workshops()
    {
        return Workshop::query()->where('status', 'active')->with('factory:id,code,name')->orderBy('factory_id')->orderBy('sort')->orderBy('id')->get();
    }

    public function lines()
    {
        return ProductionLine::query()->where('status', 'active')->with('workshop:id,code,name')->orderBy('workshop_id')->orderBy('sort')->orderBy('id')->get();
    }
}
