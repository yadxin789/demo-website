<?php

declare(strict_types=1);

namespace Tests\Feature\Ec;

use App\Modules\Ec\Database\Seeders\DatabaseSeeder;
use App\Modules\Ec\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MasterDataFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('ec');

        if (DB::connection('ec')->table('users')->count() === 0) {
            $this->seed(DatabaseSeeder::class);
        }
    }

    public function test_product_specialist_creates_brand_and_category(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'product')->firstOrFail();

        $brandCode = 'BRAND-' . random_int(1000, 9999);
        $this->actingAs($user, 'ec')
            ->post(route('ec.brand.store'), ['code' => $brandCode, 'name' => '演示品牌', 'status' => 'active', 'remark' => '测试'])
            ->assertRedirect(route('ec.brand.index'));
        $brandId = $db->table('brands')->where('code', $brandCode)->value('id');
        $this->assertNotNull($brandId);

        $this->actingAs($user, 'ec')
            ->patch(route('ec.brand.update', $brandId), ['code' => $brandCode, 'name' => '演示品牌改', 'status' => 'disabled'])
            ->assertRedirect(route('ec.brand.index'));
        $this->assertDatabaseHas('brands', ['id' => $brandId, 'name' => '演示品牌改', 'status' => 'disabled']);

        $this->actingAs($user, 'ec')
            ->post(route('ec.category.store'), ['name' => '演示分类', 'parent_id' => null, 'sort' => 1, 'status' => 'active'])
            ->assertRedirect(route('ec.category.index'));
        $categoryId = $db->table('categories')->where('name', '演示分类')->value('id');
        $this->assertNotNull($categoryId);

        $this->actingAs($user, 'ec')->get(route('ec.category.edit', $categoryId))->assertOk();
        $this->actingAs($user, 'ec')
            ->patch(route('ec.category.update', $categoryId), ['name' => '演示分类改', 'parent_id' => null, 'sort' => 2, 'status' => 'disabled'])
            ->assertRedirect(route('ec.category.index'));
        $this->assertDatabaseHas('categories', ['id' => $categoryId, 'name' => '演示分类改', 'status' => 'disabled']);
    }

    public function test_warehouse_manager_creates_warehouse(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'warehouse')->firstOrFail();

        $code = 'WH-' . random_int(1000, 9999);
        $this->actingAs($user, 'ec')
            ->post(route('ec.inventory.warehouse.store'), [
                'code' => $code, 'name' => '演示仓', 'manager' => '仓管', 'address' => '深圳', 'status' => 'active',
            ])->assertRedirect(route('ec.inventory.warehouses'));
        $this->assertDatabaseHas('warehouses', ['code' => $code, 'name' => '演示仓']);
    }

    public function test_service_registers_aftersale_from_order(): void
    {
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'service')->firstOrFail();
        $order = $db->table('platform_orders')->firstOrFail();

        $this->actingAs($user, 'ec')->get(route('ec.aftersale.create', ['order' => $order->id]))->assertOk();

        $this->actingAs($user, 'ec')
            ->post(route('ec.aftersale.store'), [
                'order_id' => $order->id, 'order_item_id' => null,
                'type' => 'refund', 'reason' => '商品破损', 'evidence' => '外箱压痕', 'amount' => $order->paid_amount,
            ])->assertRedirect();

        $this->assertDatabaseHas('after_sales', ['order_id' => $order->id, 'status' => 'applied', 'type' => 'refund']);
    }

    public function test_product_images_upload_set_main_and_delete(): void
    {
        Storage::fake('public');
        $db = DB::connection('ec');
        $user = User::query()->where('username', 'product')->firstOrFail();
        $productId = $db->table('products')->value('id');
        $existingIds = $db->table('product_images')->where('product_id', $productId)->pluck('id');

        $this->actingAs($user, 'ec')->post(route('ec.product.images.store', $productId), [
            'images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png')],
        ])->assertRedirect();

        $images = $db->table('product_images')->where('product_id', $productId)->whereNotIn('id', $existingIds)->orderBy('id')->get();
        $this->assertCount(2, $images);
        $first = $images->first();
        $second = $images->last();

        $this->actingAs($user, 'ec')->patch(route('ec.product.image.main', [$productId, $second->id]))->assertRedirect();
        $this->assertDatabaseHas('product_images', ['id' => $second->id, 'is_main' => true]);
        $this->assertDatabaseHas('products', ['id' => $productId, 'main_image' => $second->path]);

        $this->actingAs($user, 'ec')->delete(route('ec.product.image.destroy', [$productId, $first->id]))->assertRedirect();
        $this->assertDatabaseMissing('product_images', ['id' => $first->id]);
    }
}
