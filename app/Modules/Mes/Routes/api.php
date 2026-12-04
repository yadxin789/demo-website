<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| MES 对外集成 API v1（/api/mes/v1）
|--------------------------------------------------------------------------
| 独立于 /mes 页面路由：不挂 web/CSRF，使用 Bearer Token（integration.auth）。
| 中间件 module:mes 负责切到 MES 库与日志通道；product.only:mes 负责产品启用校验。
*/

use App\Modules\Mes\Http\Controllers\Api\IntegrationApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:mes', 'throttle:120,1'])
    ->prefix('api/mes/v1')
    ->name('mes.api.')
    ->group(function () {
        // 演示用 Webhook 接收端，供后台「测试投递」或本地联调；不写业务数据。
        Route::post('webhook-sink', [IntegrationApiController::class, 'webhookSink'])
            ->name('webhook-sink');

        Route::middleware('integration.auth:read')->group(function () {
            Route::get('health', [IntegrationApiController::class, 'health'])->name('health');
            Route::get('work-orders', [IntegrationApiController::class, 'workOrders'])->name('work-orders.index');
            Route::get('materials', [IntegrationApiController::class, 'materials'])->name('materials.index');
            Route::get('equipment', [IntegrationApiController::class, 'equipments'])->name('equipment.index');
            Route::get('equipment/health', [IntegrationApiController::class, 'equipmentHealth'])
                ->name('equipment.health');
            Route::get('equipment/{equipmentCode}/telemetry', [IntegrationApiController::class, 'equipmentTelemetry'])
                ->where('equipmentCode', '[A-Za-z0-9_-]+')
                ->name('equipment.telemetry');
            Route::get('energy', [IntegrationApiController::class, 'energy'])->name('energy.index');
            Route::get('environment', [IntegrationApiController::class, 'environment'])->name('environment.index');
            Route::get('work-order-costs', [IntegrationApiController::class, 'workOrderCosts'])
                ->name('work-order-costs.index');
            Route::get('document-control', [IntegrationApiController::class, 'documentControl'])
                ->name('document-control.index');
            Route::get('recalls', [IntegrationApiController::class, 'recalls'])->name('recalls.index');
            Route::get('ai-insights', [IntegrationApiController::class, 'aiInsights'])->name('ai-insights.index');
        });

        Route::middleware('integration.auth:write')->group(function () {
            Route::post('work-orders', [IntegrationApiController::class, 'upsertWorkOrder'])->name('work-orders.upsert');
            Route::post('materials', [IntegrationApiController::class, 'upsertMaterial'])->name('materials.upsert');
            Route::post('inventory', [IntegrationApiController::class, 'inventory'])->name('inventory.sync');
        });

        Route::middleware('integration.auth:iot')->group(function () {
            Route::post('iot/telemetry', [IntegrationApiController::class, 'telemetry'])->name('iot.telemetry');
            Route::post('energy/readings', [IntegrationApiController::class, 'energyReadings'])->name('energy.readings');
            Route::post('environment/readings', [IntegrationApiController::class, 'environmentReadings'])->name('environment.readings');
        });
    });
