<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlatformController extends Controller
{
    public function index(): \Illuminate\View\View
    {
        $rows = $this->db()->table('platforms')
            ->leftJoin('shops', 'shops.platform_id', '=', 'platforms.id')
            ->select('platforms.*', $this->db()->raw('COUNT(shops.id) AS shop_count'))
            ->groupBy('platforms.id')->orderBy('platforms.sort')->paginate(10);

        return $this->resourceIndex('平台列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '平台'],
            ['key' => 'status', 'label' => '状态'], ['key' => 'shop_count', 'label' => '店铺数'],
        ], $rows, 'platform', 'ec.platform.show');
    }

    public function guides(): View
    {
        $presets = [
            [
                'code' => 'taobao', 'name' => '淘宝', 'icon' => 'fa-shop', 'url' => 'https://www.taobao.com/',
                'steps' => ['开通淘宝店铺并完成商家认证', '在卖家后台创建开放平台应用', '记录 App Key 与 App Secret', '授权回调后在 EC 店铺凭证中填写脱敏凭证', '执行商品、订单与库存本地模拟同步'],
            ],
            [
                'code' => 'jd', 'name' => '京东', 'icon' => 'fa-store', 'url' => 'https://www.jd.com/',
                'steps' => ['登录京东商家后台并完成店铺授权', '创建开放应用并获取接口凭证', '在 EC 平台档案维护店铺链接', '绑定店铺 API 凭证与授权状态', '核对商品映射、订单下载与库存回传'],
            ],
            [
                'code' => 'amazon', 'name' => '亚马逊', 'icon' => 'fa-amazon', 'url' => 'https://sellercentral.amazon.com/',
                'steps' => ['登录亚马逊卖家平台并确认站点', '创建开发者应用与 LWA 凭证', '在 EC 中维护店铺国家站点与授权链接', '填写脱敏 App Key / Token', '启用订单、商品、库存与售后本地模拟同步'],
            ],
        ];

        $custom = $this->db()->table('platforms')
            ->whereNotIn('code', array_column($presets, 'code'))
            ->orderBy('sort')->orderBy('id')->get();

        return view('ec::platform.guides', compact('presets', 'custom'));
    }

    public function storeGuide(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'guide_url' => ['nullable', 'url', 'max:255'],
            'remark' => ['nullable', 'string'],
        ]);

        $payload = [
            'name' => $data['name'],
            'icon' => 'fa-store',
            'status' => 'active',
            'capabilities' => json_encode(['guide_url' => $data['guide_url'] ?? null, 'order' => true, 'product' => true, 'inventory' => true]),
            'sort' => 90,
            'remark' => $data['remark'] ?? null,
            'updated_at' => now(),
        ];

        $exists = $this->db()->table('platforms')->where('code', $data['code'])->first();
        if ($exists) {
            $this->db()->table('platforms')->where('id', $exists->id)->update($payload);
        } else {
            $this->db()->table('platforms')->insert($payload + ['code' => $data['code'], 'created_at' => now()]);
        }

        return redirect()->route('ec.platform.guides')->with('status', '电商平台链接引导已保存为演示配置');
    }

    public function show(int $id): \Illuminate\View\View
    {
        $platform = $this->db()->table('platforms')->where('id', $id)->firstOrFail();
        $shops = $this->db()->table('shops')->where('platform_id', $id)->get();

        return $this->resourceShow('平台详情：' . $platform->name, [
            ['label' => '平台编码', 'value' => $platform->code],
            ['label' => '状态', 'value' => $platform->status],
            ['label' => '能力', 'value' => json_encode($platform->capabilities, JSON_UNESCAPED_UNICODE)],
            ['label' => '备注', 'value' => $platform->remark ?: '—'],
        ], $shops, [
            ['key' => 'code', 'label' => '店铺编码'], ['key' => 'name', 'label' => '店铺'],
            ['key' => 'auth_status', 'label' => '授权状态'], ['key' => 'last_synced_at', 'label' => '最近同步'],
        ]);
    }
}
