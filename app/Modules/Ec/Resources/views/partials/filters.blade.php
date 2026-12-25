@php
    $filterAction = $filterAction ?? url()->current();
    $filterKeywordLabel = $filterKeywordLabel ?? '关键字';
    $filterKeyword = request()->query('keyword', '');
    $filterShops = $filterShops ?? [];
    $filterStatuses = $filterStatuses ?? [];
    $filterGroups = $filterGroups ?? [];
    $filterWarehouses = $filterWarehouses ?? [];
    $filterDateRange = $filterDateRange ?? false;
    $currentStatus = request()->query('status', '');
    $currentShop = request()->query('shop_id', '');
    $currentGroup = request()->query('group_id', '');
    $currentWarehouse = request()->query('warehouse_id', '');
    $startDate = request()->query('date_start', '');
    $endDate = request()->query('date_end', '');
@endphp
<form method="GET" action="{{ $filterAction }}" class="row g-2 align-items-center py-3 border-bottom">
    @if (count($filterShops))
        <div class="col-auto">
            <select name="shop_id" class="form-select form-select-sm">
                <option value="">全部店铺</option>
                @foreach ($filterShops as $shop)
                    <option value="{{ $shop->id }}" @selected((string) $currentShop === (string) $shop->id)>{{ $shop->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if (count($filterGroups))
        <div class="col-auto">
            <select name="group_id" class="form-select form-select-sm">
                <option value="">全部分组</option>
                @foreach ($filterGroups as $group)
                    <option value="{{ $group->id }}" @selected((string) $currentGroup === (string) $group->id)>{{ $group->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if (count($filterWarehouses))
        <div class="col-auto">
            <select name="warehouse_id" class="form-select form-select-sm">
                <option value="">全部仓库</option>
                @foreach ($filterWarehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected((string) $currentWarehouse === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if (count($filterStatuses))
        <div class="col-auto">
            <select name="status" class="form-select form-select-sm">
                <option value="">全部状态</option>
                @foreach ($filterStatuses as $value => $label)
                    <option value="{{ $value }}" @selected((string) $currentStatus === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-auto">
        <input type="text" name="keyword" value="{{ $filterKeyword }}" class="form-control form-control-sm" placeholder="{{ $filterKeywordLabel }}">
    </div>
    @if ($filterDateRange)
        <div class="col-auto">
            <input type="date" name="date_start" value="{{ $startDate }}" class="form-control form-control-sm">
        </div>
        <div class="col-auto">
            <input type="date" name="date_end" value="{{ $endDate }}" class="form-control form-control-sm">
        </div>
    @endif
    <div class="col-auto">
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-filter me-1"></i>筛选</button>
        <a href="{{ $filterAction }}" class="btn btn-outline-secondary btn-sm">重置</a>
    </div>
</form>
