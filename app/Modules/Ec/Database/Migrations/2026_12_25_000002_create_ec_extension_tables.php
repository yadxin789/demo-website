<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1 交易扩展域：多币种汇率、采购补货、促销规则、批次/库位、包裹打包台、审批流。
 * 演示环境全部本地闭环；真实平台对接仅预留适配器契约，不在此表内存放真实密钥。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        // ---- 多币种与汇率 ----
        Schema::connection('ec')->create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('name', 60);
            $table->string('symbol', 8)->nullable();
            $table->integer('decimal_places')->default(2);
            $table->boolean('is_base')->default(false);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base_code', 8);
            $table->string('target_code', 8);
            $table->decimal('rate', 12, 6)->default(1);
            $table->date('rate_date');
            $table->string('source', 24)->default('manual');
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
            $table->unique(['base_code', 'target_code', 'rate_date'], 'rate_unique');
        });

        Schema::connection('ec')->table('platform_orders', function (Blueprint $table) {
            $table->string('currency', 8)->default('CNY')->after('paid_amount');
            $table->decimal('exchange_rate', 12, 6)->default(1)->after('currency');
            $table->decimal('local_amount', 12, 2)->nullable()->after('exchange_rate');
        });
        Schema::connection('ec')->table('order_items', function (Blueprint $table) {
            $table->string('currency', 8)->default('CNY')->after('subtotal');
            $table->decimal('local_amount', 12, 2)->nullable()->after('currency');
        });
        Schema::connection('ec')->table('settlements', function (Blueprint $table) {
            $table->string('currency', 8)->default('CNY')->after('payable_amount');
            $table->decimal('local_amount', 12, 2)->nullable()->after('currency');
        });

        // ---- 采购补货 ----
        Schema::connection('ec')->create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('contact', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('settlement_method', 40)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->integer('qty')->default(1);
            $table->string('reason', 160)->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->foreignId('requester_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('request_id')->nullable()->constrained('purchase_requests');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status', 24)->default('draft')->index();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->timestamp('expected_at')->nullable();
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->integer('qty')->default(1);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
        });

        Schema::connection('ec')->create('purchase_arrivals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status', 24)->default('pending')->index();
            $table->timestamp('arrived_at')->nullable();
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        // ---- 促销规则 ----
        Schema::connection('ec')->create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('type', 24)->index();
            $table->string('scope', 120)->nullable();
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->integer('priority')->default(0);
            $table->string('mutex_group', 40)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->json('rules')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('type', 16)->default('amount');
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('threshold', 12, 2)->default(0);
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->integer('total_qty')->default(0);
            $table->integer('used_qty')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons');
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->decimal('discount', 12, 2)->default(0);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::connection('ec')->create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('target', 24);
            $table->json('condition')->nullable();
            $table->json('action')->nullable();
            $table->integer('priority')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        // ---- 批次 / 库位 ----
        Schema::connection('ec')->create('warehouse_locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('aisle', 20)->nullable();
            $table->string('shelf', 20)->nullable();
            $table->string('layer', 20)->nullable();
            $table->integer('capacity')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('location_id')->nullable()->constrained('warehouse_locations');
            $table->string('batch_no', 64);
            $table->timestamp('produced_at')->nullable();
            $table->timestamp('expire_at')->nullable();
            $table->integer('qty')->default(0);
            $table->boolean('locked')->default(false);
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        // ---- 包裹打包台 ----
        Schema::connection('ec')->create('express_companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('tracking_url', 255)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('picking_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('operator_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('picking_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('picking_task_id')->constrained('picking_tasks')->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->integer('qty')->default(1);
            $table->integer('collected_qty')->default(0);
        });

        Schema::connection('ec')->create('review_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('picking_task_id')->constrained('picking_tasks')->cascadeOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('reviewer_id')->nullable()->constrained('users');
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('order_id')->constrained('platform_orders');
            $table->foreignId('express_company_id')->nullable()->constrained('express_companies');
            $table->decimal('weight', 10, 2)->nullable();
            $table->decimal('length', 10, 2)->nullable();
            $table->decimal('width', 10, 2)->nullable();
            $table->decimal('height', 10, 2)->nullable();
            $table->string('status', 24)->default('packed')->index();
            $table->string('tracking_no', 120)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->foreignId('sku_id')->constrained('product_skus');
            $table->integer('qty')->default(1);
        });

        // ---- 审批流 ----
        Schema::connection('ec')->create('approval_flows', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('business_type', 40)->index();
            $table->json('nodes')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('approval_instances', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('business_type', 40)->index();
            $table->integer('business_id')->nullable();
            $table->string('title', 180);
            $table->foreignId('initiator_id')->nullable()->constrained('users');
            $table->string('status', 24)->default('submitted')->index();
            $table->string('current_node', 60)->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('approval_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instance_id')->constrained('approval_instances')->cascadeOnDelete();
            $table->string('node_name', 60);
            $table->foreignId('approver_id')->nullable()->constrained('users');
            $table->string('status', 24)->default('pending')->index();
            $table->text('comment')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = [
            'approval_nodes', 'approval_instances', 'approval_flows',
            'package_items', 'packages', 'review_tasks', 'picking_items', 'picking_tasks', 'express_companies',
            'inventory_batches', 'warehouse_locations',
            'price_rules', 'coupon_usages', 'coupons', 'promotions',
            'purchase_arrivals', 'purchase_order_items', 'purchase_orders', 'purchase_requests', 'suppliers',
            'exchange_rates', 'currencies',
        ];
        foreach ($tables as $table) {
            Schema::connection('ec')->dropIfExists($table);
        }
    }
};
