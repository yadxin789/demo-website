<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\ConnectorService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 平台对接适配层本地页面：账号授权、API 调用日志、Webhook 事件、状态映射。
 *
 * 演示环境经本地模拟适配器工作；所有动作留痕，不发起外网请求。
 */
class ConnectorController extends Controller
{
    /** 平台账号 / 授权列表。 */
    public function accounts(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('platform_accounts')
            ->leftJoin('platforms', 'platforms.id', '=', 'platform_accounts.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'platform_accounts.shop_id'),
            'shops'
        )
            ->select('platform_accounts.*', 'platforms.name AS platform_name', 'shops.name AS shop_name')
            ->orderBy('platform_accounts.id')->get();

        return view('ec::connector.accounts', compact('rows'));
    }

    /** 校验授权（本地模拟）。 */
    public function testAccount(int $id): RedirectResponse
    {
        $account = $this->scopeAccount($id);
        $result = app(ConnectorService::class)->testAccount($account);

        return redirect()->route('ec.connector.accounts')
            ->with($result['ok'] ? 'status' : 'error', $result['ok'] ? '授权凭证校验通过（本地模拟）' : '校验失败：' . ($result['error'] ?? ''));
    }

    /** 刷新访问令牌（本地模拟延长有效期）。 */
    public function refreshAccount(int $id): RedirectResponse
    {
        $account = $this->scopeAccount($id);
        $result = app(ConnectorService::class)->refreshAccount($account);

        return redirect()->route('ec.connector.accounts')
            ->with($result['ok'] ? 'status' : 'error', $result['ok'] ? '令牌已刷新（本地模拟）' : '刷新失败：' . ($result['error'] ?? ''));
    }

    /** 撤销授权。 */
    public function revokeAccount(int $id): RedirectResponse
    {
        $account = $this->scopeAccount($id);
        app(ConnectorService::class)->revokeAccount($account);

        return redirect()->route('ec.connector.accounts')->with('status', '授权已撤销（本地演示）');
    }

    /** API 调用日志列表。 */
    public function logs(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('platform_api_logs')
            ->leftJoin('platforms', 'platforms.id', '=', 'platform_api_logs.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'platform_api_logs.shop_id'),
            'shops'
        )
            ->select('platform_api_logs.*', 'platforms.name AS platform_name', 'shops.name AS shop_name')
            ->orderBy('platform_api_logs.id', 'desc')->paginate(15);

        return view('ec::connector.logs', compact('rows'));
    }

    /** API 调用日志详情。 */
    public function logShow(int $id): View
    {
        $log = TenantContext::scopeQuery(
            $this->db()->table('platform_api_logs')->leftJoin('shops', 'shops.id', '=', 'platform_api_logs.shop_id'),
            'shops'
        )->where('platform_api_logs.id', $id)->firstOrFail();

        return view('ec::connector.log-show', compact('log'));
    }

    /** Webhook 事件列表。 */
    public function webhooks(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('webhook_events')
            ->leftJoin('platforms', 'platforms.id', '=', 'webhook_events.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'webhook_events.shop_id'),
            'shops'
        )
            ->select('webhook_events.*', 'platforms.name AS platform_name', 'shops.name AS shop_name')
            ->orderBy('webhook_events.id', 'desc')->paginate(15);

        return view('ec::connector.webhooks', compact('rows'));
    }

    /** 平台状态映射列表。 */
    public function mappings(): View
    {
        $rows = $this->db()->table('platform_status_mappings')->orderBy('platform_code')->get();

        return view('ec::connector.mappings', compact('rows'));
    }

    /** 更新状态映射。 */
    public function mappingUpdate(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'ec_status' => ['required', 'string', 'max:64'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        app(ConnectorService::class)->updateMapping($id, $data);

        return redirect()->route('ec.connector.mappings')->with('status', '状态映射已更新');
    }

    /** 按当前租户取对接账号，跨租户 404。 */
    private function scopeAccount(int $id): object
    {
        return TenantContext::scopeQuery(
            $this->db()->table('platform_accounts')->leftJoin('shops', 'shops.id', '=', 'platform_accounts.shop_id'),
            'shops'
        )->where('platform_accounts.id', $id)->firstOrFail();
    }
}
