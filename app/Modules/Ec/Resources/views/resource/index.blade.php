@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">{{ $title }}</h1>
    <div class="d-inline-flex gap-2">
        @if (! empty($createRoute))
            <a href="{{ route($createRoute) }}" class="btn btn-primary btn-sm">
                <i class="fa fa-plus me-1"></i>{{ $createLabel ?? '新建' }}
            </a>
        @endif
        <a href="{{ url('/ec') }}" class="btn btn-outline-secondary btn-sm">返回门户</a>
    </div>
</div>
<div class="card ec-card">
    @if (! empty($filterPartial))
        @include($filterPartial, $filterData ?? [])
    @endif
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
                <th class="text-end">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse (($rows ?? []) as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td>{{ data_get($row, $column['key']) ?: '—' }}</td>
                    @endforeach
                    <td class="text-end">
                        <div class="d-inline-flex gap-2 justify-content-end flex-wrap">
                            @if (! empty($detailRoute) && isset($row->id))
                                <a class="btn btn-sm btn-primary" href="{{ route($detailRoute, $row->id) }}">查看</a>
                            @endif
                            @if (! empty($editRoute) && isset($row->id))
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route($editRoute, $row->id) }}">编辑</a>
                            @endif
                            @foreach ($rowActions ?? [] as $action)
                                @php
                                    $actionId = data_get($row, $action['param'] ?? 'id');
                                    $actionMethod = $action['method'] ?? 'GET';
                                    $actionVariant = $action['variant'] ?? 'btn-outline-secondary';
                                    $actionConfirm = $action['confirm'] ?? null;
                                @endphp
                                @if ($actionMethod === 'POST')
                                    <form method="POST" action="{{ route($action['route'], $actionId) }}" class="d-inline"
                                          @if ($actionConfirm) onsubmit="return confirm(@js($actionConfirm))" @endif>
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $actionVariant }}">{{ $action['label'] }}</button>
                                    </form>
                                @else
                                    <a class="btn btn-sm {{ $actionVariant }}" href="{{ route($action['route'], $actionId) }}">{{ $action['label'] }}</a>
                                @endif
                            @endforeach
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-muted py-5">{{ $emptyText ?? '暂无演示数据' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if (method_exists($rows, 'links'))
        <div class="card-footer bg-white border-top-0">
            {{ $rows->links() }}
        </div>
    @endif
</div>
@endsection
