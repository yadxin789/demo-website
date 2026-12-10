<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        Schema::connection('ec')->create('platforms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->string('icon', 64)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->json('capabilities')->nullable();
            $table->integer('sort')->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('platform_id')->constrained('platforms');
            $table->string('name', 160);
            $table->string('nickname', 120)->nullable();
            $table->string('shop_type', 32)->nullable();
            $table->string('contact', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->string('auth_status', 24)->default('authorized')->index();
            $table->string('owner', 120)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('shop_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('credential_type', 32)->default('api_token');
            $table->string('app_key_masked', 120)->nullable();
            $table->string('token_masked', 120)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('auth_status', 24)->default('authorized');
            $table->timestamp('last_verified_at')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->text('remark')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories');
            $table->string('name', 120);
            $table->integer('sort')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 180);
            $table->foreignId('brand_id')->nullable()->constrained('brands');
            $table->foreignId('category_id')->nullable()->constrained('categories');
            $table->string('main_image')->nullable();
            $table->string('unit', 32)->default('件');
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->decimal('weight', 10, 3)->default(0);
            $table->decimal('volume', 10, 3)->default(0);
            $table->timestamp('listed_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('product_skus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('sku_code', 64)->unique();
            $table->string('barcode', 64)->nullable()->index();
            $table->json('specs')->nullable();
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->decimal('sale_price', 12, 2)->default(0);
            $table->decimal('weight', 10, 3)->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->integer('stock_qty')->default(0);
            $table->timestamps();
        });

        Schema::connection('ec')->create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('sku_id')->nullable()->constrained('product_skus');
            $table->string('path');
            $table->integer('sort')->default(0);
            $table->boolean('is_main')->default(false);
            $table->timestamps();
        });

        Schema::connection('ec')->create('platform_sku_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('platform_sku', 120)->nullable();
            $table->string('platform_product_no', 120)->nullable();
            $table->string('platform_url')->nullable();
            $table->string('publish_status', 24)->default('draft')->index();
            $table->string('sync_status', 24)->default('pending')->index();
            $table->timestamp('published_at')->nullable();
            $table->text('fail_reason')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('sync_cursors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('object_type', 24)->index();
            $table->string('cursor', 120)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('watermark', 120)->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'object_type']);
        });

        Schema::connection('ec')->create('platform_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 64)->unique();
            $table->string('platform_order_no', 120)->index();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('buyer_nick', 120)->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('shipping_fee', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('order_status', 24)->default('pending_payment')->index();
            $table->string('payment_status', 24)->default('unpaid')->index();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('exception_flag')->default(false)->index();
            $table->text('remark')->nullable();
            $table->json('raw_data')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('sku_id')->nullable()->constrained('product_skus');
            $table->string('platform_sku', 120)->nullable();
            $table->string('title', 180);
            $table->json('specs')->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->boolean('aftersale_flag')->default(false);
            $table->timestamps();
        });

        Schema::connection('ec')->create('order_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->string('recipient', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('province', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('district', 80)->nullable();
            $table->string('address')->nullable();
            $table->string('delivery_method', 40)->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->string('channel', 40)->nullable();
            $table->string('transaction_no', 120)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status', 24)->default('unpaid');
            $table->timestamp('paid_at')->nullable();
            $table->string('serial_no', 120)->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->string('status', 24);
            $table->string('action_type', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::connection('ec')->create('fulfillment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('picked_by')->nullable()->constrained('users');
            $table->foreignId('checked_by')->nullable()->constrained('users');
            $table->foreignId('packed_by')->nullable()->constrained('users');
            $table->foreignId('shipped_by')->nullable()->constrained('users');
            $table->timestamp('picked_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->string('logistics_company', 120)->nullable();
            $table->string('tracking_no', 120)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('after_sales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->string('type', 24)->index();
            $table->string('reason', 160)->nullable();
            $table->text('evidence')->nullable();
            $table->string('status', 24)->default('applied')->index();
            $table->decimal('amount', 12, 2)->default(0);
            $table->foreignId('handler_id')->nullable()->constrained('users');
            $table->timestamp('handled_at')->nullable();
            $table->string('return_tracking_no', 120)->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->string('address')->nullable();
            $table->string('manager', 120)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->integer('available_qty')->default(0);
            $table->integer('reserved_qty')->default(0);
            $table->integer('in_transit_qty')->default(0);
            $table->integer('safety_min')->default(10);
            $table->integer('safety_max')->default(100);
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamps();
            $table->unique(['sku_id', 'warehouse_id']);
        });

        Schema::connection('ec')->create('inventory_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('type', 24)->index();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status', 24)->default('completed')->index();
            $table->text('remark')->nullable();
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        Schema::connection('ec')->create('inventory_flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->nullable()->constrained('inventory_documents');
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->integer('quantity')->default(0);
            $table->integer('balance')->default(0);
            $table->text('remark')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::connection('ec')->create('inventory_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->integer('qty')->default(1);
            $table->string('status', 24)->default('reserved')->index();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('inventory_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->foreignId('sku_id')->nullable()->constrained('product_skus');
            $table->string('direction', 24)->index();
            $table->integer('quantity')->default(0);
            $table->string('status', 24)->default('success')->index();
            $table->text('message')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->text('rule')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('platform_customer_no', 120)->nullable();
            $table->string('nickname', 120);
            $table->foreignId('group_id')->nullable()->constrained('customer_groups');
            $table->integer('total_orders')->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24)->index();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('order_no', 64)->nullable()->index();
            $table->string('settlement_no', 64)->nullable()->index();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('channel', 40)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('reconciles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('period', 20)->index();
            $table->decimal('order_amount', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->decimal('commission', 12, 2)->default(0);
            $table->decimal('receivable', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);
            $table->string('status', 24)->default('pending')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('settlements', function (Blueprint $table) {
            $table->id();
            $table->string('settlement_no', 64)->unique();
            $table->foreignId('platform_id')->constrained('platforms');
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('period', 20)->index();
            $table->decimal('payable_amount', 12, 2)->default(0);
            $table->string('status', 24)->default('pending')->index();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('sync_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('object_type', 24)->index();
            $table->string('trigger', 24)->default('manual');
            $table->string('status', 24)->default('queued')->index();
            $table->integer('duration_ms')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = [
            'sync_tasks', 'settlements', 'reconciles', 'financial_transactions', 'customers',
            'customer_groups', 'inventory_sync_logs', 'inventory_reservations', 'inventory_flows',
            'inventory_documents', 'inventories', 'warehouses', 'after_sales', 'fulfillment_orders',
            'order_status_logs', 'order_payments', 'order_addresses', 'order_items', 'platform_orders',
            'sync_cursors', 'platform_sku_mappings', 'product_images', 'product_skus', 'products',
            'categories', 'brands', 'shop_credentials', 'shops', 'platforms',
        ];
        foreach ($tables as $table) {
            Schema::connection('ec')->dropIfExists($table);
        }
    }
};
