<?php

declare(strict_types=1);

use App\Modules\Ec\Http\Controllers\AftersaleController;
use App\Modules\Ec\Http\Controllers\AiController;
use App\Modules\Ec\Http\Controllers\AvatarController;
use App\Modules\Ec\Http\Controllers\ChatController;
use App\Modules\Ec\Http\Controllers\Console\UserAdminController;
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
            Route::get('shops/{id}', [ShopController::class, 'show'])->name('shop.show');
            Route::get('shops/{id}/credentials', [ShopController::class, 'credentials'])->middleware('ec.permission:credential.view')->name('shop.credentials');
            Route::get('shops/{id}/edit', [ShopController::class, 'edit'])->middleware('ec.permission:shop.manage')->name('shop.edit');
            Route::patch('shops/{id}', [ShopController::class, 'update'])->middleware('ec.permission:shop.manage')->name('shop.update');
        });

        Route::middleware('ec.permission:product.view')->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('product.index');
            Route::get('products/{id}', [ProductController::class, 'show'])->name('product.show');
            Route::get('products/{id}/listings', [ProductController::class, 'listings'])->name('product.listings');
            Route::get('products/{id}/edit', [ProductController::class, 'edit'])->middleware('ec.permission:product.master.manage')->name('product.edit');
            Route::patch('products/{id}', [ProductController::class, 'update'])->middleware('ec.permission:product.master.manage')->name('product.update');
        });

        Route::middleware('ec.permission:order.view')->group(function () {
            Route::get('orders', [OrderController::class, 'index'])->name('order.index');
            Route::get('orders/exceptions', [OrderController::class, 'exceptions'])->name('order.exceptions');
            Route::get('orders/{id}', [OrderController::class, 'show'])->name('order.show');
            Route::post('orders/{id}/fulfillment', [OrderController::class, 'fulfillment'])->middleware('ec.permission:order.ship')->name('order.fulfillment');
        });

        Route::middleware('ec.permission:aftersale.view')->group(function () {
            Route::get('aftersales', [AftersaleController::class, 'index'])->name('aftersale.index');
            Route::get('aftersales/{id}', [AftersaleController::class, 'show'])->name('aftersale.show');
            Route::post('aftersales/{id}/process', [AftersaleController::class, 'process'])->middleware('ec.permission:aftersale.process')->name('aftersale.process');
        });

        Route::middleware('ec.permission:inventory.view')->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('inventory/documents', [InventoryController::class, 'documents'])->name('inventory.document.index');
            Route::get('inventory/documents/{id}', [InventoryController::class, 'documentShow'])->name('inventory.document.show');
            Route::get('inventory/warehouses', [InventoryController::class, 'warehouses'])->name('inventory.warehouses');
            Route::get('inventory/warnings', [InventoryController::class, 'warnings'])->name('inventory.warnings');
        });
        Route::get('inventory/sync-logs', [InventoryController::class, 'syncLogs'])->middleware('ec.permission:inventory.sync.view')->name('inventory.syncLogs');

        Route::middleware('ec.permission:customer.view')->group(function () {
            Route::get('customers', [CustomerController::class, 'index'])->name('customer.index');
            Route::get('customer-groups', [CustomerController::class, 'groups'])->middleware('ec.permission:customer.manage')->name('customer.groups');
        });

        Route::middleware('ec.permission:finance.view')->group(function () {
            Route::get('finance/transactions', [FinanceController::class, 'transactions'])->name('finance.transactions');
            Route::get('finance/reconciles', [FinanceController::class, 'reconciles'])->name('finance.reconciles');
            Route::get('finance/settlements', [FinanceController::class, 'settlements'])->name('finance.settlements');
        });

        Route::middleware('ec.permission:report.view')->group(function () {
            Route::get('reports/sales', [ReportController::class, 'sales'])->name('report.sales');
            Route::get('reports/products', [ReportController::class, 'products'])->name('report.products');
            Route::get('reports/aftersale', [ReportController::class, 'aftersale'])->name('report.aftersale');
        });

        Route::middleware('ec.permission:integration.view')->group(function () {
            Route::get('integration/sync', [IntegrationController::class, 'index'])->name('integration.index');
            Route::post('integration/sync', [IntegrationController::class, 'sync'])->middleware('ec.permission:integration.sync')->name('integration.sync');
        });

        // 后台用户管理：列表沿用统一后台，编辑在本模块内完成（岗位决定角色）
        Route::middleware('ec.permission:system.user.manage')->group(function () {
            Route::get('admin/users/{id}/edit', [UserAdminController::class, 'edit'])->whereNumber('id')->name('console.users.edit');
            Route::patch('admin/users/{id}', [UserAdminController::class, 'update'])->whereNumber('id')->name('console.users.update');
        });
    });
});
