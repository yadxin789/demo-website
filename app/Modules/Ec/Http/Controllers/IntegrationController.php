<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\IntegrationService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function index(): View
    {
        $tasks = TenantContext::scopeQuery(
            $this->db()->table('sync_tasks')->join('shops', 'shops.id', '=', 'sync_tasks.shop_id'),
            'shops'
        )
            ->select('sync_tasks.*', 'shops.name AS shop_name')->orderBy('sync_tasks.id', 'desc')->get();
        $cursors = TenantContext::scopeQuery(
            $this->db()->table('sync_cursors')->join('shops', 'shops.id', '=', 'sync_cursors.shop_id'),
            'shops'
        )
            ->select('sync_cursors.*', 'shops.name AS shop_name')->get();

        return view('ec::integration.index', compact('tasks', 'cursors'));
    }

    public function sync(Request $request): RedirectResponse
    {
        $shopId = (int) $request->input('shop_id') ?: (int) TenantContext::scopeQuery($this->db()->table('shops'), 'shops')->value('id');
        $object = $request->input('object_type', 'order');

        app(IntegrationService::class)->recordSync($shopId, $object);

        return redirect()->route('ec.integration.index')->with('status', '本地模拟同步任务已记录');
    }
}
