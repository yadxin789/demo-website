<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Customer;
use App\Modules\Ec\Models\CustomerGroup;
use App\Modules\Ec\Services\CustomerService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $query = Customer::with('group:id,name')->orderByDesc('id');

        if ($groupId = $request->query('group_id')) {
            $query->where('group_id', (int) $groupId);
        }
        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('nickname', 'like', "%{$keyword}%")
                    ->orWhere('platform_customer_no', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->paginate(10)->appends($request->query());
        $groups = CustomerGroup::orderBy('name')->get();

        return $this->resourceIndex('客户列表', [
            ['key' => 'nickname', 'label' => '客户'], ['key' => 'group_name', 'label' => '分组'],
            ['key' => 'total_orders', 'label' => '订单数'], ['key' => 'total_amount', 'label' => '累计金额'],
            ['key' => 'last_order_at', 'label' => '最近下单'],
        ], $rows, 'customer', 'ec.customer.show', 'ec.customer.edit', [], 'ec.customer.create', '新建客户',
            filterPartial: 'ec::partials.filters',
            filterData: [
                'filterGroups' => $groups,
                'filterKeywordLabel' => '客户昵称 / 平台编号',
                'filterDateRange' => false,
            ]);
    }

    public function create(): View
    {
        $groups = CustomerGroup::orderBy('name')->get();
        return view('ec::customer.form', ['customer' => null, 'groups' => $groups]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        app(CustomerService::class)->createCustomer($data, TenantContext::currentId());

        return redirect()->route('ec.customer.index')->with('status', '客户已建档');
    }

    public function edit(int $id): View
    {
        $customer = Customer::where('id', $id)->firstOrFail();
        $groups = CustomerGroup::orderBy('name')->get();
        return view('ec::customer.form', compact('customer', 'groups'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $customer = Customer::where('id', $id)->firstOrFail();
        $data = $this->validated($request, $id);
        app(CustomerService::class)->updateCustomer($customer, $data);

        return redirect()->route('ec.customer.show', $id)->with('status', '客户资料已更新');
    }

    public function show(int $id): View
    {
        $customer = Customer::with('group:id,name')->where('id', $id)->firstOrFail();
        $orders = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')
            ->where('buyer_nick', $customer->nickname)
            ->orderBy('id', 'desc')->limit(20)->get();
        $groups = CustomerGroup::orderBy('name')->get();

        return view('ec::customer.show', compact('customer', 'orders', 'groups'));
    }

    public function groups(): View
    {
        $rows = CustomerGroup::orderBy('id')->paginate(10);
        return view('ec::customer.groups', compact('rows'));
    }

    public function groupStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if (CustomerGroup::where('code', $value)->exists()) {
                    $fail('分组编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'rule' => ['nullable', 'string', 'max:255'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        app(CustomerService::class)->createGroup($data);

        return redirect()->route('ec.customer.groups')->with('status', '客户分组已建档');
    }

    private function validated(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'nickname' => ['required', 'string', 'max:120'],
            'platform_customer_no' => ['nullable', 'string', 'max:120'],
            'group_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (! CustomerGroup::where('id', $value)->exists()) {
                    $fail('所选分组不存在');
                }
            }],
        ]);
    }
}
