<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers\Console;

use App\Modules\Ec\Http\Controllers\Controller;
use App\Modules\Ec\Models\Department;
use App\Modules\Ec\Models\Position;
use App\Modules\Ec\Models\User;
use App\Support\System\SystemConsole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * EC 后台用户编辑：只维护账号资料、部门岗位归属与启用状态。
 * 角色不允许单独勾选，始终由岗位派生，保证岗位隔离不被绕过。
 */
class UserAdminController extends Controller
{
    public function edit(int $id): View
    {
        $target = User::query()->findOrFail($id);
        $me = auth('ec')->user();

        return view('ec::console.users.edit', [
            'target' => $target,
            'departments' => Department::query()->orderBy('sort')->orderBy('id')->get(),
            'positions' => Position::query()->orderBy('id')->get(),
            'product' => 'ec',
            'cfg' => SystemConsole::config('ec'),
            'consoleBase' => '/ec/admin',
            'currentAdmin' => $me,
            'currentAdminRole' => $me?->roleLabel() ?? '',
            'themeColor' => SystemConsole::theme('ec'),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var User $target */
        $target = User::query()->findOrFail($id);
        $me = auth('ec')->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('ec.users', 'email')->ignore($target->id)],
            'position_id' => ['required', 'integer', Rule::exists('ec.positions', 'id')],
            'status' => ['required', 'in:active,disabled'],
        ], [], [
            'name' => '姓名', 'email' => '邮箱', 'position_id' => '岗位', 'status' => '状态',
        ]);

        $position = Position::query()->findOrFail((int) $data['position_id']);

        if ($target->id === $me?->id
            && ((int) $target->position_id !== (int) $position->id || $data['status'] !== 'active')) {
            return back()->withErrors(['position_id' => '不能修改自己的岗位或停用自己的账号']);
        }

        $target->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'position_id' => $position->id,
            'department_id' => $position->department_id,
            'status' => $data['status'],
        ])->save();

        // 角色始终跟随岗位，避免绕过岗位隔离单独授权
        $target->syncRoles([$position->role_code]);

        $this->db()->table('audit_logs')->insert([
            'user_id' => $me?->id,
            'action' => 'user.update',
            'subject' => '用户 #' . $target->id . ' ' . $target->username,
            'detail' => '岗位调整为「' . $position->name . '」，状态 ' . $data['status'],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return redirect()->route('ec.console.users')->with('success', '账号已更新');
    }
}
