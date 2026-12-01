@extends('mes::layouts.app')

@section('title', '后台 · 支付接入引导')
@section('sub', '微信 / 支付宝参数演示配置；MES 现场生产业务不涉及收银，支付只作为门户演示边界说明')

@section('content')
    <div class="mes-card">
        <div style="font-weight:600; margin-bottom:12px">支付渠道参数</div>
        <div class="alert alert-warning small mb-3">
            本页面不生成收款单、不发起真实支付。若后续 MES 扩展到设备租赁、工单外协结算等场景，可按此处参数对接收银服务。
        </div>

        <form method="post" action="{{ route('mes.admin.payment-setup.save') }}" class="row g-3">
            @csrf
            @method('PUT')

            <div class="col-md-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="wechat_enabled" value="1" id="wechat_enabled" @checked(data_get($settings, 'payment.wechat_enabled', false))>
                    <label class="form-check-label" for="wechat_enabled">启用微信支付演示配置</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="alipay_enabled" value="1" id="alipay_enabled" @checked(data_get($settings, 'payment.alipay_enabled', false))>
                    <label class="form-check-label" for="alipay_enabled">启用支付宝演示配置</label>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">微信商户号</label>
                <input name="wechat_mch_id" class="form-control" value="{{ data_get($settings, 'payment.wechat_mch_id', '') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">微信 AppID</label>
                <input name="wechat_app_id" class="form-control" value="{{ data_get($settings, 'payment.wechat_app_id', '') }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">支付宝 AppID</label>
                <input name="alipay_app_id" class="form-control" value="{{ data_get($settings, 'payment.alipay_app_id', '') }}">
            </div>
            <div class="col-12">
                <label class="form-label">接入备注</label>
                <textarea name="payment_note" class="form-control" rows="3" placeholder="记录回调地址、证书路径、负责人或待开通项">{{ data_get($settings, 'payment.note', '') }}</textarea>
            </div>
            <div class="col-12">
                <button class="btn btn-primary">保存支付配置</button>
                <a class="btn btn-outline-secondary" href="{{ route('mes.system.users.index') }}">返回后台</a>
            </div>
        </form>
    </div>
@endsection
