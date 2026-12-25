@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="mb-0">{{ $title }}</h1>
    <a href="{{ url()->previous() }}" class="btn btn-outline-secondary btn-sm">返回</a>
</div>

@if (! empty($actionView) || ! empty($actions))
    <div class="card ec-card mb-3">
        <div class="card-header">操作</div>
        <div class="card-body d-flex flex-wrap gap-2 align-items-center">
            @foreach ($actions ?? [] as $action)
                @php
                    $actionId = $recordId ?? null;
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
            @if (! empty($actionView))
                @include($actionView)
            @endif
        </div>
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card ec-card">
            <div class="card-header">基础信息</div>
            <div class="card-body">
                @foreach ($panels ?? [] as $panel)
                    <div class="ec-detail-row">
                        <div class="ec-detail-label">{{ $panel['label'] }}</div>
                        <div class="ec-detail-value">{{ $panel['value'] ?: '—' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card ec-card">
            <div class="card-header">{{ $itemTitle ?? '关联明细' }}</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr>
                    @foreach ($itemColumns ?? [] as $column)
                        <th>{{ $column['label'] }}</th>
                    @endforeach
                    </tr></thead>
                    <tbody>
                    @forelse ($items ?? [] as $item)
                        <tr>
                            @foreach ($itemColumns ?? [] as $column)
                                <td>{{ data_get($item, $column['key']) ?: '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ max(1, count($itemColumns ?? [])) }}" class="text-center text-muted py-5">{{ $emptyText ?? '暂无明细' }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
