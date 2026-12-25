<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductShopFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    public function test_shop_operator_can_create_close_shop(): void
    {
        $shopop = User::query()->where('username', 'shopop')->firstOrFail();
        $platformId = DB::connection('ec')->table('platforms')->value('id');

        $this->actingAs($shopop, 'ec')->get(route('ec.shop.create'))->assertOk();

        $code = 'SHOP-TEST-' . random_int(1000, 9999);
        $this->actingAs($shopop, 'ec')
            ->post(route('ec.shop.store'), [
                'code' => $code, 'platform_id' => $platformId, 'name' => '演示新店铺',
                'shop_type' => '专营店', 'owner' => '张三', 'auth_status' => 'authorized',
                'contact' => '张三', 'phone' => '13800000000', 'address' => '深圳市',
            ])->assertRedirect();

        $shopId = DB::connection('ec')->table('shops')->where('code', $code)->value('id');
        $this->assertNotNull($shopId);

        $this->actingAs($shopop, 'ec')->get(route('ec.shop.show', $shopId))->assertOk();

        $this->actingAs($shopop, 'ec')
            ->post(route('ec.shop.close', $shopId))
            ->assertRedirect(route('ec.shop.index'));

        $this->assertDatabaseHas('shops', ['id' => $shopId, 'status' => 'closed']);
    }

    public function test_product_specialist_creates_sku_and_operator_maps_publishes(): void
    {
        $db = DB::connection('ec');
        $productUser = User::query()->where('username', 'product')->firstOrFail();
        $shopop = User::query()->where('username', 'shopop')->firstOrFail();

        $this->actingAs($productUser, 'ec')->get(route('ec.product.create'))->assertOk();

        $code = 'SPU-TEST-' . random_int(1000, 9999);
        $this->actingAs($productUser, 'ec')
            ->post(route('ec.product.store'), [
                'code' => $code, 'name' => '演示测试商品', 'unit' => '件',
                'weight' => 0.5, 'volume' => 0.01, 'description' => '闭环测试', 'status' => 'draft',
            ])->assertRedirect();

        $productId = $db->table('products')->where('code', $code)->value('id');
        $this->assertNotNull($productId);

        $this->actingAs($productUser, 'ec')->get(route('ec.product.show', $productId))->assertOk();

        $skuCode = 'SKU-TEST-' . random_int(1000, 9999);
        $this->actingAs($productUser, 'ec')
            ->post(route('ec.product.sku.store', $productId), [
                'sku_code' => $skuCode, 'specs' => '黑色 / 标准款', 'cost_price' => 20,
                'sale_price' => 39.9, 'stock_qty' => 100, 'status' => 'active',
            ])->assertRedirect(route('ec.product.show', $productId));

        $skuId = $db->table('product_skus')->where('sku_code', $skuCode)->value('id');
        $this->assertNotNull($skuId);

        $shopId = $db->table('shops')->where('status', '!=', 'closed')->value('id');
        $this->actingAs($shopop, 'ec')
            ->post(route('ec.product.listing.store', $productId), [
                'sku_id' => $skuId, 'shop_id' => $shopId, 'platform_sku' => '', 'platform_product_no' => '',
            ])->assertRedirect(route('ec.product.listings', $productId));

        $this->actingAs($shopop, 'ec')->get(route('ec.product.listings', $productId))->assertOk();

        $mappingId = $db->table('platform_sku_mappings')->where('sku_id', $skuId)->where('shop_id', $shopId)->value('id');
        $this->assertNotNull($mappingId);

        $this->actingAs($shopop, 'ec')
            ->post(route('ec.listing.publish', $mappingId), [])
            ->assertRedirect();

        $this->assertDatabaseHas('platform_sku_mappings', ['id' => $mappingId, 'publish_status' => 'listed']);

        $this->actingAs($shopop, 'ec')
            ->post(route('ec.listing.publish', $mappingId), ['action' => 'offline'])
            ->assertRedirect();
        $this->assertDatabaseHas('platform_sku_mappings', ['id' => $mappingId, 'publish_status' => 'offline']);
    }

    public function test_product_spu_and_sku_can_be_edited(): void
    {
        $db = DB::connection('ec');
        $productUser = User::query()->where('username', 'product')->firstOrFail();

        $code = 'SPU-EDIT-' . random_int(1000, 9999);
        $this->actingAs($productUser, 'ec')
            ->post(route('ec.product.store'), [
                'code' => $code, 'name' => '待编辑商品', 'unit' => '件',
                'weight' => 0.5, 'description' => '编辑链路', 'status' => 'draft',
            ])->assertRedirect();
        $productId = $db->table('products')->where('code', $code)->value('id');
        $this->assertNotNull($productId);

        // SPU 主数据编辑
        $this->actingAs($productUser, 'ec')->get(route('ec.product.edit', $productId))->assertOk();
        $this->actingAs($productUser, 'ec')->patch(route('ec.product.update', $productId), [
            'code' => $code, 'name' => '已编辑商品', 'unit' => '盒', 'status' => 'listed',
        ])->assertRedirect(route('ec.product.show', $productId));
        $this->assertDatabaseHas('products', [
            'id' => $productId, 'name' => '已编辑商品', 'unit' => '盒', 'status' => 'listed',
        ]);

        // SKU 规格 / 价格 / 库存编辑
        $skuCode = 'SKU-EDIT-' . random_int(1000, 9999);
        $this->actingAs($productUser, 'ec')->post(route('ec.product.sku.store', $productId), [
            'sku_code' => $skuCode, 'specs' => '黑色', 'cost_price' => 20,
            'sale_price' => 39.9, 'stock_qty' => 100, 'status' => 'active',
        ])->assertRedirect();
        $skuId = $db->table('product_skus')->where('sku_code', $skuCode)->value('id');
        $this->assertNotNull($skuId);

        $this->actingAs($productUser, 'ec')->get(route('ec.product.sku.edit', [$productId, $skuId]))->assertOk();
        $this->actingAs($productUser, 'ec')->patch(route('ec.product.sku.update', [$productId, $skuId]), [
            'sku_code' => $skuCode, 'specs' => '白色', 'cost_price' => 18, 'sale_price' => 35,
            'stock_qty' => 80, 'status' => 'active',
        ])->assertRedirect(route('ec.product.show', $productId));
        $this->assertDatabaseHas('product_skus', ['id' => $skuId, 'sale_price' => 35, 'stock_qty' => 80]);
    }

    public function test_service_role_is_blocked_from_product_master_writes(): void
    {
        $service = User::query()->where('username', 'service')->firstOrFail();
        $acting = $this->actingAs($service, 'ec');
        $code = 'SPU-DENY-' . random_int(1000, 9999);

        $acting->get(route('ec.product.create'))->assertRedirect(route('ec.dashboard'));
        $acting->post(route('ec.product.store'), [
            'code' => $code, 'name' => '越权商品', 'status' => 'draft',
        ])->assertRedirect(route('ec.dashboard'));
        $this->assertDatabaseMissing('products', ['code' => $code]);
    }
}
