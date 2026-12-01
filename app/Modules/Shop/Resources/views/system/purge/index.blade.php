@extends('shop::layouts.app')

@section('title', '垃圾数据清理')
@section('heading', '垃圾数据清理')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">仅清理过期残留数据，不影响业务单据与账务记录。</p>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <div class="card p-0 mb-3">
        <div class="table-wrapper">
            <table class="table table-hover mb-0">
                <caption class="visually-hidden">可清理数据清单</caption>
                <thead>
                    <tr>
                        <th scope="col">分类</th>
                        <th scope="col">说明</th>
                        <th scope="col" class="text-end">可清理数量</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td>{{ $category['label'] }}</td>
                            <td class="small text-muted">{{ $category['description'] }}</td>
                            <td class="text-end">{{ $category['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="post" action="{{ route('shop.admin.purge.purge') }}"
          onsubmit="return confirm('确定清理以上全部可清理数据吗？此操作不可恢复。')">
        @csrf
        <button type="submit" class="btn btn-danger">
            <i class="fa-solid fa-broom me-1"></i>一键清理
        </button>
    </form>
@endsection
