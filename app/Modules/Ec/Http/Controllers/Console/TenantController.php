<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers\Console;

use App\Modules\Ec\Http\Controllers\Controller;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 多租户概览（演示级）：按租户汇总店铺/商品/订单/客户数量。
 * 行级数据范围过滤在查询层统一收口；当前演示环境默认租户承载全部数据。
 */
class TenantController extends Controller
{
    public function index(): View
    {
        $db = $this->db();
        $tenants = $db->table('tenants')->orderBy('id')->get();

        $rows = [];
        foreach ($tenants as $tenant) {
            $rows[] = [
                'id' => $tenant->id,
                'code' => $tenant->code,
                'name' => $tenant->name,
                'contact' => $tenant->contact ?: '—',
                'plan' => $tenant->plan,
                'status' => $tenant->status,
                'shops' => $db->table('shops')->where('tenant_id', $tenant->id)->count(),
                'products' => $db->table('products')->where('tenant_id', $tenant->id)->count(),
                'orders' => $db->table('platform_orders')->where('tenant_id', $tenant->id)->count(),
                'customers' => $db->table('customers')->where('tenant_id', $tenant->id)->count(),
                'remark' => $tenant->remark ?: '—',
            ];
        }

        return view('ec::console.tenants', compact('rows'));
    }

    public function switch(Request $request, int $id): RedirectResponse
    {
        if (! TenantContext::isValid($id)) {
            return back()->with('error', '所选租户不存在或已停用');
        }
        TenantContext::set($id);

        return back()->with('status', '已切换到当前演示租户，业务列表按该租户过滤');
    }
}
