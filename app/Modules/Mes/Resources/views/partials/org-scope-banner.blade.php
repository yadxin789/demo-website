@if (!empty($orgScoped))
    <div class="alert alert-info py-2 d-flex flex-wrap gap-2 align-items-center" style="font-size:13px">
        <i class="fa-solid fa-sitemap"></i>
        <span>当前数据范围：<b>{{ $orgLabel }}</b></span>
        <span style="color:#6b7a90">工单、WIP、设备与检验列表均按组织视角过滤</span>
        <a class="ms-auto" href="{{ route('mes.organization.index') }}">切换组织</a>
    </div>
@endif
