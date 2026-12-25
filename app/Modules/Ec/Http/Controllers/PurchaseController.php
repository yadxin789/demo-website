<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Supplier;
use App\Modules\Ec\Services\PurchaseService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    // ---- 供应商 ----

    public function suppliers(): View
    {
        $rows = Supplier::orderBy('id')->paginate(10);
        return view('ec::purchase.suppliers', compact('rows'));
    }

    public function supplierStore(Request $request): RedirectResponse
    {
        $data = $this->validatedSupplier($request, null);
        app(PurchaseService::class)->createSupplier($data);

        return redirect()->route('ec.supplier.index')->with('status', '供应商已建档');
    }

    public function supplierToggle(int $id): RedirectResponse
    {
        $supplier = $this->db()->table('suppliers')->where('id', $id)->firstOrFail();
        app(PurchaseService::class)->toggleSupplier($supplier);

        return redirect()->route('ec.supplier.index')->with('status', '供应商状态已更新');
    }

    // ---- 采购申请 ----

    public function requests(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('purchase_requests')
            ->join('product_skus', 'product_skus.id', '=', 'purchase_requests.sku_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_requests.supplier_id'),
            'purchase_requests'
        )
            ->select('purchase_requests.*', 'product_skus.sku_code', 'suppliers.name AS supplier_name')
            ->orderBy('purchase_requests.id', 'desc')->paginate(10);
        $skus = TenantContext::scopeQuery($this->db()->table('product_skus'), 'product_skus')->where('status', 'active')->orderBy('sku_code')->get();
        $suppliers = $this->db()->table('suppliers')->where('status', 'active')->orderBy('name')->get();

        return view('ec::purchase.requests', compact('rows', 'skus', 'suppliers'));
    }

    public function requestStore(Request $request): RedirectResponse
    {
        $data = $this->validatedRequest($request);
        app(PurchaseService::class)->createRequest($data, (int) auth('ec')->id());

        return redirect()->route('ec.request.index')->with('status', '采购申请已保存，可提交审批');
    }

    public function requestApprove(Request $request, int $id, string $decision): RedirectResponse
    {
        $requestRow = TenantContext::scopeQuery(
            $this->db()->table('purchase_requests'), 'purchase_requests'
        )->where('id', $id)->firstOrFail();
        $status = app(PurchaseService::class)->approveRequest($requestRow, $decision, (int) auth('ec')->id());

        return redirect()->route('ec.request.index')->with('status', "采购申请已{$status}");
    }

    // ---- 采购单 ----

    public function orders(): View
    {
        $rows = TenantContext::scopeQuery(
            $this->db()->table('purchase_orders')
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->join('warehouses', 'warehouses.id', '=', 'purchase_orders.warehouse_id'),
            'purchase_orders'
        )
            ->select('purchase_orders.*', 'suppliers.name AS supplier_name', 'warehouses.name AS warehouse_name')
            ->orderBy('purchase_orders.id', 'desc')->paginate(10);
        $suppliers = $this->db()->table('suppliers')->where('status', 'active')->orderBy('name')->get();
        $warehouses = $this->db()->table('warehouses')->where('status', 'active')->orderBy('id')->get();
        $pending = TenantContext::scopeQuery($this->db()->table('purchase_requests'), 'purchase_requests')
            ->where('status', 'approved')->get();
        $skus = $this->db()->table('product_skus')->where('status', 'active')->orderBy('sku_code')->get();

        return view('ec::purchase.orders', compact('rows', 'suppliers', 'warehouses', 'pending', 'skus'));
    }

    public function orderStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('suppliers')->where('id', $value)->exists()) {
                    $fail('所选供应商不存在');
                }
            }],
            'warehouse_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('warehouses')->where('id', $value)->where('status', 'active')->exists()) {
                    $fail('所选仓库不存在或已停用');
                }
            }],
            'request_id' => ['nullable', 'integer'],
            'sku_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0'],
            'expected_at' => ['nullable', 'date'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        app(PurchaseService::class)->createOrder($data, (int) auth('ec')->id());

        return redirect()->route('ec.po.index')->with('status', '采购单已生成，待到货登记');
    }

    public function orderArrive(int $id): RedirectResponse
    {
        $order = TenantContext::scopeQuery(
            $this->db()->table('purchase_orders'), 'purchase_orders'
        )->where('id', $id)->firstOrFail();
        $ok = app(PurchaseService::class)->arriveOrder($order, (int) auth('ec')->id());
        if (! $ok) {
            return back()->with('error', '该采购单已到货');
        }

        return redirect()->route('ec.po.index')->with('status', '到货已登记，库存与流水已增加');
    }

    private function validatedSupplier(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('suppliers')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('供应商编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'contact' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'settlement_method' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'string', 'in:active,disabled'],
            'remark' => ['nullable', 'string'],
        ]);
    }

    private function validatedRequest(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'sku_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('product_skus')->where('id', $value)->exists()) {
                    $fail('所选 SKU 不存在');
                }
            }],
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:160'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
