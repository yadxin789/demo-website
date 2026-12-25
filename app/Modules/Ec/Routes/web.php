<?php

declare(strict_types=1);

use App\Modules\Ec\Http\Controllers\AftersaleController;
use App\Modules\Ec\Http\Controllers\AiController;
use App\Modules\Ec\Http\Controllers\CatalogController;
use App\Modules\Ec\Http\Controllers\CurrencyController;
use App\Modules\Ec\Http\Controllers\PurchaseController;
use App\Modules\Ec\Http\Controllers\PromotionController;
use App\Modules\Ec\Http\Controllers\BatchController;
use App\Modules\Ec\Http\Controllers\PackingController;
use App\Modules\Ec\Http\Controllers\ApprovalController;
use App\Modules\Ec\Http\Controllers\AvatarController;
use App\Modules\Ec\Http\Controllers\ChatController;
use App\Modules\Ec\Http\Controllers\ConnectorController;
use App\Modules\Ec\Http\Controllers\Console\UserAdminController;
use App\Modules\Ec\Http\Controllers\Console\TenantController;
use App\Modules\Ec\Http\Controllers\CustomerController;
use App\Modules\Ec\Http\Controllers\DashboardController;
use App\Modules\Ec\Http\Controllers\FinanceController;
use App\Modules\Ec\Http\Controllers\IntegrationController;
use App\Modules\Ec\Http\Controllers\InventoryController;
use App\Modules\Ec\Http\Controllers\LandingController;
use App\Modules\Ec\Http\Controllers\NotificationController;
use App\Modules\Ec\Http\Controllers\PasswordController;
use App\Modules\Ec\Http\Controllers\PlatformController;
use App\Modules\Ec\Http\Controllers\ProductController;
use App\Modules\Ec\Http\Controllers\ProfileController;
use App\Modules\Ec\Http\Controllers\ReportController;
use App\Modules\Ec\Http\Controllers\ShopController;
use App\Modules\Ec\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'module:ec', 'product.only:ec'])->prefix('ec')->name('ec.')->group(function () {
    Route::get('/', [LandingController::class, 'show'])->name('root');

    Route::middleware('guest:ec')->group(function () {
        Route::get('login', [\App\Modules\Ec\Http\Controllers\Auth\LoginController::class, 'show'])->name('login');
        Route::post('login', [\App\Modules\Ec\Http\Controllers\Auth\LoginController::class, 'login'])->name('login.post');
    });

    Route::middleware(['auth:ec', 'ec.post'])->group(function () {
        Route::post('logout', [\App\Modules\Ec\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

        Route::get('dashboard', [DashboardController::class, 'index'])->middleware('ec.permission:dashboard.view')->name('dashboard');

        // 顶栏用户菜单（与 PM 逐字一致）：基本资料 / 修改密码 / 上传头像 / 退出登录
        Route::get('password', [PasswordController::class, 'show'])->name('password');
        Route::patch('password', [PasswordController::class, 'update'])->name('password.update');
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('avatar', [AvatarController::class, 'show'])->name('avatar');
        Route::post('avatar', [AvatarController::class, 'update'])->name('avatar.update');
        Route::get('wecom', [ProfileController::class, 'wecom'])->name('wecom');

        // 协同：消息通知 / 聊天室 / AI 助手
        Route::get('notifications', [NotificationController::class, 'index'])->middleware('ec.permission:shared.notification')->name('notifications');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id')->middleware('ec.permission:shared.notification')->name('notifications.read');
        Route::post('notifications/{id}/delete', [NotificationController::class, 'destroy'])->whereNumber('id')->middleware('ec.permission:shared.notification')->name('notifications.delete');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->middleware('ec.permission:shared.notification')->name('notifications.read-all');

        Route::middleware('ec.permission:shared.chat')->group(function () {
            Route::get('chat', [ChatController::class, 'index'])->name('chat');
            Route::get('chat/show', [ChatController::class, 'show'])->name('chat.show');
            Route::post('chat/send', [ChatController::class, 'send'])->name('chat.send');
            Route::post('chat/clear', [ChatController::class, 'clear'])->name('chat.clear');
        });

        Route::middleware('ec.permission:shared.ai')->group(function () {
            Route::get('ai', [AiController::class, 'chat'])->name('ai');
            Route::post('ai/ask', [AiController::class, 'ask'])->name('ai.ask');
            Route::post('ai/conversations', [AiController::class, 'storeConversation'])->name('ai.conversations.store');
            Route::patch('ai/conversations/{conversation}', [AiController::class, 'renameConversation'])->whereNumber('conversation')->name('ai.conversations.rename');
            Route::delete('ai/conversations/{conversation}', [AiController::class, 'destroyConversation'])->whereNumber('conversation')->name('ai.conversations.destroy');
            Route::post('ai/conversations/{conversation}/clear', [AiController::class, 'clearConversation'])->whereNumber('conversation')->name('ai.conversations.clear');
            Route::get('ai/conversations/{conversation}/export', [AiController::class, 'exportConversation'])->whereNumber('conversation')->name('ai.conversations.export');
            Route::get('ai/attachments/{attachment}/preview', [AiController::class, 'previewAttachment'])->whereNumber('attachment')->name('ai.attachments.preview');
            Route::get('ai/attachments/{attachment}/download', [AiController::class, 'downloadAttachment'])->whereNumber('attachment')->name('ai.attachments.download');
        });

        Route::middleware('ec.permission:platform.view')->group(function () {
            Route::get('platforms', [PlatformController::class, 'index'])->name('platform.index');
            Route::get('platforms/guides', [PlatformController::class, 'guides'])->name('platform.guides');
            Route::post('platforms/guides', [PlatformController::class, 'storeGuide'])->middleware('ec.permission:platform.manage')->name('platform.guides.store');
            Route::get('platforms/{id}', [PlatformController::class, 'show'])->name('platform.show');
        });

        Route::middleware('ec.permission:shop.view')->group(function () {
            Route::get('shops', [ShopController::class, 'index'])->name('shop.index');
            Route::get('shops/create', [ShopController::class, 'create'])->middleware('ec.permission:shop.manage')->name('shop.create');
            Route::post('shops', [ShopController::class, 'store'])->middleware('ec.permission:shop.manage')->name('shop.store');
            Route::get('shops/{id}', [ShopController::class, 'show'])->whereNumber('id')->name('shop.show');
            Route::get('shops/{id}/credentials', [ShopController::class, 'credentials'])->middleware('ec.permission:credential.view')->name('shop.credentials');
            Route::patch('shops/{id}/credentials/{credential}', [ShopController::class, 'credentialUpdate'])->whereNumber('id')->whereNumber('credential')->middleware('ec.permission:credential.manage')->name('shop.credential.update');
            Route::get('shops/{id}/edit', [ShopController::class, 'edit'])->middleware('ec.permission:shop.manage')->name('shop.edit');
            Route::patch('shops/{id}', [ShopController::class, 'update'])->middleware('ec.permission:shop.manage')->name('shop.update');
            Route::post('shops/{id}/close', [ShopController::class, 'close'])->whereNumber('id')->middleware('ec.permission:shop.manage')->name('shop.close');
        });

        Route::middleware('ec.permission:product.view')->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('product.index');
            Route::get('products/create', [ProductController::class, 'create'])->middleware('ec.permission:product.master.manage')->name('product.create');
            Route::post('products', [ProductController::class, 'store'])->middleware('ec.permission:product.master.manage')->name('product.store');
            Route::get('products/{id}', [ProductController::class, 'show'])->whereNumber('id')->name('product.show');
            Route::get('products/{id}/listings', [ProductController::class, 'listings'])->whereNumber('id')->name('product.listings');
            Route::get('products/{id}/edit', [ProductController::class, 'edit'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('product.edit');
            Route::patch('products/{id}', [ProductController::class, 'update'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('product.update');

            Route::get('products/{id}/skus/create', [ProductController::class, 'skuCreate'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('product.sku.create');
            Route::post('products/{id}/skus', [ProductController::class, 'skuStore'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('product.sku.store');
            Route::get('products/{id}/skus/{sku}/edit', [ProductController::class, 'skuEdit'])->whereNumber('id')->whereNumber('sku')->middleware('ec.permission:product.master.manage')->name('product.sku.edit');
            Route::patch('products/{id}/skus/{sku}', [ProductController::class, 'skuUpdate'])->whereNumber('id')->whereNumber('sku')->middleware('ec.permission:product.master.manage')->name('product.sku.update');

            Route::post('products/{id}/listings', [ProductController::class, 'mappingStore'])->whereNumber('id')->middleware('ec.permission:product.listing.manage')->name('product.listing.store');
            Route::post('listings/{id}/publish', [ProductController::class, 'mappingPublish'])->whereNumber('id')->middleware('ec.permission:product.publish')->name('listing.publish');
            Route::post('products/{id}/images', [ProductController::class, 'imagesStore'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('product.images.store');
            Route::patch('products/{id}/images/{image}/main', [ProductController::class, 'imageMain'])->whereNumber('id')->whereNumber('image')->middleware('ec.permission:product.master.manage')->name('product.image.main');
            Route::delete('products/{id}/images/{image}', [ProductController::class, 'imageDestroy'])->whereNumber('id')->whereNumber('image')->middleware('ec.permission:product.master.manage')->name('product.image.destroy');

            Route::get('catalog/brands', [CatalogController::class, 'brands'])->name('brand.index');
            Route::get('catalog/brands/create', [CatalogController::class, 'brandCreate'])->middleware('ec.permission:product.master.manage')->name('brand.create');
            Route::post('catalog/brands', [CatalogController::class, 'brandStore'])->middleware('ec.permission:product.master.manage')->name('brand.store');
            Route::get('catalog/brands/{id}/edit', [CatalogController::class, 'brandEdit'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('brand.edit');
            Route::patch('catalog/brands/{id}', [CatalogController::class, 'brandUpdate'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('brand.update');

            Route::get('catalog/categories', [CatalogController::class, 'categories'])->name('category.index');
            Route::get('catalog/categories/create', [CatalogController::class, 'categoryCreate'])->middleware('ec.permission:product.master.manage')->name('category.create');
            Route::post('catalog/categories', [CatalogController::class, 'categoryStore'])->middleware('ec.permission:product.master.manage')->name('category.store');
            Route::get('catalog/categories/{id}/edit', [CatalogController::class, 'categoryEdit'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('category.edit');
            Route::patch('catalog/categories/{id}', [CatalogController::class, 'categoryUpdate'])->whereNumber('id')->middleware('ec.permission:product.master.manage')->name('category.update');
        });

        Route::middleware('ec.permission:order.view')->group(function () {
            Route::get('orders', [OrderController::class, 'index'])->name('order.index');
            Route::get('orders/exceptions', [OrderController::class, 'exceptions'])->name('order.exceptions');
            Route::get('orders/{id}', [OrderController::class, 'show'])->name('order.show');
            Route::post('orders/{id}/fulfillment', [OrderController::class, 'fulfillment'])->middleware('ec.permission:order.ship')->name('order.fulfillment');
            Route::post('orders/{id}/exception', [OrderController::class, 'toggleException'])->whereNumber('id')->middleware('ec.permission:order.view')->name('order.exception');
            Route::post('orders/{id}/pay', [OrderController::class, 'pay'])->whereNumber('id')->middleware('ec.permission:order.ship')->name('order.pay');
            Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id')->middleware('ec.permission:order.ship')->name('order.cancel');
            Route::post('orders/{id}/note', [OrderController::class, 'addNote'])->whereNumber('id')->middleware('ec.permission:order.ship')->name('order.note');
        });

        Route::middleware('ec.permission:aftersale.view')->group(function () {
            Route::get('aftersales', [AftersaleController::class, 'index'])->name('aftersale.index');
            Route::get('aftersales/create', [AftersaleController::class, 'create'])->middleware('ec.permission:aftersale.process')->name('aftersale.create');
            Route::post('aftersales', [AftersaleController::class, 'store'])->middleware('ec.permission:aftersale.process')->name('aftersale.store');
            Route::get('aftersales/{id}', [AftersaleController::class, 'show'])->name('aftersale.show');
            Route::post('aftersales/{id}/process', [AftersaleController::class, 'process'])->middleware('ec.permission:aftersale.process')->name('aftersale.process');
        });

        Route::middleware('ec.permission:inventory.view')->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('inventory/documents', [InventoryController::class, 'documents'])->name('inventory.document.index');
            Route::get('inventory/documents/{id}', [InventoryController::class, 'documentShow'])->whereNumber('id')->name('inventory.document.show');
            Route::get('inventory/adjust', [InventoryController::class, 'adjust'])->middleware('ec.permission:inventory.document.manage')->name('inventory.adjust');
            Route::post('inventory/adjust', [InventoryController::class, 'adjustStore'])->middleware('ec.permission:inventory.document.manage')->name('inventory.adjust.store');
            Route::get('inventory/reservations', [InventoryController::class, 'reservations'])->name('inventory.reservations');
            Route::get('inventory/warehouses', [InventoryController::class, 'warehouses'])->name('inventory.warehouses');
            Route::get('inventory/warehouses/create', [InventoryController::class, 'warehouseCreate'])->middleware('ec.permission:inventory.document.manage')->name('inventory.warehouse.create');
            Route::post('inventory/warehouses', [InventoryController::class, 'warehouseStore'])->middleware('ec.permission:inventory.document.manage')->name('inventory.warehouse.store');
            Route::get('inventory/warehouses/{id}/edit', [InventoryController::class, 'warehouseEdit'])->whereNumber('id')->middleware('ec.permission:inventory.document.manage')->name('inventory.warehouse.edit');
            Route::patch('inventory/warehouses/{id}', [InventoryController::class, 'warehouseUpdate'])->whereNumber('id')->middleware('ec.permission:inventory.document.manage')->name('inventory.warehouse.update');
            Route::get('inventory/warnings', [InventoryController::class, 'warnings'])->name('inventory.warnings');
        });
        Route::get('inventory/sync-logs', [InventoryController::class, 'syncLogs'])->middleware('ec.permission:inventory.sync.view')->name('inventory.syncLogs');

        Route::middleware('ec.permission:customer.view')->group(function () {
            Route::get('customers', [CustomerController::class, 'index'])->name('customer.index');
            Route::get('customers/create', [CustomerController::class, 'create'])->middleware('ec.permission:customer.manage')->name('customer.create');
            Route::post('customers', [CustomerController::class, 'store'])->middleware('ec.permission:customer.manage')->name('customer.store');
            Route::get('customers/{id}/edit', [CustomerController::class, 'edit'])->whereNumber('id')->middleware('ec.permission:customer.manage')->name('customer.edit');
            Route::patch('customers/{id}', [CustomerController::class, 'update'])->whereNumber('id')->middleware('ec.permission:customer.manage')->name('customer.update');
            Route::get('customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->name('customer.show');
            Route::get('customer-groups', [CustomerController::class, 'groups'])->middleware('ec.permission:customer.manage')->name('customer.groups');
            Route::post('customer-groups', [CustomerController::class, 'groupStore'])->middleware('ec.permission:customer.manage')->name('customer-group.store');
        });

        Route::middleware('ec.permission:approval.view')->group(function () {
            Route::get('approvals', [ApprovalController::class, 'index'])->name('approval.index');
            Route::post('approval-flows', [ApprovalController::class, 'flowStore'])->middleware('ec.permission:approval.process')->name('approval.flow.store');
            Route::post('approval-instances', [ApprovalController::class, 'instanceStore'])->middleware('ec.permission:approval.process')->name('approval.instance.store');
            Route::post('approval-instances/{id}/{decision}', [ApprovalController::class, 'decide'])->whereNumber('id')->whereIn('decision', ['approved', 'rejected'])->middleware('ec.permission:approval.process')->name('approval.decide');
        });

        Route::middleware('ec.permission:packing.view')->group(function () {
            Route::get('packing', [PackingController::class, 'index'])->name('packing.index');
            Route::post('packing/orders/{order}/picking', [PackingController::class, 'pickingStore'])->whereNumber('order')->middleware('ec.permission:packing.manage')->name('picking.store');
            Route::post('picking/{id}/done', [PackingController::class, 'pickingDone'])->whereNumber('id')->middleware('ec.permission:packing.manage')->name('picking.done');
            Route::post('picking/{id}/review/{decision}', [PackingController::class, 'review'])->whereNumber('id')->whereIn('decision', ['passed', 'mismatch'])->middleware('ec.permission:packing.manage')->name('review');
            Route::post('packages', [PackingController::class, 'packageStore'])->middleware('ec.permission:packing.manage')->name('package.store');
            Route::post('packages/{id}/ship', [PackingController::class, 'packageShip'])->whereNumber('id')->middleware('ec.permission:packing.manage')->name('package.ship');
            Route::post('express-companies', [PackingController::class, 'expressStore'])->middleware('ec.permission:packing.manage')->name('express.store');
        });

        Route::middleware('ec.permission:batch.view')->group(function () {
            Route::get('batches', [BatchController::class, 'index'])->name('batch.index');
            Route::post('locations', [BatchController::class, 'locationStore'])->name('location.store');
            Route::post('batches', [BatchController::class, 'batchStore'])->name('batch.store');
        });

        Route::middleware('ec.permission:promotion.view')->group(function () {
            Route::get('promotions', [PromotionController::class, 'index'])->name('promotion.index');
            Route::post('promotions', [PromotionController::class, 'promotionStore'])->middleware('ec.permission:promotion.manage')->name('promotion.store');
            Route::post('promotions/{id}/toggle', [PromotionController::class, 'promotionToggle'])->whereNumber('id')->middleware('ec.permission:promotion.manage')->name('promotion.toggle');
            Route::post('coupons', [PromotionController::class, 'couponStore'])->middleware('ec.permission:promotion.manage')->name('coupon.store');
            Route::post('coupons/{id}/toggle', [PromotionController::class, 'couponToggle'])->whereNumber('id')->middleware('ec.permission:promotion.manage')->name('coupon.toggle');
            Route::post('price-rules', [PromotionController::class, 'ruleStore'])->middleware('ec.permission:promotion.manage')->name('rule.store');
            Route::post('promotions/trial/{order}', [PromotionController::class, 'trial'])->whereNumber('order')->middleware('ec.permission:promotion.manage')->name('promotion.trial');
        });

        Route::middleware('ec.permission:purchase.view')->group(function () {
            Route::get('suppliers', [PurchaseController::class, 'suppliers'])->name('supplier.index');
            Route::post('suppliers', [PurchaseController::class, 'supplierStore'])->middleware('ec.permission:purchase.manage')->name('supplier.store');
            Route::post('suppliers/{id}/toggle', [PurchaseController::class, 'supplierToggle'])->whereNumber('id')->middleware('ec.permission:purchase.manage')->name('supplier.toggle');

            Route::get('purchase-requests', [PurchaseController::class, 'requests'])->name('request.index');
            Route::post('purchase-requests', [PurchaseController::class, 'requestStore'])->middleware('ec.permission:purchase.manage')->name('request.store');
            Route::post('purchase-requests/{id}/{decision}', [PurchaseController::class, 'requestApprove'])->whereNumber('id')->whereIn('decision', ['submit', 'approved', 'rejected'])->middleware('ec.permission:purchase.manage')->name('request.approve');

            Route::get('purchase-orders', [PurchaseController::class, 'orders'])->name('po.index');
            Route::post('purchase-orders', [PurchaseController::class, 'orderStore'])->middleware('ec.permission:purchase.manage')->name('po.store');
            Route::post('purchase-orders/{id}/arrive', [PurchaseController::class, 'orderArrive'])->whereNumber('id')->middleware('ec.permission:purchase.manage')->name('po.arrive');
        });

        Route::middleware('ec.permission:currency.view')->group(function () {
            Route::get('currencies', [CurrencyController::class, 'index'])->name('currency.index');
            Route::post('currencies', [CurrencyController::class, 'storeCurrency'])->middleware('ec.permission:currency.manage')->name('currency.store');
            Route::patch('currencies/{id}', [CurrencyController::class, 'updateCurrency'])->whereNumber('id')->middleware('ec.permission:currency.manage')->name('currency.update');
            Route::post('exchange-rates', [CurrencyController::class, 'storeRate'])->middleware('ec.permission:currency.manage')->name('rate.store');
            Route::patch('exchange-rates/{id}', [CurrencyController::class, 'updateRate'])->whereNumber('id')->middleware('ec.permission:currency.manage')->name('rate.update');
        });

        Route::middleware('ec.permission:finance.view')->group(function () {
            Route::get('finance/transactions', [FinanceController::class, 'transactions'])->name('finance.transactions');
            Route::get('finance/reconciles', [FinanceController::class, 'reconciles'])->name('finance.reconciles');
            Route::post('finance/reconciles/{id}/confirm', [FinanceController::class, 'reconcileConfirm'])->whereNumber('id')->name('reconcile.confirm');
            Route::get('finance/settlements', [FinanceController::class, 'settlements'])->name('finance.settlements');
            Route::post('finance/settlements/{id}/arrive', [FinanceController::class, 'settlementArrive'])->whereNumber('id')->name('settlement.arrive');
        });

        Route::middleware('ec.permission:report.view')->group(function () {
            Route::get('reports/sales', [ReportController::class, 'sales'])->name('report.sales');
            Route::get('reports/sales/export', [ReportController::class, 'salesCsv'])->name('report.sales.csv');
            Route::get('reports/products', [ReportController::class, 'products'])->name('report.products');
            Route::get('reports/aftersale', [ReportController::class, 'aftersale'])->name('report.aftersale');
        });

        Route::middleware('ec.permission:integration.view')->group(function () {
            Route::get('integration/sync', [IntegrationController::class, 'index'])->name('integration.index');
            Route::post('integration/sync', [IntegrationController::class, 'sync'])->middleware('ec.permission:integration.sync')->name('integration.sync');

            // 平台适配层：账号授权 / API 日志 / Webhook / 状态映射
            Route::get('connector/accounts', [ConnectorController::class, 'accounts'])->name('connector.accounts');
            Route::get('connector/logs', [ConnectorController::class, 'logs'])->name('connector.logs');
            Route::get('connector/logs/{id}', [ConnectorController::class, 'logShow'])->whereNumber('id')->name('connector.log.show');
            Route::get('connector/webhooks', [ConnectorController::class, 'webhooks'])->name('connector.webhooks');
            Route::get('connector/mappings', [ConnectorController::class, 'mappings'])->name('connector.mappings');

            Route::middleware('ec.permission:integration.sync')->group(function () {
                Route::post('connector/accounts/{id}/test', [ConnectorController::class, 'testAccount'])->whereNumber('id')->name('connector.account.test');
                Route::post('connector/accounts/{id}/refresh', [ConnectorController::class, 'refreshAccount'])->whereNumber('id')->name('connector.account.refresh');
                Route::post('connector/accounts/{id}/revoke', [ConnectorController::class, 'revokeAccount'])->whereNumber('id')->name('connector.account.revoke');
                Route::patch('connector/mappings/{id}', [ConnectorController::class, 'mappingUpdate'])->whereNumber('id')->name('connector.mapping.update');
            });
        });

        // 后台用户管理：列表沿用统一后台，编辑在本模块内完成（岗位决定角色）
        Route::middleware('ec.permission:system.user.manage')->group(function () {
            Route::get('admin/tenants', [TenantController::class, 'index'])->name('console.tenants');
            Route::post('admin/tenants/{id}/switch', [TenantController::class, 'switch'])->whereNumber('id')->name('console.tenants.switch');
            Route::get('admin/users/{id}/edit', [UserAdminController::class, 'edit'])->whereNumber('id')->name('console.users.edit');
            Route::patch('admin/users/{id}', [UserAdminController::class, 'update'])->whereNumber('id')->name('console.users.update');
        });
    });
});
