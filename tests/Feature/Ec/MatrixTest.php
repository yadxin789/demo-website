<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Database\Seeders\DemoUserSeeder;
use App\Modules\Ec\Database\Seeders\OrgDemoSeeder;
use App\Modules\Ec\Database\Seeders\PermissionSeeder;
use App\Modules\Ec\Database\Seeders\RoleSeeder;
use App\Modules\Ec\Models\Department;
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
        $this->assertCount(32, PermissionSeeder::PERMISSIONS);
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
        $this->actingAs($admin, 'ec')->get(route('ec.console.home'))->assertOk();

        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')->get(route('ec.order.index'))->assertOk();
        $this->get(route('ec.aftersale.index'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.finance.transactions'))->assertRedirect(route('ec.dashboard'));
        $this->get(route('ec.customer.groups'))->assertRedirect(route('ec.dashboard'));

        $analyst = User::where('username', 'analyst')->firstOrFail();
        $this->actingAs($analyst, 'ec')->get(route('ec.order.index'))->assertOk();
        $this->get(route('ec.integration.index'))->assertRedirect(route('ec.dashboard'));

        $auditor = User::where('username', 'auditor')->firstOrFail();
        $this->actingAs($auditor, 'ec')->get(route('ec.console.home'))->assertOk();
    }

    public function test_public_preview_and_admin_console_user_dropdown_are_consistent(): void
    {
        $this->get(route('ec.preview'))
            ->assertOk()
            ->assertSee('多平台电商统一管理');

        $admin = User::where('username', 'admin')->firstOrFail();
        $response = $this->actingAs($admin, 'ec')->get(route('ec.console.home'));

        $response->assertOk()
            ->assertSee('系统管理员')
            ->assertSee('dropdown-toggle');

        $rows = collect(SystemConsole::users('ec'));
        $adminRow = $rows->firstWhere('name', $admin->name);

        $this->assertNotNull($adminRow);
        $this->assertNotSame('—', $adminRow['role']);

        $consoleRoutes = [
            'ec.console.home', 'ec.console.users', 'ec.console.departments',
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
        $this->actingAs($admin, 'ec')->get(route('ec.root'))->assertRedirect(route('ec.console.home'));
        $this->get(route('ec.order.index'))->assertRedirect(route('ec.console.home'));

        $auditor = User::where('username', 'auditor')->firstOrFail();
        $this->actingAs($auditor, 'ec')->get(route('ec.root'))->assertRedirect(route('ec.console.home'));
        $this->get(route('ec.dashboard'))->assertRedirect(route('ec.console.home'));
    }

    public function test_topbar_uses_user_dropdown_with_logout(): void
    {
        $manager = User::where('username', 'manager')->firstOrFail();
        $this->actingAs($manager, 'ec')
            ->get(route('ec.dashboard'))
            ->assertOk()
            ->assertSee('ecUserMenu')
            ->assertSee('个人资料')
            ->assertSee('退出登录');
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
