<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcAuditLogger;
use App\Modules\Ec\Services\Platform\PlatformGateway;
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
    public function __construct(private readonly PlatformGateway $gateway)
    {
    }

    /** 平台账号 / 授权列表。 */
    public function accounts(): View
    {
        $rows = $this->db()->table('platform_accounts')
            ->leftJoin('platforms', 'platforms.id', '=', 'platform_accounts.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'platform_accounts.shop_id')
            ->select('platform_accounts.*', 'platforms.name AS platform_name', 'shops.name AS shop_name')
            ->orderBy('platform_accounts.id')->get();

        return view('ec::connector.accounts', compact('rows'));
    }

    /** 校验授权（本地模拟）。 */
    public function testAccount(int $id): RedirectResponse
    {
        $account = $this->db()->table('platform_accounts')->where('id', $id)->firstOrFail();
        $result = $this->gateway->call('authorization', 'testAuthorization', [], [
            'platform_id' => $account->platform_id, 'shop_id' => $account->shop_id, 'direction' => 'pull',
        ]);

        $this->db()->table('platform_accounts')->where('id', $id)->update([
            'last_verified_at' => now(), 'updated_at' => now(),
        ]);

        EcAuditLogger::log('connector.test', $account->account_name, ['ok' => $result['ok']]);

        return redirect()->route('ec.connector.accounts')
            ->with($result['ok'] ? 'status' : 'error', $result['ok'] ? '授权凭证校验通过（本地模拟）' : '校验失败：' . ($result['error'] ?? ''));
    }

    /** 刷新访问令牌（本地模拟延长有效期）。 */
    public function refreshAccount(int $id): RedirectResponse
    {
        $account = $this->db()->table('platform_accounts')->where('id', $id)->firstOrFail();
        $previous = $account->expires_at;
        $result = $this->gateway->call('authorization', 'refreshAccessToken', [], [
            'platform_id' => $account->platform_id, 'shop_id' => $account->shop_id, 'direction' => 'push',
        ]);

        $newExpires = now()->addMonth();
        $this->db()->table('platform_accounts')->where('id', $id)->update([
            'expires_at' => $newExpires, 'auth_status' => 'authorized', 'updated_at' => now(),
        ]);
        $this->db()->table('token_refresh_logs')->insert([
            'account_id' => $id, 'result' => $result['ok'] ? 'success' : 'failed',
            'previous_expires_at' => $previous, 'new_expires_at' => $newExpires,
            'message' => $result['ok'] ? '本地模拟令牌已刷新' : ($result['error'] ?? '刷新失败'),
            'created_at' => now(),
        ]);

        EcAuditLogger::log('connector.refresh', $account->account_name, ['ok' => $result['ok']]);

        return redirect()->route('ec.connector.accounts')
            ->with($result['ok'] ? 'status' : 'error', $result['ok'] ? '令牌已刷新（本地模拟）' : '刷新失败：' . ($result['error'] ?? ''));
    }

    /** 撤销授权。 */
    public function revokeAccount(int $id): RedirectResponse
    {
        $account = $this->db()->table('platform_accounts')->where('id', $id)->firstOrFail();
        $this->db()->table('platform_accounts')->where('id', $id)->update([
            'auth_status' => 'revoked', 'last_verified_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('connector.revoke', $account->account_name);

        return redirect()->route('ec.connector.accounts')->with('status', '授权已撤销（本地演示）');
    }

    /** API 调用日志列表。 */
    public function logs(): View
    {
        $rows = $this->db()->table('platform_api_logs')
            ->leftJoin('platforms', 'platforms.id', '=', 'platform_api_logs.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'platform_api_logs.shop_id')
            ->select('platform_api_logs.*', 'platforms.name AS platform_name', 'shops.name AS shop_name')
            ->orderBy('platform_api_logs.id', 'desc')->paginate(15);

        return view('ec::connector.logs', compact('rows'));
    }

    /** API 调用日志详情。 */
    public function logShow(int $id): View
    {
        $log = $this->db()->table('platform_api_logs')->where('id', $id)->firstOrFail();

        return view('ec::connector.log-show', compact('log'));
    }

    /** Webhook 事件列表。 */
    public function webhooks(): View
    {
        $rows = $this->db()->table('webhook_events')
            ->leftJoin('platforms', 'platforms.id', '=', 'webhook_events.platform_id')
            ->leftJoin('shops', 'shops.id', '=', 'webhook_events.shop_id')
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

        $this->db()->table('platform_status_mappings')->where('id', $id)->update([
            'ec_status' => $data['ec_status'], 'remark' => $data['remark'] ?? null, 'updated_at' => now(),
        ]);
        EcAuditLogger::log('connector.mapping', (string) $id, $data);

        return redirect()->route('ec.connector.mappings')->with('status', '状态映射已更新');
    }
}
