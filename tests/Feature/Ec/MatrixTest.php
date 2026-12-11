<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Database\Seeders\DemoUserSeeder;
use App\Modules\Ec\Database\Seeders\OrgDemoSeeder;
use App\Modules\Ec\Database\Seeders\PermissionSeeder;
use App\Modules\Ec\Database\Seeders\RoleSeeder;
use App\Modules\Ec\Models\Department;
use App\Modules\Ec\Models\EcChatMessage;
use App\Modules\Ec\Models\EcChatRoom;
use App\Modules\Ec\Models\Position;
use App\Modules\Ec\Models\User;
use App\Support\System\SystemConsole;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MatrixTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        } else {
            $this->seed(PermissionSeeder::class);
            $this->seed(RoleSeeder::class);
            $this->seed(OrgDemoSeeder::class);
            $this->seed(DemoUserSeeder::class);
        }
    }

    public function test_position_role_user_chain_is_one_to_one(): void
    {
        $positions = Position::all();
        $this->assertCount(11, $positions);

        foreach ($positions as $position) {
            $this->assertSame($position->code, $position->role_code);
            $this->assertTrue(Role::where('name', $position->role_code)->where('guard_name', 'ec')->exists());
            $this->assertGreaterThanOrEqual(1, User::where('position_id', $position->id)->count());
        }

        foreach (User::all() as $user) {
            $this->assertNotNull($user->position_id);
            $this->assertNotNull($user->department_id);
            $this->assertSame('active', $user->department->status);
            $this->assertSame('active', $user->position->status);
            $this->assertSame(1, $user->roles->count());
            $this->assertSame($user->position->role_code, $user->roles->first()->name);
        }
    }

    public function test_every_permission_is_assigned_and_every_role_has_business_permission(): void
    {
        $permissionCount = Permission::where('guard_name', 'ec')->count();
        $this->assertCount(34, PermissionSeeder::PERMISSIONS);
        $this->assertSame($permissionCount, count(PermissionSeeder::PERMISSIONS));

        $assigned = DB::connection('ec')->table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.guard_name', 'ec')
            ->pluck('permissions.name')
            ->unique();

        foreach (array_keys(PermissionSeeder::PERMISSIONS) as $permission) {
            $this->assertTrue($assigned->contains($permission), "权限未授权任何岗位角色：{$permission}");
        }

        foreach (Role::where('guard_name', 'ec')->get() as $role) {
            $business = $role->permissions->reject(fn ($p) => str_starts_with($p->name, 'shared.'));
            $this->assertTrue($business->isNotEmpty(), "岗位角色没有业务页面：{$role->name}");
        }
    }

    public function test_seeders_are_idempotent(): void
    {
        $before = [
            User::count(),
            Position::count(),
            Role::where('guard_name', 'ec')->count(),
            Permission::where('guard_name', 'ec')->count(),
        ];

        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(OrgDemoSeeder::class);
        $this->seed(DemoUserSeeder::class);

        $after = [
            User::count(),
            Position::count(),
            Role::where('guard_name', 'ec')->count(),
            Permission::where('guard_name', 'ec')->count(),
        ];

        $this->assertSame($before, $after);
    }

    public function test_demo_users_reach_own_pages_and_are_blocked_from_other_duties(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin, 'ec')->get(route('ec.console.home'))->assertRedirect(route('ec.dashboard'));

        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.order.index'))->assertOk();
        $this->get(route('ec.aftersale.index'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.finance.transactions'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.customer.groups'))->assertRedirect(route('ec.dashboard'));

        $analyst = User::where('username', 'analyst')->firstOrFail();
        $this->actingAs($analyst, 'ec')->get(route('ec.order.index'))->assertOk();
        $this->get(route('ec.integration.index'))->assertRedirect(route('ec.dashboard'));

        $auditor = User::where('username', 'auditor')->firstOrFail();
        $this->actingAs($auditor, 'ec')->get(route('ec.console.ops'))->assertOk();
        $this->get(route('ec.console.users'))->assertForbidden();
    }

    public function test_public_preview_and_admin_console_user_dropdown_are_consistent(): void
    {
        $this->get(route('ec.preview'))
            ->assertOk()
            ->assertSee('多平台电商统一管理');

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin, 'ec')->get(route('ec.console.home'))->assertRedirect(route('ec.dashboard'));

        $this->get(route('ec.dashboard'))->assertOk()
            ->assertSee('系统管理员')
            ->assertSee('dropdown-toggle');

        $rows = collect(SystemConsole::users('ec'));
        $adminRow = $rows->firstWhere('name', $admin->name);

        $this->assertNotNull($adminRow);
        $this->assertNotSame('—', $adminRow['role']);

        $consoleRoutes = [
            'ec.console.users', 'ec.console.departments',
            'ec.console.positions', 'ec.console.roles', 'ec.console.ai-guide',
            'ec.console.ops', 'ec.console.settings',
        ];
        foreach ($consoleRoutes as $consoleRoute) {
            $this->actingAs($admin, 'ec')
                ->get(route($consoleRoute))
                ->assertOk();
        }
    }

    public function test_ec_guard_is_isolated_from_other_product_guards(): void
    {
        $user = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($user, 'ec');

        $this->assertTrue(Auth::guard('ec')->check());
        $this->assertTrue(Auth::guard('erp')->guest());
        $this->assertTrue(Auth::guard('shop')->guest());
    }

    public function test_platform_guide_page_is_authorized_and_shows_presets(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin, 'ec')
            ->get(route('ec.platform.guides'))
            ->assertOk()
            ->assertSee('淘宝')
            ->assertSee('京东')
            ->assertSee('亚马逊');

        $service = User::where('username', 'service')->firstOrFail();
        $this->actingAs($service, 'ec')
            ->get(route('ec.platform.guides'))
            ->assertRedirect(route('ec.dashboard'));
    }

    public function test_ec_root_landing_matches_role_and_avoids_loop(): void
    {
        $this->get(route('ec.root'))
            ->assertOk()
            ->assertSee('多平台、多店铺的商品、订单、库存与售后统一台账');

        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.root'))->assertRedirect(route('ec.dashboard'));

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin, 'ec')->get(route('ec.root'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.order.index'))->assertRedirect(route('ec.dashboard'));

        $auditor = User::where('username', 'auditor')->firstOrFail();
        $this->actingAs($auditor, 'ec')->get(route('ec.root'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.dashboard'))->assertOk()->assertSee('仪表盘');
    }

    public function test_topbar_uses_user_dropdown_with_logout(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')
            ->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('userMenu')
            ->assertSee('基本资料')
            ->assertSee('修改密码')
            ->assertSee('上传头像')
            ->assertSee('企业微信')
            ->assertSee('退出登录');
    }

    public function test_every_role_dashboard_renders(): void
    {
        foreach (User::query()->orderBy('id')->get() as $user) {
            $this->actingAs($user, 'ec')
                ->get(route('ec.dashboard'))
                ->assertOk()
                ->assertSee('仪表盘')
                ->assertSee($user->roleLabel());
        }
    }

    public function test_dashboard_is_role_scoped_and_titled_dashboard(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('仪表盘')
            ->assertSee('已付 GMV')
            ->assertSee('待发货订单')
            ->assertDontSee('岗位工作台');

        $warehouse = User::where('username', 'warehouse')->firstOrFail();
        $this->actingAs($warehouse, 'ec')->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('可用库存')
            ->assertSee('各仓可用库存')
            ->assertDontSee('已付 GMV');

        $product = User::where('username', 'product')->firstOrFail();
        $this->actingAs($product, 'ec')->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('平台映射')
            ->assertDontSee('待处理售后');
    }

    public function test_collab_entries_chat_and_ai_follow_post_permissions(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('通知中心')
            ->assertSee('全员聊天室')
            ->assertSee('AI 智能助手');

        $this->get(route('ec.chat'))->assertOk()->assertSee('全员协作群');

        $allRoom = EcChatRoom::firstOrCreate(['room_type' => 'lobby_all'], ['name' => '全员协作群']);
        $before = EcChatMessage::where('room_id', $allRoom->id)->count();
        $this->post(route('ec.chat.send'), ['room_id' => $allRoom->id, 'body' => '测试协作消息'])->assertRedirect();
        $this->assertSame($before + 1, EcChatMessage::where('room_id', $allRoom->id)->count());
        $this->get(route('ec.chat.show', ['room' => $allRoom->id]))->assertOk()->assertSee('测试协作消息');

        $this->postJson(route('ec.ai.ask'), ['message' => '订单和 GMV 怎么样？'])
            ->assertOk()
            ->assertJsonStructure(['reply', 'conversation_id', 'conversation_title']);
        $this->get(route('ec.ai'))->assertOk()->assertSee('订单概览');

        // 系统管理员没有库存权限，AI 也不允许跨岗位回答
        $admin = User::where('username', 'admin')->firstOrFail();
        $denied = $this->actingAs($admin, 'ec')
            ->postJson(route('ec.ai.ask'), ['message' => '库存预警有多少？'])
            ->assertOk();
        $this->assertStringContainsString('不在当前岗位', (string) $denied->json('reply'));
    }

    public function test_chat_private_room_and_ai_conversation_crud(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $peer = User::where('username', 'service')->firstOrFail();

        $this->actingAs($manager, 'ec')
            ->get(route('ec.chat.show', ['with' => $peer->id]))
            ->assertOk()
            ->assertSee('私聊 · ' . $peer->name);

        $room = EcChatRoom::where('name', '私聊:' . min($manager->id, $peer->id) . ':' . max($manager->id, $peer->id))->firstOrFail();
        $outsider = User::where('username', 'auditor')->firstOrFail();
        $this->actingAs($outsider, 'ec')
            ->get(route('ec.chat.show', ['room' => $room->id]))
            ->assertForbidden();

        $reply = $this->actingAs($manager, 'ec')
            ->postJson(route('ec.ai.ask'), ['message' => '订单和 GMV 怎么样？'])
            ->assertOk();
        $conversationId = (int) $reply->json('conversation_id');
        $this->assertGreaterThan(0, $conversationId);

        $this->patchJson(route('ec.ai.conversations.rename', $conversationId), ['title' => '运营巡检'])
            ->assertOk()
            ->assertJsonPath('title', '运营巡检');

        $this->deleteJson(route('ec.ai.conversations.destroy', $conversationId))->assertOk();
        $this->assertNull(DB::connection('ec')->table('ai_conversations')->where('id', $conversationId)->first());
    }

    public function test_notification_actions_and_console_shell_follow_pm_layout(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        DB::connection('ec')->table('ec_notifications')->insert([
            'user_id' => $admin->id,
            'title' => '布局对齐测试通知',
            'body' => '通知中心删除动作',
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $noticeId = (int) DB::connection('ec')->table('ec_notifications')->max('id');

        $this->actingAs($admin, 'ec')
            ->get(route('ec.notifications'))
            ->assertOk()
            ->assertSee('布局对齐测试通知')
            ->assertSee('全部标为已读');

        $this->post(route('ec.notifications.delete', $noticeId))->assertRedirect();
        $this->assertNull(DB::connection('ec')->table('ec_notifications')->where('id', $noticeId)->first());

        $this->get(route('ec.console.users'))
            ->assertOk()
            ->assertSee('col-md-2')
            ->assertSee('navbar navbar-expand-lg navbar-light')
            ->assertSee('用户管理');
    }

    public function test_console_users_table_hides_last_login_and_adds_edit_action(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $response = $this->actingAs($admin, 'ec')->get(route('ec.console.users'));

        $response->assertOk()
            ->assertDontSee('最近登录')
            ->assertSee('操作')
            ->assertSee('编辑')
            ->assertSee('/ec/admin/users/' . $admin->id . '/edit');
    }

    public function test_ec_user_edit_page_keeps_role_derived_from_position(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $service = User::where('username', 'service')->firstOrFail();
        $originalPosition = (int) $service->position_id;
        $analystPosition = Position::where('code', 'data_analyst')->firstOrFail();

        try {
            $this->actingAs($admin, 'ec')
                ->get(route('ec.console.users.edit', $service->id))
                ->assertOk()
                ->assertSee('岗位')
                ->assertSee('客服专员');

            $this->patch(route('ec.console.users.update', $service->id), [
                'name' => $service->name,
                'email' => $service->email,
                'position_id' => $analystPosition->id,
                'status' => 'active',
            ])->assertRedirect(route('ec.console.users'));

            $service->refresh();
            $this->assertSame('data_analyst', $service->position->role_code);
            $this->assertSame('data_analyst', $service->roleCode());
        } finally {
            $service->forceFill(['position_id' => $originalPosition, 'department_id' => Position::find($originalPosition)?->department_id])->save();
            $service->syncRoles([Position::find($originalPosition)?->role_code]);
        }
    }

    public function test_password_and_avatar_pages_are_available(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.password'))->assertOk()->assertSee('当前密码');
        $this->get(route('ec.avatar'))->assertOk()->assertSee('更换头像');
    }

    public function test_disabled_position_ends_the_session(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $position = $manager->position;

        try {
            $position->forceFill(['status' => 'disabled'])->save();

            $this->actingAs($manager, 'ec')->get(route('ec.dashboard'))
                ->assertRedirect(route('ec.login'));
            $this->assertGuest('ec');
        } finally {
            $position->forceFill(['status' => 'active'])->save();
        }
    }

    public function test_login_landing_follows_role_permission(): void
    {
        $this->post(route('ec.login.post'), [
            'account' => 'manager@ec.demo',
            'password' => '123456',
        ])->assertRedirect(route('ec.dashboard'));

        $this->assertAuthenticated('ec');
    }

    public function test_permission_check_uses_ec_connection_when_default_is_erp(): void
    {
        DB::setDefaultConnection('erp');

        $manager = User::where('username', 'manager')->firstOrFail();
        $this->assertSame('operation_manager', $manager->roleCode());
        $this->assertTrue($manager->hasEcPermission('dashboard.view'));
        $this->assertTrue($manager->hasEcPermission('order.view'));
        $this->assertFalse($manager->hasEcPermission('finance.view'));

        $this->actingAs($manager, 'ec')->get(route('ec.dashboard'))->assertOk();
    }
}
