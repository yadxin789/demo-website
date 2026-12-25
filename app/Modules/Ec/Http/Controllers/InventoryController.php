<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\InventoryService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $query = TenantContext::scopeQuery(
            $this->db()->table('inventories')
            ->join('product_skus', 'product_skus.id', '=', 'inventories.sku_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id'),
            'product_skus'
        )
            ->select('inventories.*', 'product_skus.sku_code', 'warehouses.name AS warehouse_name');

        if ($warehouseId = $request->query('warehouse_id')) {
            $query->where('inventories.warehouse_id', (int) $warehouseId);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where('product_skus.sku_code', 'like', "%{$keyword}%");
        }

        $rows = $query->orderBy('inventories.id')->paginate(10)->appends($request->query());
        $warehouses = $this->db()->table('warehouses')->orderBy('id')->get(['id', 'name']);

        return $this->resourceIndex('库存台账', [
            ['key' => 'sku_code', 'label' => 'SKU'], ['key' => 'warehouse_name', 'label' => '仓库'],
            ['key' => 'available_qty', 'label' => '可用'], ['key' => 'reserved_qty', 'label' => '预留'],
            ['key' => 'safety_min', 'label' => '安全下限'],
        ], $rows, 'inventory', filterPartial: 'ec::partials.filters', filterData: [
            'filterWarehouses' => $warehouses,
            'filterKeywordLabel' => 'SKU 编码',
            'filterDateRange' => false,
        ]);
    }

    public function documents(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('inventory_documents')
            ->join('warehouses', 'warehouses.id', '=', 'inventory_documents.warehouse_id'),
            'inventory_documents'
        )
            ->select('inventory_documents.*', 'warehouses.name AS warehouse_name')->paginate(10);
        return $this->resourceIndex('库存单据', [
            ['key' => 'code', 'label' => '单号'], ['key' => 'type', 'label' => '类型'],
            ['key' => 'warehouse_name', 'label' => '仓库'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'created_at', 'label' => '创建时间'],
        ], $rows, 'inventory-document', 'ec.inventory.document.show');
    }

    public function documentShow(int $id): View
    {
        $doc = TenantContext::scopeQuery(
            $this->db()->table('inventory_documents')->join('warehouses', 'warehouses.id', '=', 'inventory_documents.warehouse_id'),
            'inventory_documents'
        )
            ->select('inventory_documents.*', 'warehouses.name AS warehouse_name')->where('inventory_documents.id', $id)->firstOrFail();
        $flows = $this->db()->table('inventory_flows')
            ->leftJoin('inventory_batches', 'inventory_batches.id', '=', 'inventory_flows.batch_id')
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'inventory_flows.location_id')
            ->where('inventory_flows.document_id', $id)
            ->select('inventory_flows.*', 'inventory_batches.batch_no', 'warehouse_locations.code AS location_code')
            ->get();

        return $this->resourceShow('库存单据：' . $doc->code, [
            ['label' => '类型', 'value' => $doc->type], ['label' => '仓库', 'value' => $doc->warehouse_name],
            ['label' => '状态', 'value' => $doc->status], ['label' => '备注', 'value' => $doc->remark ?: '—'],
        ], $flows, [
            ['key' => 'sku_id', 'label' => 'SKU ID'], ['key' => 'batch_no', 'label' => '批次'],
            ['key' => 'location_code', 'label' => '库位'], ['key' => 'quantity', 'label' => '数量'],
            ['key' => 'balance', 'label' => '结存'], ['key' => 'remark', 'label' => '备注'],
        ]);
    }

    public function adjust(): View
    {
        $skus = $this->db()->table('product_skus')->where('status', 'active')->orderBy('sku_code')->get();
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->get();

        return view('ec::inventory.adjust', compact('skus', 'warehouses'));
    }

    public function adjustStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->where('status', 'active')->exists()) {
                    $fail('所选仓库不存在或已停用');
                }
            }],
            'type' => ['required', 'string', 'in:inbound,outbound,adjust'],
            'remark' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('product_skus')->where('id', $value)->exists()) {
                    $fail('所选 SKU 不存在');
                }
            }],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        app(InventoryService::class)->adjustStock($data, (int) auth('ec')->id());

        return redirect()->route('ec.inventory.index')->with('status', '库存调整已入账');
    }

    public function reservations(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('inventory_reservations')
            ->join('product_skus', 'product_skus.id', '=', 'inventory_reservations.sku_id')
            ->join('platform_orders', 'platform_orders.id', '=', 'inventory_reservations.order_id'),
            'platform_orders'
        )
            ->select('inventory_reservations.*', 'product_skus.sku_code', 'platform_orders.order_no')
            ->orderBy('inventory_reservations.id', 'desc')->paginate(10);

        return $this->resourceIndex('库存预留', [
            ['key' => 'order_no', 'label' => '订单'], ['key' => 'sku_code', 'label' => 'SKU'],
            ['key' => 'qty', 'label' => '预留数量'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'reserved_at', 'label' => '预留时间'],
        ], $rows, 'inventory-reservation');
    }

    public function warehouses(): View
    {
        $rows = $this->db()->table('warehouses')->paginate(10);
        return $this->resourceIndex('仓库列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '仓库'],
            ['key' => 'manager', 'label' => '负责人'], ['key' => 'status', 'label' => '状态'],
        ], $rows, 'warehouse', null, 'ec.inventory.warehouse.edit', [], 'ec.inventory.warehouse.create', '新建仓库');
    }

    public function warehouseCreate(): View
    {
        return view('ec::inventory.warehouse-form');
    }

    public function warehouseStore(Request $request): RedirectResponse
    {
        $data = $this->validatedWarehouse($request, null);
        app(InventoryService::class)->createWarehouse($data);

        return redirect()->route('ec.inventory.warehouses')->with('status', '仓库已创建');
    }

    public function warehouseEdit(int $id): View
    {
        $warehouse = $this->db()->table('warehouses')->where('id', $id)->firstOrFail();
        return view('ec::inventory.warehouse-form', compact('warehouse'));
    }

    public function warehouseUpdate(Request $request, int $id): RedirectResponse
    {
        $warehouse = $this->db()->table('warehouses')->where('id', $id)->firstOrFail();
        $data = $this->validatedWarehouse($request, $id);
        app(InventoryService::class)->updateWarehouse($warehouse, $data);

        return redirect()->route('ec.inventory.warehouses')->with('status', '仓库已更新');
    }

    private function validatedWarehouse(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('warehouses')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('仓库编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string'],
            'manager' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
    }

    public function warnings(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('inventories')
            ->join('product_skus', 'product_skus.id', '=', 'inventories.sku_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id'),
            'product_skus'
        )
            ->whereColumn('available_qty', '<', 'safety_min')
            ->select('inventories.*', 'product_skus.sku_code', 'product_skus.sale_price',
                'warehouses.name AS warehouse_name',
                $this->db()->raw('MAX(0, safety_min - available_qty) AS gap_qty'),
                $this->db()->raw('MAX(0, safety_max - available_qty) AS suggested_qty'))
            ->orderByDesc('gap_qty')->paginate(10);

        return view('ec::inventory.warnings', compact('rows'));
    }

    public function syncLogs(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('inventory_sync_logs')->join('shops', 'shops.id', '=', 'inventory_sync_logs.shop_id'),
            'shops'
        )
            ->select('inventory_sync_logs.*', 'shops.name AS shop_name')->orderBy('id', 'desc')->paginate(10);

        return $this->resourceIndex('库存同步日志', [
            ['key' => 'shop_name', 'label' => '店铺'], ['key' => 'direction', 'label' => '方向'],
            ['key' => 'quantity', 'label' => '数量'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'synced_at', 'label' => '同步时间'],
        ], $rows, 'inventory-sync-log');
    }
}
