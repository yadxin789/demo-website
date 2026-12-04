<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * 用户数据范围（Sprint 1.5）。
 *
 * 与「组织视角 OrgScope」不同：OrgScope 是用户在页面上主动收窄的观察范围，
 * DataScope 是账号本身被授予的边界，不能通过切换视角绕过。
 *
 * 过滤顺序：工厂 → 车间 → 产线。车间/产线通过工单工序的工作中心落点判断。
 * admin 不受数据范围限制；未分配任何范围的账号按“全部”处理，避免演示站锁死。
 */
class DataScope
{
    public function __construct(private readonly ?User $user = null)
    {
    }

    public function user(): ?User
    {
        return $this->user ?? auth('mes')->user();
    }

    public function hasScope(): bool
    {
        $user = $this->user();

        return $user !== null
            && ! $user->hasRole('admin')
            && ($user->factory_id || $user->workshop_id || $user->line_id);
    }

    public function applyWorkOrders(Builder $query): Builder
    {
        $user = $this->user();
        if ($user === null || $user->hasRole('admin')) {
            return $query;
        }

        if ($user->factory_id) {
            $query->where('factory_id', $user->factory_id);
        }

        if ($user->workshop_id) {
            $query->whereHas('operations.workCenter', fn (Builder $q) => $q->where('workshop_id', $user->workshop_id));
        }

        if ($user->line_id) {
            $query->whereHas('operations.workCenter', fn (Builder $q) => $q->where('line_id', $user->line_id));
        }

        return $query;
    }

    public function applyInspections(Builder $query): Builder
    {
        $user = $this->user();
        if ($user === null || $user->hasRole('admin')) {
            return $query;
        }

        if (! $this->hasScope()) {
            return $query;
        }

        return $query->whereHas('workOrder', fn (Builder $q) => $this->applyWorkOrders($q));
    }

    public function applyEquipments(Builder $query): Builder
    {
        $user = $this->user();
        if ($user === null || $user->hasRole('admin')) {
            return $query;
        }

        if ($user->factory_id) {
            $query->whereHas('workCenter', fn (Builder $q) => $q->where('factory_id', $user->factory_id));
        }

        if ($user->workshop_id) {
            $query->whereHas('workCenter', fn (Builder $q) => $q->where('workshop_id', $user->workshop_id));
        }

        if ($user->line_id) {
            $query->whereHas('workCenter', fn (Builder $q) => $q->where('line_id', $user->line_id));
        }

        return $query;
    }

    public function canAccessWorkOrder(WorkOrder $order): bool    {
        $user = $this->user();
        if ($user === null || $user->hasRole('admin')) {
            return true;
        }

        return $this->applyWorkOrders(WorkOrder::query()->whereKey($order->id))->exists();
    }

    public function assertWorkOrder(WorkOrder $order): void
    {
        abort_unless($this->canAccessWorkOrder($order), 403, '该工单不在您的数据范围内。');
    }

    public function canAccessInspection(Inspection $inspection): bool
    {
        $user = $this->user();
        if ($user === null || $user->hasRole('admin')) {
            return true;
        }

        if (! $this->hasScope()) {
            return true;
        }

        return $inspection->workOrder !== null && $this->canAccessWorkOrder($inspection->workOrder);
    }

    public function assertInspection(Inspection $inspection): void
    {
        abort_unless($this->canAccessInspection($inspection), 403, '该检验单不在您的数据范围内。');
    }
}
