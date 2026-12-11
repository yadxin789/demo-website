<?php

declare(strict_types=1);

namespace App\Modules\Ec\Database\Seeders;

use App\Modules\Ec\Models\Department;
use App\Modules\Ec\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 协同演示数据：审计记录、聊天室消息、最近登录时间。
 * 仅在对应表为空时灌入，重复执行不产生重复数据。
 */
class DemoCollabSeeder extends Seeder
{
    private const ACTIONS = [
        'user.login' => '登录系统',
        'order.fulfillment' => '订单发货',
        'aftersale.process' => '售后处理',
        'product.update' => '商品主数据修改',
        'sync.run' => '触发平台同步',
        'user.update' => '账号资料调整',
    ];

    public function run(): void
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('ec');

        try {
            $db = DB::connection('ec');
            $users = User::query()->orderBy('id')->get();

            if ($users->isNotEmpty()) {
                foreach ($users as $index => $user) {
                    if (! $user->last_login_at) {
                        $user->forceFill(['last_login_at' => now()->subHours(2 + $index * 5)])->save();
                    }
                }
            }

            if ($db->table('audit_logs')->count() === 0 && $users->isNotEmpty()) {
                $now = now();
                for ($i = 0; $i < 42; $i++) {
                    $action = array_rand(self::ACTIONS);
                    $user = $users[$i % $users->count()];
                    $db->table('audit_logs')->insert([
                        'user_id' => $user->id,
                        'action' => $action,
                        'subject' => self::ACTIONS[$action] . ' · ' . $user->name,
                        'detail' => '本地演示审计记录',
                        'ip_address' => '127.0.0.1',
                        'created_at' => $now->copy()->subHours($i * 4)->subMinutes($i * 3),
                    ]);
                }
            }

            if ($db->table('ec_chat_messages')->count() === 0) {
                $messages = [
                    ['all', 'admin', '各位好，EC 演示环境已更新，仪表盘按岗位做了隔离。'],
                    ['all', 'manager', '收到。运营这边重点关注待发货和异常订单。'],
                    ['all', 'service', '售后待处理的单据今天会跟进完。'],
                    ['all', 'finance', '月末结算的对账差异已开始核对。'],
                ];

                foreach ($messages as [$room, $username, $body]) {
                    $user = $users->firstWhere('username', $username);
                    $db->table('ec_chat_messages')->insert([
                        'room_code' => $room,
                        'user_id' => $user?->id,
                        'body' => $body,
                        'created_at' => now()->subMinutes(30 + count($messages) * 3),
                    ]);
                }

                $deptMessages = [
                    ['OPS', 'manager', '本周重点：店铺授权临期跟进、活动库存预留。'],
                    ['SHOP_OPS', 'shopop', '两家旗舰店的商品映射已核对完成。'],
                    ['CS', 'service', '售后时效报表已更新，换货单优先处理。'],
                    ['WH', 'warehouse', '华东仓补货已到在途，预警 SKU 明天复核。'],
                    ['FIN', 'finance', '待结算金额和平台账单已拉齐。'],
                ];

                foreach ($deptMessages as [$deptCode, $username, $body]) {
                    $dept = Department::query()->where('code', $deptCode)->first();
                    if (! $dept) {
                        continue;
                    }
                    $user = $users->firstWhere('username', $username);
                    $db->table('ec_chat_messages')->insert([
                        'room_code' => 'dept-' . $dept->id,
                        'user_id' => $user?->id,
                        'body' => $body,
                        'created_at' => now()->subMinutes(20),
                    ]);
                }
            }

            // PM 同构的全员聊天室：全员群 + 一组演示私聊
            if ($db->table('lobby_chat_rooms')->count() === 0 && $users->isNotEmpty()) {
                $allId = $db->table('lobby_chat_rooms')->insertGetId([
                    'name' => '全员协作群',
                    'room_type' => 'lobby_all',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $lobbyMessages = [
                    ['admin', '各位好，EC 演示环境已更新，仪表盘按岗位做了隔离。'],
                    ['manager', '收到。运营这边重点关注待发货和异常订单。'],
                    ['service', '售后待处理的单据今天会跟进完。'],
                    ['finance', '月末结算的对账差异已开始核对。'],
                ];
                foreach ($lobbyMessages as $index => [$username, $body]) {
                    $user = $users->firstWhere('username', $username);
                    $db->table('lobby_chat_messages')->insert([
                        'room_id' => $allId,
                        'user_id' => $user?->id ?? $users->first()->id,
                        'user_name' => $user?->name ?? $users->first()->name,
                        'body' => $body,
                        'created_at' => now()->subMinutes(30 - $index * 6),
                    ]);
                }

                $admin = $users->firstWhere('username', 'admin');
                $manager = $users->firstWhere('username', 'manager');
                if ($admin && $manager && $admin->id !== $manager->id) {
                    $low = min($admin->id, $manager->id);
                    $high = max($admin->id, $manager->id);
                    $privateId = $db->table('lobby_chat_rooms')->insertGetId([
                        'name' => "私聊:{$low}:{$high}",
                        'room_type' => 'lobby_private',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $db->table('lobby_chat_messages')->insert([
                        [
                            'room_id' => $privateId,
                            'user_id' => $admin->id,
                            'user_name' => $admin->name,
                            'body' => '店铺授权临期的那两家，麻烦今天确认续期。',
                            'created_at' => now()->subMinutes(18),
                        ],
                        [
                            'room_id' => $privateId,
                            'user_id' => $manager->id,
                            'user_name' => $manager->name,
                            'body' => '收到，已经让平台接入专员处理。',
                            'created_at' => now()->subMinutes(12),
                        ],
                    ]);
                }
            }
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}