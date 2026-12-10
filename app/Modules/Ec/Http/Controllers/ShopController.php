<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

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

        return $this->resourceIndex('店铺列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '店铺'],
            ['key' => 'platform_name', 'label' => '平台'], ['key' => 'auth_status', 'label' => '授权'],
            ['key' => 'last_synced_at', 'label' => '最近同步'],
        ], $rows, 'shop', 'ec.shop.show', 'ec.shop.edit');
    }

    public function show(int $id): View
    {
        $shop = $this->shop($id);
        $credentials = $this->db()->table('shop_credentials')->where('shop_id', $id)->get();
        $orders = $this->db()->table('platform_orders')->where('shop_id', $id)->limit(10)->get();

        return $this->resourceShow('店铺详情：' . $shop->name, [
            ['label' => '店铺编码', 'value' => $shop->code],
            ['label' => '所属平台', 'value' => $shop->platform_name],
            ['label' => '经营状态', 'value' => $shop->status],
            ['label' => '授权状态', 'value' => $shop->auth_status],
            ['label' => '负责人', 'value' => $shop->owner ?: '—'],
            ['label' => '最近同步', 'value' => (string) $shop->last_synced_at],
        ], $orders, [
            ['key' => 'order_no', 'label' => '订单号'], ['key' => 'buyer_nick', 'label' => '买家'],
            ['key' => 'paid_amount', 'label' => '实付'], ['key' => 'order_status', 'label' => '状态'],
        ]);
    }

    public function edit(int $id): View
    {
        $shop = $this->shop($id);
        $platforms = $this->db()->table('platforms')->orderBy('sort')->get();
        return view('ec::shop.edit', compact('shop', 'platforms'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'contact' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string'],
            'status' => ['required', 'string', 'max:24'],
            'remark' => ['nullable', 'string'],
        ]);

        $this->db()->table('shops')->where('id', $id)->update($data + ['updated_at' => now()]);
        return redirect()->route('ec.shop.show', $id)->with('status', '店铺档案已更新');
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

    private function shop(int $id)
    {
        return $this->db()->table('shops')
            ->join('platforms', 'platforms.id', '=', 'shops.platform_id')
            ->select('shops.*', 'platforms.name AS platform_name')
            ->where('shops.id', $id)->firstOrFail();
    }
}
