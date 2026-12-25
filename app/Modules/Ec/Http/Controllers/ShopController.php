<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Shop;
use App\Modules\Ec\Services\ShopService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(): View
    {
        $rows = Shop::with('platform:id,name')->orderBy('id')->paginate(10);

        $rowActions = [
            ['label' => '关闭店铺', 'route' => 'ec.shop.close', 'method' => 'POST', 'variant' => 'btn-outline-danger', 'confirm' => '确定关闭该店铺？关闭后不可再上架新商品。'],
        ];

        return $this->resourceIndex('店铺列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '店铺'],
            ['key' => 'platform_name', 'label' => '平台'], ['key' => 'auth_status', 'label' => '授权'],
            ['key' => 'last_synced_at', 'label' => '最近同步'],
        ], $rows, 'shop', 'ec.shop.show', 'ec.shop.edit', $rowActions, 'ec.shop.create', '新建店铺');
    }

    public function create(): View
    {
        $platforms = $this->db()->table('platforms')->orderBy('sort')->get();
        return view('ec::shop.create', compact('platforms'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedShop($request, null);
        $id = app(ShopService::class)->createShop($data, TenantContext::currentId());

        return redirect()->route('ec.shop.show', $id)->with('status', '店铺已创建');
    }

    public function show(int $id): View
    {
        $shop = $this->shop($id);
        $credentials = $this->db()->table('shop_credentials')->where('shop_id', $id)->get();
        $orders = TenantContext::scopeQuery($this->db()->table('platform_orders'), 'platform_orders')->where('shop_id', $id)->limit(10)->get();

        $actions = [
            ['label' => '编辑档案', 'route' => 'ec.shop.edit', 'method' => 'GET', 'variant' => 'btn-outline-secondary'],
            ['label' => '店铺凭证', 'route' => 'ec.shop.credentials', 'method' => 'GET', 'variant' => 'btn-outline-secondary'],
        ];
        if ($shop->status !== 'closed') {
            $actions[] = ['label' => '关闭店铺', 'route' => 'ec.shop.close', 'method' => 'POST', 'variant' => 'btn-outline-danger', 'confirm' => '确定关闭该店铺？关闭后不可再上架新商品。'];
        }

        return $this->resourceShow('店铺详情：' . $shop->name, [
            ['label' => '店铺编码', 'value' => $shop->code],
            ['label' => '所属平台', 'value' => $shop->platform_name],
            ['label' => '店铺类型', 'value' => $shop->shop_type ?: '—'],
            ['label' => '经营状态', 'value' => $shop->status],
            ['label' => '授权状态', 'value' => $shop->auth_status],
            ['label' => '负责人', 'value' => $shop->owner ?: '—'],
            ['label' => '联系人 / 电话', 'value' => trim(($shop->contact ?: '') . ' ' . ($shop->phone ?: '')) ?: '—'],
            ['label' => '最近同步', 'value' => (string) $shop->last_synced_at],
        ], $orders, [
            ['key' => 'order_no', 'label' => '订单号'], ['key' => 'buyer_nick', 'label' => '买家'],
            ['key' => 'paid_amount', 'label' => '实付'], ['key' => 'order_status', 'label' => '状态'],
        ], null, $shop->id, $actions, null, '关联订单');
    }

    public function edit(int $id): View
    {
        $shop = $this->shop($id);
        $platforms = $this->db()->table('platforms')->orderBy('sort')->get();
        return view('ec::shop.edit', compact('shop', 'platforms'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $shop = $this->shop($id);
        $data = $this->validatedShop($request, $id);

        app(ShopService::class)->updateShop($shop, $data);

        return redirect()->route('ec.shop.show', $id)->with('status', '店铺档案已更新');
    }

    public function close(int $id): RedirectResponse
    {
        $shop = $this->shop($id);
        app(ShopService::class)->closeShop($shop);

        return redirect()->route('ec.shop.index')->with('status', '店铺已关闭');
    }

    public function credentials(int $id): View
    {
        $shop = $this->shop($id);
        $rows = $this->db()->table('shop_credentials')->where('shop_id', $id)->get();
        return view('ec::shop.credentials', compact('shop', 'rows'));
    }

    public function credentialUpdate(Request $request, int $id, int $credential): RedirectResponse
    {
        $shop = $this->shop($id);
        $row = $this->db()->table('shop_credentials')->where('id', $credential)->where('shop_id', $id)->firstOrFail();

        $data = $request->validate([
            'app_key' => ['nullable', 'string', 'max:120'],
            'token' => ['nullable', 'string', 'max:120'],
            'expires_at' => ['nullable', 'date'],
            'auth_status' => ['required', 'string', 'in:authorized,expiring,revoked'],
            'remark' => ['nullable', 'string'],
        ]);

        app(ShopService::class)->updateCredential($row, $shop, $data);

        return back()->with('status', '店铺凭证已更新，授权状态已同步到店铺');
    }

    private function validatedShop(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('shops')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('店铺编码已存在');
                }
            }],
            'platform_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (! $this->db()->table('platforms')->where('id', $value)->exists()) {
                    $fail('所选平台不存在');
                }
            }],
            'name' => ['required', 'string', 'max:180'],
            'shop_type' => ['nullable', 'string', 'max:32'],
            'contact' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string'],
            'owner' => ['nullable', 'string', 'max:120'],
            'auth_status' => ['required', 'string', 'in:authorized,expiring,revoked'],
            'status' => ['nullable', 'string', 'in:active,disabled,closed'],
        ]);
    }

    private function shop(int $id): Shop
    {
        return Shop::with('platform:id,name')->where('id', $id)->firstOrFail();
    }
}
