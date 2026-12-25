<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\PackingService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PackingController extends Controller
{
    public function index(): View
    {
        $readyOrders = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')
            ->whereIn('order_status', ['paid'])
            ->orderBy('id', 'desc')->limit(20)->get();
        $tasks = TenantContext::scopeQuery(
            $this->db()->table('picking_tasks')
            ->join('platform_orders', 'platform_orders.id', '=', 'picking_tasks.order_id'),
            'picking_tasks'
        )
            ->select('picking_tasks.*', 'platform_orders.order_no')
            ->orderBy('picking_tasks.id', 'desc')->paginate(10);
        $packages = TenantContext::scopeQuery(
            $this->db()->table('packages')
            ->join('platform_orders', 'platform_orders.id', '=', 'packages.order_id')
            ->leftJoin('express_companies', 'express_companies.id', '=', 'packages.express_company_id'),
            'packages'
        )
            ->select('packages.*', 'platform_orders.order_no', 'express_companies.name AS express_name')
            ->orderBy('packages.id', 'desc')->paginate(10);
        $expresses = $this->db()->table('express_companies')->where('status', 'active')->get();
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->get();
        $skus = $this->db()->table('product_skus')->where('status', 'active')->orderBy('sku_code')->get();

        return view('ec::packing.index', compact('readyOrders', 'tasks', 'packages', 'expresses', 'warehouses', 'skus'));
    }

    public function pickingStore(Request $request, int $order): RedirectResponse
    {
        $orderRow = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('id', $order)->firstOrFail();
        $warehouseId = $request->input('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $taskId = app(PackingService::class)->createPicking($orderRow, $warehouseId, (int) auth('ec')->id());
        if ($taskId === null) {
            return back()->with('error', '该订单已生成拣货任务');
        }

        return redirect()->route('ec.packing.index')->with('status', '拣货任务已生成');
    }

    public function pickingDone(int $id): RedirectResponse
    {
        $task = TenantContext::scopeQuery($this->db()->table('picking_tasks'), 'picking_tasks')->where('id', $id)->firstOrFail();
        app(PackingService::class)->donePicking($task, (int) auth('ec')->id());

        return redirect()->route('ec.packing.index')->with('status', '拣货完成，进入复核');
    }

    public function review(int $id, string $decision): RedirectResponse
    {
        $task = TenantContext::scopeQuery($this->db()->table('picking_tasks'), 'picking_tasks')->where('id', $id)->firstOrFail();
        app(PackingService::class)->reviewPicking($task, $decision, (int) auth('ec')->id());

        return redirect()->route('ec.packing.index')->with('status', $decision === 'passed' ? '复核通过，可打包' : '已标记复核差异');
    }

    public function packageStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'sku_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        app(PackingService::class)->createPackage($data);

        return redirect()->route('ec.packing.index')->with('status', '包裹已生成，可选择物流发货');
    }

    public function packageShip(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'express_company_id' => ['required', 'integer'],
            'tracking_no' => ['required', 'string', 'max:120'],
        ]);
        $package = TenantContext::scopeQuery($this->db()->table('packages'), 'packages')->where('id', $id)->firstOrFail();
        app(PackingService::class)->shipPackage($package, $data);

        return redirect()->route('ec.packing.index')->with('status', '包裹已交接发货，履约状态回写订单');
    }

    public function expressStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('express_companies')->where('code', $value)->exists()) {
                    $fail('物流编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'tracking_url' => ['nullable', 'string', 'max:255'],
        ]);
        app(PackingService::class)->createExpress($data);

        return redirect()->route('ec.packing.index')->with('status', '物流公司已添加');
    }
}
