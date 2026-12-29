@extends('erp::layouts.admin')

@section('title', 'BOM 编码规则')

@section('content')
<div class="card">
    <div class="card-header">料号编码规则</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>大类</th><th>前缀</th><th>流水位数</th><th>下一个流水号</th><th>示例</th><th style="width: 360px">调整</th></tr></thead>
            <tbody>
                @forelse ($rules as $rule)
                    <tr>
                        <td class="small">{{ $majors[$rule->major_code] ?? $rule->major_code }} <span class="text-muted font-monospace">{{ $rule->major_code }}</span></td>
                        <td class="small font-monospace">{{ $rule->prefix }}</td>
                        <td class="small">{{ $rule->digits }}</td>
                        <td class="small">{{ $rule->next_seq }}</td>
                        <td class="small font-monospace">{{ $rule->pattern() }}</td>
                        <td>
                            <form class="row g-1" method="POST" action="{{ route('erp.bom.admin.coding.update', $rule) }}">
                                @csrf @method('PUT')
                                <div class="col-3"><input name="prefix" class="form-control form-control-sm" value="{{ $rule->prefix }}" maxlength="16"></div>
                                <div class="col-2"><input name="digits" type="number" min="3" max="10" class="form-control form-control-sm" value="{{ $rule->digits }}"></div>
                                <div class="col-3"><input name="next_seq" type="number" min="1" class="form-control form-control-sm" value="{{ $rule->next_seq }}"></div>
                                <div class="col-4"><button class="btn btn-outline-primary btn-sm w-100">保存</button></div>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">还没有编码规则，先运行演示数据种子。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        规则用于导入时"自动建料号"以及新建物料的编码建议；生成前会做重复检查。
    </div>
</div>
@endsection
