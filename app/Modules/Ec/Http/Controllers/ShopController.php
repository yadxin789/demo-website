<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('shops')
            ->join('platforms', 'platforms.id', '=', 'shops.platform_id')
            ->select('shops.*', 'platforms.name AS platform_name')
            ->orderBy('shops.id')->paginate(10);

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

        $id = $this->db()->table('shops')->insertGetId($data + [
            'nickname' => $data['name'],
            'last_synced_at' => now(),
            'settings' => json_encode(['currency' => 'CNY']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->db()->table('shop_credentials')->insert([
            'shop_id' => $id, 'credential_type' => 'api_token',
            'app_key_masked' => 'AK****' . substr($data['code'], -2),
            'token_masked' => 'TOK****' . substr($data['code'], -2),
            'expires_at' => now()->addMonth(), 'auth_status' => $data['auth_status'],
            'last_verified_at' => now(), 'remark' => '本地演示脱敏凭证，不发起真实授权',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        EcAuditLogger::log('shop.create', $data['name'], ['code' => $data['code']]);

        return redirect()->route('ec.shop.show', $id)->with('status', '店铺已创建');
    }

    public function show(int $id): View
    {
        $shop = $this->shop($id);
        $credentials = $this->db()->table('shop_credentials')->where('shop_id', $id)->get();
        $orders = $this->db()->table('platform_orders')->where('shop_id', $id)->limit(10)->get();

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

        $this->db()->table('shops')->where('id', $id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('shop.update', $shop->name, ['code' => $shop->code]);

        return redirect()->route('ec.shop.show', $id)->with('status', '店铺档案已更新');
    }

    public function close(int $id): RedirectResponse
    {
        $shop = $this->shop($id);
        $this->db()->table('shops')->where('id', $id)->update([
            'status' => 'closed', 'updated_at' => now(),
        ]);
        EcAuditLogger::log('shop.close', $shop->name, ['code' => $shop->code]);

        return redirect()->route('ec.shop.index')->with('status', '店铺已关闭');
    }

    public function credentials(int $id): View
    {
        $shop = $this->shop($id);
        $rows = $this->db()->table('shop_credentials')->where('shop_id', $id)->get();
        return $this->resourceIndex('店铺凭证：' . $shop->name, [
            ['key' => 'credential_type', 'label' => '类型'], ['key' => 'app_key_masked', 'label' => 'App Key'],
            ['key' => 'token_masked', 'label' => 'Token'], ['key' => 'auth_status', 'label' => '授权状态'],
            ['key' => 'expires_at', 'label' => '过期时间'],
        ], $rows, 'shop-credential');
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

    private function shop(int $id)
    {
        return $this->db()->table('shops')
            ->join('platforms', 'platforms.id', '=', 'shops.platform_id')
            ->select('shops.*', 'platforms.name AS platform_name')
            ->where('shops.id', $id)->firstOrFail();
    }
}
