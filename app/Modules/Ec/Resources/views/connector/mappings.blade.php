@extends('ec::layouts.app')
@section('title', '平台状态映射')
@section('content')
<div class="ec-page-head"><h1>平台状态映射</h1></div>
<div class="card ec-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>平台</th><th>业务域</th><th>平台状态</th><th>EC 标准状态</th><th>备注</th><th class="text-end">维护</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->platform_code }}</td>
                    <td>{{ $row->domain }}</td>
                    <td>{{ $row->platform_status }}</td>
                    <td>{{ $row->ec_status }}</td>
                    <td class="text-muted small">{{ $row->remark ?: '—' }}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#map-{{ $row->id }}">编辑</button>
                    </td>
                </tr>
                <tr class="collapse" id="map-{{ $row->id }}">
                    <td colspan="6">
                        <form method="POST" action="{{ route('ec.connector.mapping.update', $row->id) }}" class="row g-2 align-items-end">
                            @csrf @method('PATCH')
                            <div class="col-md-4">
                                <label class="form-label">EC 标准状态</label>
                                <input class="form-control" name="ec_status" value="{{ $row->ec_status }}" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">备注</label>
                                <input class="form-control" name="remark" value="{{ $row->remark }}">
                            </div>
                            <div class="col-md-3"><button class="btn btn-primary btn-sm" type="submit">保存</button></div>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">暂无状态映射</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
