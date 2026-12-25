<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\BatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function index(): View
    {
        $locations = $this->db()->table('warehouse_locations')
            ->join('warehouses', 'warehouses.id', '=', 'warehouse_locations.warehouse_id')
            ->select('warehouse_locations.*', 'warehouses.name AS warehouse_name')
            ->orderBy('warehouse_locations.id')->paginate(10);
        $batches = $this->db()->table('inventory_batches')
            ->join('product_skus', 'product_skus.id', '=', 'inventory_batches.sku_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventory_batches.warehouse_id')
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'inventory_batches.location_id')
            ->select('inventory_batches.*', 'product_skus.sku_code', 'warehouses.name AS warehouse_name', 'warehouse_locations.code AS location_code')
            ->orderBy('inventory_batches.id', 'desc')->paginate(10);
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->get();
        $skus = $this->db()->table('product_skus')->where('status', 'active')->orderBy('sku_code')->get();
        $locationOptions = $this->db()->table('warehouse_locations')->where('status', 'active')->orderBy('code')->get();

        return view('ec::batch.index', compact('locations', 'batches', 'warehouses', 'skus', 'locationOptions'));
    }

    public function locationStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('warehouse_locations')->where('code', $value)->exists()) {
                    $fail('库位编码已存在');
                }
            }],
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->exists()) {
                    $fail('所选仓库不存在');
                }
            }],
            'aisle' => ['nullable', 'string', 'max:20'],
            'shelf' => ['nullable', 'string', 'max:20'],
            'layer' => ['nullable', 'string', 'max:20'],
            'capacity' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
        app(BatchService::class)->createLocation($data);

        return redirect()->route('ec.batch.index')->with('status', '库位已建档');
    }

    public function batchStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sku_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('product_skus')->where('id', $value)->exists()) {
                    $fail('所选 SKU 不存在');
                }
            }],
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->exists()) {
                    $fail('所选仓库不存在');
                }
            }],
            'location_id' => ['nullable', 'integer'],
            'batch_no' => ['required', 'string', 'max:64'],
            'produced_at' => ['nullable', 'date'],
            'expire_at' => ['nullable', 'date'],
            'qty' => ['required', 'integer', 'min:0'],
            'locked' => ['nullable', 'boolean'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        app(BatchService::class)->createBatch($data);

        return redirect()->route('ec.batch.index')->with('status', '批次台账已登记');
    }
}
