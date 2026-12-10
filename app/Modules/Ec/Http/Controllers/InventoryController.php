<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('inventories')
            ->join('product_skus', 'product_skus.id', '=', 'inventories.sku_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id')
            ->select('inventories.*', 'product_skus.sku_code', 'warehouses.name AS warehouse_name')
            ->orderBy('inventories.id')->paginate(10);

        return $this->resourceIndex('库存台账', [
            ['key' => 'sku_code', 'label' => 'SKU'], ['key' => 'warehouse_name', 'label' => '仓库'],
            ['key' => 'available_qty', 'label' => '可用'], ['key' => 'reserved_qty', 'label' => '预留'],
            ['key' => 'safety_min', 'label' => '安全下限'],
        ], $rows, 'inventory');
    }

    public function documents(): View
    {
        $rows = $this->db()->table('inventory_documents')
            ->join('warehouses', 'warehouses.id', '=', 'inventory_documents.warehouse_id')
            ->select('inventory_documents.*', 'warehouses.name AS warehouse_name')->paginate(10);
        return $this->resourceIndex('库存单据', [
            ['key' => 'code', 'label' => '单号'], ['key' => 'type', 'label' => '类型'],
            ['key' => 'warehouse_name', 'label' => '仓库'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'created_at', 'label' => '创建时间'],
        ], $rows, 'inventory-document', 'ec.inventory.document.show');
    }

    public function documentShow(int $id): View
    {
        $doc = $this->db()->table('inventory_documents')->join('warehouses', 'warehouses.id', '=', 'inventory_documents.warehouse_id')
            ->select('inventory_documents.*', 'warehouses.name AS warehouse_name')->where('inventory_documents.id', $id)->firstOrFail();
        $flows = $this->db()->table('inventory_flows')->where('document_id', $id)->get();

        return $this->resourceShow('库存单据：' . $doc->code, [
            ['label' => '类型', 'value' => $doc->type], ['label' => '仓库', 'value' => $doc->warehouse_name],
            ['label' => '状态', 'value' => $doc->status], ['label' => '备注', 'value' => $doc->remark ?: '—'],
        ], $flows, [
            ['key' => 'sku_id', 'label' => 'SKU ID'], ['key' => 'quantity', 'label' => '数量'],
            ['key' => 'balance', 'label' => '结存'], ['key' => 'remark', 'label' => '备注'],
        ]);
    }

    public function warehouses(): View
    {
        $rows = $this->db()->table('warehouses')->paginate(10);
        return $this->resourceIndex('仓库列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '仓库'],
            ['key' => 'manager', 'label' => '负责人'], ['key' => 'status', 'label' => '状态'],
        ], $rows, 'warehouse');
    }

    public function warnings(): View
    {
        $rows = $this->db()->table('inventories')
            ->join('product_skus', 'product_skus.id', '=', 'inventories.sku_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id')
            ->whereColumn('available_qty', '<', 'safety_min')
            ->select('inventories.*', 'product_skus.sku_code', 'warehouses.name AS warehouse_name')->paginate(10);

        return $this->resourceIndex('库存预警', [
            ['key' => 'sku_code', 'label' => 'SKU'], ['key' => 'warehouse_name', 'label' => '仓库'],
            ['key' => 'available_qty', 'label' => '可用'], ['key' => 'safety_min', 'label' => '安全下限'],
        ], $rows, 'inventory-warning');
    }

    public function syncLogs(): View
    {
        $rows = $this->db()->table('inventory_sync_logs')
            ->join('shops', 'shops.id', '=', 'inventory_sync_logs.shop_id')
            ->select('inventory_sync_logs.*', 'shops.name AS shop_name')->orderBy('id', 'desc')->paginate(10);

        return $this->resourceIndex('库存同步日志', [
            ['key' => 'shop_name', 'label' => '店铺'], ['key' => 'direction', 'label' => '方向'],
            ['key' => 'quantity', 'label' => '数量'], ['key' => 'status', 'label' => '状态'],
            ['key' => 'synced_at', 'label' => '同步时间'],
        ], $rows, 'inventory-sync-log');
    }
}
