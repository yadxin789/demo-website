<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function adjust(): View
    {
        $skus = $this->db()->table('product_skus')->where('status', 'active')->orderBy('sku_code')->get();
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->get();

        return view('ec::inventory.adjust', compact('skus', 'warehouses'));
    }

    public function adjustStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sku_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('product_skus')->where('id', $value)->exists()) {
                    $fail('所选 SKU 不存在');
                }
            }],
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->where('status', 'active')->exists()) {
                    $fail('所选仓库不存在或已停用');
                }
            }],
            'type' => ['required', 'string', 'in:inbound,outbound,adjust'],
            'quantity' => ['required', 'integer', 'min:1'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $db = $this->db();
        $db->transaction(function () use ($db, $data) {
            $inventory = $db->table('inventories')
                ->where('sku_id', $data['sku_id'])->where('warehouse_id', $data['warehouse_id'])->first();

            $available = (int) ($inventory->available_qty ?? 0);
            $delta = match ($data['type']) {
                'inbound' => $data['quantity'],
                'outbound' => -$data['quantity'],
                default => 0,
            };

            if ($data['type'] === 'outbound' && $available < $data['quantity']) {
                abort(422, '可用库存不足，无法出库');
            }

            $newAvailable = $available + $delta;
            $codePrefix = $data['type'] === 'inbound' ? 'IN' : ($data['type'] === 'outbound' ? 'OUT' : 'ADJ');
            $docCode = $codePrefix . '-' . date('YmdHis') . '-' . random_int(100, 999);

            $docId = $db->table('inventory_documents')->insertGetId([
                'code' => $docCode, 'type' => $data['type'], 'warehouse_id' => $data['warehouse_id'],
                'status' => 'completed', 'remark' => $data['remark'], 'operator_id' => auth('ec')->id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($inventory) {
                $db->table('inventories')->where('id', $inventory->id)->update([
                    'available_qty' => $newAvailable, 'last_changed_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $db->table('inventories')->insert([
                    'sku_id' => $data['sku_id'], 'warehouse_id' => $data['warehouse_id'],
                    'available_qty' => $newAvailable, 'reserved_qty' => 0, 'in_transit_qty' => 0,
                    'safety_min' => 10, 'safety_max' => 100, 'last_changed_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $db->table('inventory_flows')->insert([
                'document_id' => $docId, 'sku_id' => $data['sku_id'], 'warehouse_id' => $data['warehouse_id'],
                'quantity' => $delta, 'balance' => $newAvailable, 'remark' => $data['remark'], 'created_at' => now(),
            ]);

            EcAuditLogger::log('inventory.adjust', $docCode, ['type' => $data['type'], 'qty' => $data['quantity']]);
        });

        return redirect()->route('ec.inventory.index')->with('status', '库存调整已入账');
    }

    public function reservations(): View
    {
        $rows = $this->db()->table('inventory_reservations')
            ->join('product_skus', 'product_skus.id', '=', 'inventory_reservations.sku_id')
            ->join('platform_orders', 'platform_orders.id', '=', 'inventory_reservations.order_id')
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
