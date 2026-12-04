<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\System;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\Delegation;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Services\DelegationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 代理管理（Sprint 1.5）：管理员给账号授予有期限的角色代理。
 */
class DelegationController extends Controller
{
    public function __construct(private readonly DelegationService $service)
    {
    }

    public function index(): View
    {
        $this->service->expire();

        return view('mes::system.delegations.index', [
            'delegations' => Delegation::query()
                ->with(['delegator:id,name,username', 'delegatee:id,name,username'])
                ->orderByDesc('id')
                ->paginate(20),
            'users' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'username']),
            'roles' => \Spatie\Permission\Models\Role::query()->where('guard_name', 'mes')->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'delegator_id' => ['required', 'integer', Rule::exists('mes.users', 'id')],
            'delegatee_id' => ['required', 'integer', Rule::exists('mes.users', 'id'), 'different:delegator_id'],
            'role_name' => ['required', 'string', Rule::exists('mes.spatie_roles', 'name')->where('guard_name', 'mes')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], [
            'delegator_id' => '原负责人',
            'delegatee_id' => '代理人',
            'role_name' => '代理角色',
            'starts_at' => '开始时间',
            'ends_at' => '结束时间',
            'reason' => '代理原因',
        ]);

        $delegator = User::query()->findOrFail($data['delegator_id']);
        $delegatee = User::query()->findOrFail($data['delegatee_id']);

        try {
            $this->service->grant(
                $delegator,
                $delegatee,
                $data['role_name'],
                \Illuminate\Support\Carbon::parse($data['starts_at']),
                \Illuminate\Support\Carbon::parse($data['ends_at']),
                $data['reason'] ?? null,
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return back()->withInput()->withErrors(['delegation' => $e->getMessage()]);
        }

        return redirect()->route('mes.system.delegations.index')
            ->with('status', "已授权 {$delegator->name} → {$delegatee->name} 代理 {$data['role_name']}。");
    }

    public function revoke(Delegation $delegation): RedirectResponse
    {
        $this->service->revoke($delegation, '管理员手工撤销');

        return redirect()->route('mes.system.delegations.index')->with('status', '代理已撤销。');
    }
}
