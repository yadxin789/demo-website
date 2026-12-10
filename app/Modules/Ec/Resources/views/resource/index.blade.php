@extends('ec::layouts.app')
@section('content')
<div class="ec-page-head">
    <h1>{{ $title }}</h1>
    <a href="{{ url('/ec') }}" class="btn btn-outline-secondary btn-sm">返回门户</a>
</div>
<div class="card ec-card">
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
                        @if (! empty($detailRoute) && isset($row->id))
                            <a class="btn btn-sm btn-primary" href="{{ route($detailRoute, $row->id) }}">查看</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-muted py-5">暂无演示数据</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
