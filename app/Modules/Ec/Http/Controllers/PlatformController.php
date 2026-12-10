<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

class PlatformController extends Controller
{
    public function index(): \Illuminate\View\View
    {
        $rows = $this->db()->table('platforms')
            ->leftJoin('shops', 'shops.platform_id', '=', 'platforms.id')
            ->select('platforms.*', $this->db()->raw('COUNT(shops.id) AS shop_count'))
            ->groupBy('platforms.id')->orderBy('platforms.sort')->get();

        return $this->resourceIndex('平台列表', [
            ['key' => 'code', 'label' => '编码'], ['key' => 'name', 'label' => '平台'],
            ['key' => 'status', 'label' => '状态'], ['key' => 'shop_count', 'label' => '店铺数'],
        ], $rows, 'platform', 'ec.platform.show');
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
