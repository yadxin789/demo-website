<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 适配层演示数据：平台账号、状态映射、API 日志、Webhook 事件、同步任务明细。
 * 幂等：已有账号则整体跳过，不重复插入。
 */
class AdapterDemoSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection('ec');

        if ($db->table('platform_accounts')->count() > 0) {
            return;
        }

        $shops = $db->table('shops')->get();
        foreach ($shops as $shop) {
            $db->table('platform_accounts')->insert([
                'platform_id' => $shop->platform_id,
                'shop_id' => $shop->id,
                'account_name' => $shop->name . ' 接入账号',
                'auth_type' => 'api_token',
                'app_key_masked' => 'AK****' . substr($shop->code, -2),
                'token_masked' => 'TOK****' . substr($shop->code, -2),
                'auth_status' => $shop->auth_status === 'expiring' ? 'expiring' : 'authorized',
                'expires_at' => $shop->auth_status === 'expiring' ? now()->subDay() : now()->addMonth(),
                'last_verified_at' => now()->subHour(),
                'remark' => '本地演示脱敏凭证，不发起真实授权',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 平台订单状态 → EC 标准状态映射（三个演示平台同口径）
        $statusMap = [
            'pending_payment' => 'pending_payment',
            'paid' => 'paid',
            'shipped' => 'shipped',
            'completed' => 'completed',
            'cancelled' => 'cancelled',
        ];
        $platformCodes = $db->table('platforms')->pluck('code')->all();
        foreach ($platformCodes as $code) {
            foreach ($statusMap as $remote => $ec) {
                $db->table('platform_status_mappings')->insert([
                    'platform_code' => $code, 'domain' => 'order',
                    'platform_status' => $remote, 'ec_status' => $ec,
                    'remark' => '演示映射', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // 样例 Webhook 事件
        $events = [
            ['order.paid', 'handled', '订单支付成功回调'],
            ['order.shipped', 'handled', '订单发货回调'],
            ['aftersale.created', 'processing', '售后申请回调'],
        ];
        foreach ($events as [$type, $status, $summary]) {
            $shop = $shops->random();
            $db->table('webhook_events')->insert([
                'platform_id' => $shop->platform_id, 'shop_id' => $shop->id,
                'event_type' => $type, 'payload_summary' => $summary, 'status' => $status,
                'received_at' => now()->subHours(random_int(1, 20)), 'processed_at' => $status === 'handled' ? now()->subHours(random_int(1, 19)) : null,
                'retries' => 0, 'message' => '本地演示事件', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 样例 API 调用日志
        $calls = [
            ['pull', 'order', 'fetchOrders', 'success'],
            ['pull', 'product', 'fetchProducts', 'success'],
            ['push', 'inventory', 'pushInventory', 'success'],
            ['pull', 'aftersale', 'fetchAfterSales', 'failed'],
            ['pull', 'settlement', 'fetchSettlements', 'success'],
        ];
        foreach ($calls as [$direction, $adapter, $method, $status]) {
            $shop = $shops->random();
            $db->table('platform_api_logs')->insert([
                'platform_id' => $shop->platform_id, 'shop_id' => $shop->id,
                'direction' => $direction, 'adapter' => $adapter, 'method' => $method,
                'endpoint' => '/demo/' . $adapter . '/' . $method,
                'request_summary' => json_encode(['demo' => true], JSON_UNESCAPED_UNICODE),
                'response_summary' => json_encode(['simulated' => true], JSON_UNESCAPED_UNICODE),
                'status' => $status, 'http_code' => $status === 'success' ? 200 : 500,
                'duration_ms' => random_int(60, 380),
                'error_message' => $status === 'failed' ? '本地模拟：平台返回异常样例' : null,
                'operator_id' => null, 'created_at' => now()->subMinutes(random_int(5, 180)),
            ]);
        }

        // 样例同步任务明细
        foreach (['order', 'product', 'inventory'] as $i => $type) {
            $shop = $shops[$i % $shops->count()];
            $db->table('sync_task_logs')->insert([
                'task_type' => $type, 'platform_id' => $shop->platform_id, 'shop_id' => $shop->id,
                'direction' => 'pull', 'records_count' => random_int(10, 60), 'status' => 'success',
                'message' => '本地模拟同步完成', 'duration_ms' => random_int(80, 400),
                'started_at' => now()->subHour(), 'finished_at' => now()->subHour(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
