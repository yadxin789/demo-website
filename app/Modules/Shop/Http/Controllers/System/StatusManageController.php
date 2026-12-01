<?php

namespace App\Modules\Shop\Http\Controllers\System;

use App\Modules\Shop\Http\Controllers\Controller;
use App\Modules\Shop\Http\Requests\System\StatusRequest;
use App\Modules\Shop\Models\Status;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 通用状态字典管理：账号状态、单据状态等枚举值的维护入口。
 */
class StatusManageController extends Controller
{
    private const BUILTIN_USER_CODES = ['active', 'inactive'];

    public function index(): View
    {
        $statuses = Status::orderBy('group')->orderBy('sort_order')->orderBy('id')->get();

        return view('shop::system.statuses.index', compact('statuses'));
    }

    public function create(): View
    {
        return view('shop::system.statuses.create');
    }

    public function store(StatusRequest $request): RedirectResponse
    {
        Status::create($request->validated());

        return redirect()->route('shop.admin.statuses.index')->with('status', '状态项已创建');
    }

    public function edit(Status $status): View
    {
        return view('shop::system.statuses.edit', compact('status'));
    }

    public function update(StatusRequest $request, Status $status): RedirectResponse
    {
        $status->update($request->validated());

        return redirect()->route('shop.admin.statuses.index')->with('status', '状态项已更新');
    }

    public function destroy(Status $status): RedirectResponse
    {
        if ($status->group === 'user' && in_array($status->code, self::BUILTIN_USER_CODES, true)) {
            return redirect()->route('shop.admin.statuses.index')->with('error', '账号内置状态不能删除');
        }

        $status->delete();

        return redirect()->route('shop.admin.statuses.index')->with('status', '状态项已删除');
    }
}
