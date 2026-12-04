<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| MES 模块路由（产品前缀 /mes）
|--------------------------------------------------------------------------
| 全部路由挂在 /mes 前缀与 mes. 名字空间下，与其它四个产品零交叉（HC-06/07/08）。
| 中间件链固定：web → module:mes（切容器/连接/会话上下文）→ product.only:mes（enabled 校验）。
|
| 岗位边界：业务路由按 mes.permission:<code> 分组保护；系统管理员只持有后台权限，
| 不进入任何前台业务路由；各岗位仅能访问本岗位权限覆盖的页面与操作。
*/

use App\Modules\Mes\Http\Controllers\ApsController;
use App\Modules\Mes\Http\Controllers\Auth\LoginController;
use App\Modules\Mes\Http\Controllers\CostController;
use App\Modules\Mes\Http\Controllers\DashboardController;
use App\Modules\Mes\Http\Controllers\DocumentController;
use App\Modules\Mes\Http\Controllers\EnergyController;
use App\Modules\Mes\Http\Controllers\AiController;
use App\Modules\Mes\Http\Controllers\AiAssistController;
use App\Modules\Mes\Http\Controllers\OfficeController;
use App\Modules\Mes\Http\Controllers\WecomController;
use App\Modules\Mes\Http\Controllers\EquipmentController;
use App\Modules\Mes\Http\Controllers\FinishedReceiptController;
use App\Modules\Mes\Http\Controllers\ImportController;
use App\Modules\Mes\Http\Controllers\KanbanController;
use App\Modules\Mes\Http\Controllers\AndonController;
use App\Modules\Mes\Http\Controllers\MaintenanceController;
use App\Modules\Mes\Http\Controllers\ProfileController;
use App\Modules\Mes\Http\Controllers\SopController;
use App\Modules\Mes\Http\Controllers\System\AdminOpsController;
use App\Modules\Mes\Http\Controllers\System\AuditLogController;
use App\Modules\Mes\Http\Controllers\System\IntegrationController;
use App\Modules\Mes\Http\Controllers\System\RecycleBinController;
use App\Modules\Mes\Http\Controllers\RecallController;
use App\Modules\Mes\Http\Controllers\TraceController;
use App\Modules\Mes\Http\Controllers\ShiftHandoverController;
use App\Modules\Mes\Http\Controllers\ShiftScheduleController;
use App\Modules\Mes\Http\Controllers\WipController;
use App\Modules\Mes\Http\Controllers\OrganizationController;
use App\Modules\Mes\Http\Controllers\MasterData\BomController;
use App\Modules\Mes\Http\Controllers\MasterData\EcnController;
use App\Modules\Mes\Http\Controllers\MasterData\MaterialController;
use App\Modules\Mes\Http\Controllers\MasterData\RoutingController;
use App\Modules\Mes\Http\Controllers\MasterData\ShiftController;
use App\Modules\Mes\Http\Controllers\MasterData\SkillController;
use App\Modules\Mes\Http\Controllers\MasterData\ToolingController;
use App\Modules\Mes\Http\Controllers\MasterData\WorkCenterController;
use App\Modules\Mes\Http\Controllers\MaterialIssueController;
use App\Modules\Mes\Http\Controllers\MyTaskController;
use App\Modules\Mes\Http\Controllers\Quality\DefectController;
use App\Modules\Mes\Http\Controllers\Quality\InspectionController;
use App\Modules\Mes\Http\Controllers\Quality\InspectionTemplateController;
use App\Modules\Mes\Http\Controllers\Quality\MrbController;
use App\Modules\Mes\Http\Controllers\Quality\QuarantineController;
use App\Modules\Mes\Http\Controllers\Quality\SamplingController;
use App\Modules\Mes\Http\Controllers\Quality\SpcController;
use App\Modules\Mes\Http\Controllers\PlaceholderController;
use App\Modules\Mes\Http\Controllers\ReportController;
use App\Modules\Mes\Http\Controllers\ScanController;
use App\Modules\Mes\Http\Controllers\LandingController;
use App\Modules\Mes\Http\Controllers\Reports\LaborController;
use App\Modules\Mes\Http\Controllers\Reports\OeeController;
use App\Modules\Mes\Http\Controllers\Reports\OutputController;
use App\Modules\Mes\Http\Controllers\Reports\YieldController;
use App\Modules\Mes\Http\Controllers\System\DepartmentController as SystemDepartmentController;
use App\Modules\Mes\Http\Controllers\System\DelegationController as SystemDelegationController;
use App\Modules\Mes\Http\Controllers\System\NotificationController as SystemNotificationController;
use App\Modules\Mes\Http\Controllers\System\PositionController as SystemPositionController;
use App\Modules\Mes\Http\Controllers\System\RoleController as SystemRoleController;
use App\Modules\Mes\Http\Controllers\System\UserController as SystemUserController;
use App\Modules\Mes\Http\Controllers\WorkOrderController;
use App\Modules\Mes\Http\Controllers\WorkbenchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'module:mes', 'product.only:mes'])
    ->prefix('mes')
    ->name('mes.')
    ->group(function () {

        // 产品根（S8）：未登录先看对外首页，已登录进工作台
        Route::get('/', [LandingController::class, 'show'])->name('root');

        // 独立登录（已登录时由控制器自行跳回工作台）
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'login'])->name('login.submit');
        Route::post('logout', [LoginController::class, 'logout'])->name('logout');

        Route::middleware('auth:mes')->group(function () {

            // 工作台：管理员由控制器重定向到后台首页
            Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

            // 岗位工作台（Sprint 1.5）：每个主角色一个首屏
            Route::get('workbench/{workspace}', [WorkbenchController::class, 'show'])
                ->where('workspace', '[a-z\-]+')->name('workbench.show');

            // 个人资料 / 修改密码（顶栏下拉）
            Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::get('password', [ProfileController::class, 'edit'])->name('password.show');
            Route::patch('password', [ProfileController::class, 'updatePassword'])->name('password.update');

            // 车间看板
            Route::middleware('mes.permission:kanban.view')->group(function () {
                Route::get('kanban', [KanbanController::class, 'index'])->name('kanban');
            });

            // 安灯看板（P0-06）
            Route::middleware('mes.permission:andon.view')->group(function () {
                Route::get('andon', [AndonController::class, 'index'])->name('andon.index');
                Route::post('andon', [AndonController::class, 'store'])
                    ->middleware('mes.permission:andon.call')->name('andon.store');

                Route::middleware('mes.permission:andon.respond')->group(function () {
                    Route::post('andon/{call}/acknowledge', [AndonController::class, 'acknowledge'])
                        ->whereNumber('call')->name('andon.acknowledge');
                    Route::post('andon/{call}/resolve', [AndonController::class, 'resolve'])
                        ->whereNumber('call')->name('andon.resolve');
                    Route::post('andon/{call}/escalate', [AndonController::class, 'escalate'])
                        ->whereNumber('call')->name('andon.escalate');
                });
            });

            // 我的任务（操作工/班组长视角，报工页移动优先）
            Route::middleware('mes.permission:report.create')->group(function () {
                Route::get('my-tasks', [MyTaskController::class, 'index'])->name('my-tasks.index');
                Route::get('my-tasks/{operation}', [MyTaskController::class, 'report'])
                    ->whereNumber('operation')->name('my-tasks.report');
                Route::post('my-tasks/{operation}/report-json', [MyTaskController::class, 'submitReport'])
                    ->whereNumber('operation')->name('my-tasks.report-json');
            });

            // 扫码采集（P0 条码/RFID）：工作台 + 即时解析 + 父子批次绑定
            Route::middleware('mes.permission:scan.execute')->prefix('scan')->name('scan.')->group(function () {
                Route::get('/', [ScanController::class, 'index'])->name('index');
                Route::post('resolve', [ScanController::class, 'resolve'])->name('resolve');
                Route::post('bind', [ScanController::class, 'bind'])->name('bind');
            });

            // 工单（查看为工单权限；建单/下达/派工/报工/领料分别对应细分权限）
            Route::middleware('mes.permission:work-order.view')->group(function () {
                Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
                Route::get('work-orders/{workOrder}', [WorkOrderController::class, 'show'])
                    ->whereNumber('workOrder')->name('work-orders.show');
                Route::put('work-orders/{workOrder}', [WorkOrderController::class, 'update'])
                    ->whereNumber('workOrder')->middleware('mes.permission:work-order.update')
                    ->name('work-orders.update');

                Route::post('work-orders', [WorkOrderController::class, 'store'])
                    ->middleware('mes.permission:work-order.create')->name('work-orders.store');
                Route::post('work-orders/{workOrder}/release', [WorkOrderController::class, 'release'])
                    ->whereNumber('workOrder')->middleware('mes.permission:work-order.release')
                    ->name('work-orders.release');
                Route::post('work-orders/{workOrder}/dispatch-all', [WorkOrderController::class, 'dispatchAll'])
                    ->whereNumber('workOrder')->middleware('mes.permission:work-order.dispatch')
                    ->name('work-orders.dispatch-all');
                Route::post('work-orders/{workOrder}/operations/{operation}/dispatch', [WorkOrderController::class, 'dispatch'])
                    ->whereNumber('workOrder')->whereNumber('operation')
                    ->middleware('mes.permission:work-order.dispatch')
                    ->name('work-orders.operations.dispatch');
                Route::post('work-orders/{workOrder}/operations/{operation}/report', [WorkOrderController::class, 'report'])
                    ->whereNumber('workOrder')->whereNumber('operation')
                    ->middleware('mes.permission:report.create')
                    ->name('work-orders.operations.report');
                Route::post('work-orders/{workOrder}/issues', [MaterialIssueController::class, 'store'])
                    ->whereNumber('workOrder')->middleware('mes.permission:issue.manage')
                    ->name('work-orders.issues.store');
            });

            // 在制品台账（P1-03）
            Route::middleware('mes.permission:wip.view')->group(function () {
                Route::get('wip', [WipController::class, 'index'])->name('wip.index');
                Route::post('wip/snapshot', [WipController::class, 'snapshot'])
                    ->middleware('mes.permission:wip.manage')->name('wip.snapshot');
            });

            // 多工厂/多车间/多产线（P1-05）
            Route::middleware('mes.permission:org.view')->group(function () {
                Route::get('organization', [OrganizationController::class, 'index'])->name('organization.index');
                Route::post('organization/switch', [OrganizationController::class, 'switch'])->name('organization.switch');

                Route::middleware('mes.permission:org.manage')->group(function () {
                    Route::post('organization/factories', [OrganizationController::class, 'storeFactory'])->name('organization.factories.store');
                    Route::put('organization/factories/{factory}', [OrganizationController::class, 'updateFactory'])
                        ->whereNumber('factory')->name('organization.factories.update');
                    Route::post('organization/workshops', [OrganizationController::class, 'storeWorkshop'])->name('organization.workshops.store');
                    Route::put('organization/workshops/{workshop}', [OrganizationController::class, 'updateWorkshop'])
                        ->whereNumber('workshop')->name('organization.workshops.update');
                    Route::post('organization/lines', [OrganizationController::class, 'storeLine'])->name('organization.lines.store');
                    Route::put('organization/lines/{line}', [OrganizationController::class, 'updateLine'])
                        ->whereNumber('line')->name('organization.lines.update');
                    Route::post('organization/centers/{center}/assign', [OrganizationController::class, 'assignCenter'])
                        ->whereNumber('center')->name('organization.centers.assign');
                    Route::post('organization/{type}/{id}/toggle', [OrganizationController::class, 'toggle'])
                        ->where('type', 'factory|workshop|line')->whereNumber('id')->name('organization.toggle');
                });
            });

            // 领料发料
            Route::middleware('mes.permission:issue.manage')->group(function () {
                Route::get('issues', [MaterialIssueController::class, 'index'])->name('issues.index');
                Route::get('issues/{issue}', [MaterialIssueController::class, 'show'])
                    ->whereNumber('issue')->name('issues.show');
                Route::post('issues/{issue}/issue', [MaterialIssueController::class, 'issue'])
                    ->whereNumber('issue')->name('issues.issue');
            });

            // 完工入库与关单
            Route::middleware('mes.permission:receipt.view')->group(function () {
                Route::get('receipts', [FinishedReceiptController::class, 'index'])->name('receipts.index');
                Route::post('work-orders/{workOrder}/receipts', [FinishedReceiptController::class, 'store'])
                    ->whereNumber('workOrder')->middleware('mes.permission:receipt.create')
                    ->name('work-orders.receipts.store');
                Route::post('work-orders/{workOrder}/close', [FinishedReceiptController::class, 'close'])
                    ->whereNumber('workOrder')->middleware('mes.permission:work-order.close')
                    ->name('work-orders.close');
            });

            // 批次追溯
            Route::middleware('mes.permission:trace.view')->group(function () {
                Route::get('trace', [TraceController::class, 'index'])->name('trace.index');
                Route::get('trace/{lot}', [TraceController::class, 'show'])
                    ->where('lot', '[A-Za-z0-9\-]+')->name('trace.show');
            });

            // 召回演练（P2-05）
            Route::middleware('mes.permission:recall.view')->group(function () {
                Route::get('recalls', [RecallController::class, 'index'])->name('recalls.index');
                Route::get('recalls/{drill}', [RecallController::class, 'show'])
                    ->whereNumber('drill')->name('recalls.show');

                Route::middleware('mes.permission:quality.recall.initiate')->group(function () {
                    Route::post('recalls', [RecallController::class, 'store'])->name('recalls.store');
                });
                Route::post('recalls/{drill}/close', [RecallController::class, 'close'])
                    ->whereNumber('drill')->middleware('mes.permission:quality.recall.approve')
                    ->name('recalls.close');
            });

            // AI 辅助中心（P2-06）
            Route::middleware('mes.permission:ai.view')->group(function () {
                Route::get('ai/assist', [AiAssistController::class, 'index'])->name('ai.assist.index');
                Route::get('ai/assist/vision', [AiAssistController::class, 'visionForm'])
                    ->middleware('mes.permission:ai.vision')->name('ai.assist.vision');
                Route::post('ai/assist/vision', [AiAssistController::class, 'vision'])
                    ->middleware('mes.permission:ai.vision')->name('ai.assist.vision.store');
                Route::post('ai/assist/knowledge', [AiAssistController::class, 'ask'])
                    ->middleware('mes.permission:ai.knowledge')->name('ai.assist.knowledge');
                Route::post('ai/assist/schedule', [AiAssistController::class, 'runSchedule'])
                    ->middleware('mes.permission:ai.schedule')->name('ai.assist.schedule');
                Route::post('ai/assist/anomaly', [AiAssistController::class, 'runAnomaly'])
                    ->middleware('mes.permission:ai.anomaly')->name('ai.assist.anomaly');
                Route::get('ai/assist/{insight}', [AiAssistController::class, 'show'])
                    ->whereNumber('insight')->name('ai.assist.show');
                Route::get('ai/assist/{insight}/image/{which}', [AiAssistController::class, 'image'])
                    ->whereNumber('insight')->whereIn('which', ['check', 'reference'])->name('ai.assist.image');
                Route::post('ai/assist/{insight}/ack', [AiAssistController::class, 'acknowledge'])
                    ->whereNumber('insight')->name('ai.assist.ack');
            });

            // 工艺文件 SOP：查看与编写分离
            Route::middleware('mes.permission:sop.view')->group(function () {
                Route::get('sop', [SopController::class, 'index'])->name('sop.index');
                Route::get('sop/{sop}', [SopController::class, 'show'])->whereNumber('sop')->name('sop.show');
                Route::get('sop/{sop}/download', [SopController::class, 'download'])->whereNumber('sop')->name('sop.download');

                Route::middleware('mes.permission:document.create')->group(function () {
                    Route::get('sop/create', [SopController::class, 'create'])->name('sop.create');
                    Route::post('sop', [SopController::class, 'store'])->name('sop.store');
                    Route::put('sop/{sop}', [SopController::class, 'update'])->whereNumber('sop')->name('sop.update');
                    Route::delete('sop/{sop}', [SopController::class, 'destroy'])->whereNumber('sop')->name('sop.destroy');
                });
            });

            // 文档受控与电子签名（P2-04）
            Route::middleware('mes.permission:document.view')->group(function () {
                Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
                Route::get('documents/signatures', [DocumentController::class, 'signatures'])->name('documents.signatures');
                Route::get('documents/versions/{version}/download', [DocumentController::class, 'download'])
                    ->whereNumber('version')->name('documents.download');
                Route::post('documents/versions/{version}/acknowledge', [DocumentController::class, 'acknowledge'])
                    ->whereNumber('version')->middleware('mes.permission:document.acknowledge')
                    ->name('documents.acknowledge');
                Route::get('documents/{sop}', [DocumentController::class, 'show'])
                    ->whereNumber('sop')->name('documents.show');

                Route::middleware('mes.permission:document.create')->group(function () {
                    Route::post('documents/{sop}/versions', [DocumentController::class, 'storeVersion'])
                        ->whereNumber('sop')->name('documents.versions.store');
                });

                Route::post('documents/versions/{version}/submit', [DocumentController::class, 'submit'])
                    ->whereNumber('version')->middleware('mes.permission:document.submit')->name('documents.submit');

                Route::middleware('mes.permission:document.approve')->group(function () {
                    Route::post('documents/versions/{version}/approve', [DocumentController::class, 'approve'])
                        ->whereNumber('version')->name('documents.approve');
                    Route::post('documents/versions/{version}/reject', [DocumentController::class, 'reject'])
                        ->whereNumber('version')->name('documents.reject');
                });

                Route::post('documents/{sop}/obsolete', [DocumentController::class, 'obsolete'])
                    ->whereNumber('sop')->middleware('mes.permission:document.publish')->name('documents.obsolete');
            });

            // 设备与保养
            Route::middleware('mes.permission:equipment.view')->group(function () {
                Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index');
                Route::get('equipment/reliability', [EquipmentController::class, 'reliability'])
                    ->name('equipment.reliability');
                Route::get('equipment/predictive', [EquipmentController::class, 'predictive'])
                    ->name('equipment.predictive');
                Route::get('equipment/{equipment}', [EquipmentController::class, 'show'])
                    ->whereNumber('equipment')->name('equipment.show');

                Route::middleware('mes.permission:equipment.manage')->group(function () {
                    Route::post('equipment/health-profiles', [EquipmentController::class, 'storeHealthProfile'])
                        ->name('equipment.health-profiles.store');
                    Route::put('equipment/{equipment}', [EquipmentController::class, 'update'])
                        ->whereNumber('equipment')->name('equipment.update');
                });

                Route::middleware('mes.permission:maintenance.execute')->group(function () {
                    Route::post('equipment/{equipment}/checks', [EquipmentController::class, 'check'])
                        ->whereNumber('equipment')->name('equipment.checks.store');
                    Route::post('equipment/{equipment}/repairs', [EquipmentController::class, 'repair'])
                        ->whereNumber('equipment')->name('equipment.repairs.store');
                    Route::post('maintenance/orders/{order}/complete', [MaintenanceController::class, 'complete'])
                        ->whereNumber('order')->name('maintenance.orders.complete');
                });

                Route::middleware('mes.permission:maintenance.approve')->group(function () {
                    Route::put('equipment/repairs/{repair}', [EquipmentController::class, 'repairUpdate'])
                        ->whereNumber('repair')->name('equipment.repairs.update');

                    Route::prefix('maintenance')->name('maintenance.')->group(function () {
                        Route::post('plans', [MaintenanceController::class, 'storePlan'])->name('plans.store');
                        Route::put('plans/{plan}', [MaintenanceController::class, 'updatePlan'])
                            ->whereNumber('plan')->name('plans.update');
                        Route::post('generate', [MaintenanceController::class, 'generate'])->name('generate');
                    });
                });

                Route::prefix('maintenance')->name('maintenance.')->group(function () {
                    Route::get('plans', [MaintenanceController::class, 'plans'])->name('plans');
                    Route::get('orders', [MaintenanceController::class, 'orders'])->name('orders');
                });
            });

            // 能源与环境监控（P2-01）
            Route::middleware('mes.permission:energy.view')->group(function () {
                Route::get('energy', [EnergyController::class, 'index'])->name('energy.index');

                Route::middleware('mes.permission:energy.manage')->group(function () {
                    Route::post('energy/readings', [EnergyController::class, 'storeReading'])->name('energy.readings.store');
                    Route::post('energy/environment-readings', [EnergyController::class, 'storeEnvironment'])
                        ->name('energy.environment.store');
                });
            });

            // 工单成本归集与成本分析（P2-03）
            Route::middleware('mes.permission:cost.view')->group(function () {
                Route::get('cost', [CostController::class, 'index'])->name('cost.index');
                Route::get('cost/work-orders/{workOrder}', [CostController::class, 'show'])
                    ->whereNumber('workOrder')->name('cost.show');

                Route::middleware('mes.permission:cost.manage')->group(function () {
                    Route::post('cost/entries', [CostController::class, 'storeEntry'])->name('cost.entries.store');
                    Route::delete('cost/entries/{entry}', [CostController::class, 'destroyEntry'])
                        ->whereNumber('entry')->name('cost.entries.destroy');
                    Route::post('cost/rates', [CostController::class, 'storeRate'])->name('cost.rates.store');
                });
            });

            // 排产计划
            Route::middleware('mes.permission:schedule.view')->group(function () {
                Route::get('aps', [ApsController::class, 'index'])->name('aps.index');
                Route::post('aps/schedule', [ApsController::class, 'schedule'])->name('aps.schedule');
            });

            // 报工流水
            Route::middleware('mes.permission:report.view')->group(function () {
                Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            });

            // 报表（按岗位相关统计拆分）
            Route::middleware('mes.permission:report.output')->group(function () {
                Route::get('reports/output', [OutputController::class, 'index'])->name('reports.output');
            });
            Route::middleware('mes.permission:report.yield')->group(function () {
                Route::get('reports/yield', [YieldController::class, 'index'])->name('reports.yield');
            });
            Route::middleware('mes.permission:report.labor')->group(function () {
                Route::get('reports/labor', [LaborController::class, 'index'])->name('reports.labor');
            });
            Route::middleware('mes.permission:report.oee')->group(function () {
                Route::get('reports/oee', [OeeController::class, 'index'])->name('reports.oee');
            });

            // 生产主数据：查看与写入分离，避免「查看权限即可写」
            Route::middleware('mes.permission:master.view')->group(function () {
                Route::prefix('master')->name('master.')->group(function () {
                    Route::get('materials', [MaterialController::class, 'index'])->name('materials.index');
                    Route::middleware('mes.permission:engineering.material.manage')->group(function () {
                        Route::post('materials', [MaterialController::class, 'store'])->name('materials.store');
                        Route::put('materials/{material}', [MaterialController::class, 'update'])
                            ->whereNumber('material')->name('materials.update');
                    });

                    Route::prefix('boms')->name('boms.')->group(function () {
                        Route::get('/', [BomController::class, 'index'])->name('index');
                        Route::get('{bom}', [BomController::class, 'show'])->whereNumber('bom')->name('show');

                        Route::middleware('mes.permission:engineering.bom.manage')->group(function () {
                            Route::post('/', [BomController::class, 'store'])->name('store');
                            Route::put('{bom}', [BomController::class, 'update'])->whereNumber('bom')->name('update');
                            Route::delete('{bom}', [BomController::class, 'destroy'])->whereNumber('bom')->name('destroy');
                            Route::post('{bom}/lines', [BomController::class, 'addLine'])->whereNumber('bom')->name('lines.store');
                            Route::put('{bom}/lines/{line}', [BomController::class, 'updateLine'])
                                ->whereNumber('bom')->whereNumber('line')->name('lines.update');
                            Route::delete('{bom}/lines/{line}', [BomController::class, 'destroyLine'])
                                ->whereNumber('bom')->whereNumber('line')->name('lines.destroy');
                        });
                    });

                    Route::prefix('routings')->name('routings.')->group(function () {
                        Route::get('/', [RoutingController::class, 'index'])->name('index');
                        Route::get('{routing}', [RoutingController::class, 'show'])->whereNumber('routing')->name('show');

                        Route::middleware('mes.permission:engineering.routing.manage')->group(function () {
                            Route::post('/', [RoutingController::class, 'store'])->name('store');
                            Route::put('{routing}', [RoutingController::class, 'update'])->whereNumber('routing')->name('update');
                            Route::delete('{routing}', [RoutingController::class, 'destroy'])->whereNumber('routing')->name('destroy');
                            Route::post('{routing}/operations', [RoutingController::class, 'addOperation'])
                                ->whereNumber('routing')->name('operations.store');
                            Route::put('{routing}/operations/{operation}', [RoutingController::class, 'updateOperation'])
                                ->whereNumber('routing')->whereNumber('operation')->name('operations.update');
                            Route::delete('{routing}/operations/{operation}', [RoutingController::class, 'destroyOperation'])
                                ->whereNumber('routing')->whereNumber('operation')->name('operations.destroy');
                        });
                    });

                    Route::prefix('ecns')->name('ecns.')->group(function () {
                        Route::middleware('mes.permission:ecn.view')->group(function () {
                            Route::get('/', [EcnController::class, 'index'])->name('index');
                            Route::get('{ecn}', [EcnController::class, 'show'])->whereNumber('ecn')->name('show');
                        });

                        Route::middleware('mes.permission:ecn.create')->group(function () {
                            Route::get('create', [EcnController::class, 'create'])->name('create');
                            Route::post('/', [EcnController::class, 'store'])->name('store');
                            Route::post('{ecn}/bom-lines', [EcnController::class, 'addBomLine'])
                                ->whereNumber('ecn')->name('bom-lines.store');
                            Route::post('{ecn}/routing-lines', [EcnController::class, 'addRoutingLine'])
                                ->whereNumber('ecn')->name('routing-lines.store');
                            Route::delete('{ecn}/lines/{line}', [EcnController::class, 'removeLine'])
                                ->whereNumber('ecn')->whereNumber('line')->name('lines.destroy');
                        });

                        Route::post('{ecn}/submit', [EcnController::class, 'submit'])
                            ->whereNumber('ecn')->middleware('mes.permission:ecn.submit')->name('submit');

                        Route::middleware('mes.permission:ecn.approve')->group(function () {
                            Route::post('{ecn}/approve', [EcnController::class, 'approve'])->whereNumber('ecn')->name('approve');
                            Route::post('{ecn}/reject', [EcnController::class, 'reject'])->whereNumber('ecn')->name('reject');
                        });

                        Route::post('{ecn}/apply', [EcnController::class, 'apply'])
                            ->whereNumber('ecn')->middleware('mes.permission:ecn.apply')->name('apply');
                    });

                    Route::get('work-centers', [WorkCenterController::class, 'index'])->name('work-centers.index');
                    Route::middleware('mes.permission:engineering.workcenter.manage')->group(function () {
                        Route::post('work-centers', [WorkCenterController::class, 'store'])->name('work-centers.store');
                        Route::put('work-centers/{workCenter}', [WorkCenterController::class, 'update'])
                            ->whereNumber('workCenter')->name('work-centers.update');
                    });

                    Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
                    Route::middleware('mes.permission:engineering.shift.manage')->group(function () {
                        Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
                        Route::put('shifts/{shift}', [ShiftController::class, 'update'])
                            ->whereNumber('shift')->name('shifts.update');
                    });
                });
            });

            // 排班与交接班（P1-06）
            Route::middleware('mes.permission:shift.view')->group(function () {
                Route::prefix('shifts')->name('shifts.')->group(function () {
                    Route::get('schedule', [ShiftScheduleController::class, 'index'])->name('schedule.index');
                    Route::get('handovers', [ShiftHandoverController::class, 'index'])->name('handovers.index');
                    Route::get('handovers/create', [ShiftHandoverController::class, 'create'])->name('handovers.create');
                    Route::get('handovers/{handover}', [ShiftHandoverController::class, 'show'])
                        ->whereNumber('handover')->name('handovers.show');

                    Route::middleware('mes.permission:shift.manage')->group(function () {
                        Route::post('schedule', [ShiftScheduleController::class, 'store'])->name('schedule.store');
                        Route::put('schedule/{schedule}', [ShiftScheduleController::class, 'update'])
                            ->whereNumber('schedule')->name('schedule.update');
                        Route::post('handovers', [ShiftHandoverController::class, 'store'])->name('handovers.store');
                        Route::post('handovers/{handover}/items', [ShiftHandoverController::class, 'storeItem'])
                            ->whereNumber('handover')->name('handovers.items.store');
                        Route::post('handovers/{handover}/items/{item}/toggle', [ShiftHandoverController::class, 'toggleItem'])
                            ->whereNumber('handover')->whereNumber('item')->name('handovers.items.toggle');
                    });

                    Route::middleware('mes.permission:shift.confirm')->group(function () {
                        Route::post('handovers/{handover}/confirm', [ShiftHandoverController::class, 'confirm'])
                            ->whereNumber('handover')->name('handovers.confirm');
                    });
                });
            });

            // 工装 / 模具 / 夹具 / 量具（P1-01）
            Route::middleware('mes.permission:tooling.view')->group(function () {
                Route::prefix('master/toolings')->name('master.toolings.')->group(function () {
                    Route::get('/', [ToolingController::class, 'index'])->name('index');
                    Route::get('{tooling}', [ToolingController::class, 'show'])->whereNumber('tooling')->name('show');

                    Route::middleware('mes.permission:tooling.manage,tooling.design')->group(function () {
                        Route::post('/', [ToolingController::class, 'store'])->name('store');
                        Route::put('{tooling}', [ToolingController::class, 'update'])->whereNumber('tooling')->name('update');
                        Route::post('{tooling}/records', [ToolingController::class, 'storeRecord'])
                            ->whereNumber('tooling')->name('records.store');
                    });
                });
            });

            // 人员资质与技能矩阵（P1-02）
            Route::middleware('mes.permission:skill.view')->group(function () {
                Route::prefix('master/skills')->name('master.skills.')->group(function () {
                    Route::get('/', [SkillController::class, 'index'])->name('index');

                    Route::middleware('mes.permission:skill.manage')->group(function () {
                        Route::post('/', [SkillController::class, 'storeSkill'])->name('store');
                        Route::put('{skill}', [SkillController::class, 'updateSkill'])->whereNumber('skill')->name('update');
                        Route::post('certifications', [SkillController::class, 'storeCertification'])->name('certifications.store');
                        Route::delete('certifications/{certification}', [SkillController::class, 'destroyCertification'])
                            ->whereNumber('certification')->name('certifications.destroy');
                    });
                });
            });

            // 质量
            Route::middleware('mes.permission:quality.view')->group(function () {
                Route::prefix('quality')->name('quality.')->group(function () {
                    Route::get('inspections', [InspectionController::class, 'index'])->name('inspections.index');
                    Route::get('inspections/{inspection}', [InspectionController::class, 'show'])
                        ->whereNumber('inspection')->name('inspections.show');

                    Route::prefix('templates')->name('templates.')->group(function () {
                        Route::get('/', [InspectionTemplateController::class, 'index'])->name('index');
                    });

                    // AQL 抽样方案（P1-04）
                    Route::get('sampling', [SamplingController::class, 'index'])->name('sampling.index');

                    // 不合格品隔离与 MRB：查看（P0-02）
                    Route::get('quarantines', [QuarantineController::class, 'index'])->name('quarantines.index');
                    Route::get('quarantines/{quarantine}', [QuarantineController::class, 'show'])
                        ->whereNumber('quarantine')->name('quarantines.show');
                    Route::get('mrb', [MrbController::class, 'index'])->name('mrb.index');
                    Route::get('defects', [DefectController::class, 'index'])->name('defects.index');

                    // SPC 统计过程控制：查看（P0-03）
                    Route::get('spc', [SpcController::class, 'index'])->name('spc.index');

                    Route::post('inspections', [InspectionController::class, 'store'])
                        ->middleware('mes.permission:quality.inspection.execute')
                        ->name('inspections.store');

                    Route::post('inspections/{inspection}', [InspectionController::class, 'submit'])
                        ->whereNumber('inspection')->middleware('mes.permission:quality.inspection.execute')
                        ->name('inspections.submit');

                    // OQC 放行：检验员提交，QE 复核放行（P0 硬门禁）
                    Route::post('inspections/{inspection}/release', [InspectionController::class, 'release'])
                        ->whereNumber('inspection')->middleware('mes.permission:quality.oqc.release')
                        ->name('inspections.release');

                    // 隔离单：创建与释放分离
                    Route::middleware('mes.permission:quality.quarantine.create')->group(function () {
                        Route::get('quarantines/create', [QuarantineController::class, 'create'])->name('quarantines.create');
                        Route::post('quarantines', [QuarantineController::class, 'store'])->name('quarantines.store');
                    });
                    Route::post('quarantines/{quarantine}/release', [QuarantineController::class, 'release'])
                        ->whereNumber('quarantine')->middleware('mes.permission:quality.quarantine.release')
                        ->name('quarantines.release');

                    // MRB：QE 发起/主持，QM 批准结论
                    Route::post('mrb', [MrbController::class, 'store'])
                        ->middleware('mes.permission:quality.mrb.manage')->name('mrb.store');
                    Route::post('mrb/{review}/conclude', [MrbController::class, 'conclude'])
                        ->whereNumber('review')->middleware('mes.permission:quality.mrb.approve')
                        ->name('mrb.conclude');

                    // SPC 告警确认
                    Route::post('spc/alarms/{alarm}/ack', [SpcController::class, 'ack'])
                        ->whereNumber('alarm')->middleware('mes.permission:quality.spc.manage')
                        ->name('spc.alarms.ack');

                    Route::middleware('mes.permission:quality.template.manage')->group(function () {
                        Route::prefix('templates')->name('templates.')->group(function () {
                            Route::post('/', [InspectionTemplateController::class, 'store'])->name('store');
                            Route::put('{template}', [InspectionTemplateController::class, 'update'])
                                ->whereNumber('template')->name('update');
                        });

                        Route::post('sampling', [SamplingController::class, 'store'])->name('sampling.store');
                        Route::put('sampling/{plan}', [SamplingController::class, 'update'])
                            ->whereNumber('plan')->name('sampling.update');
                        Route::post('sampling/{plan}/toggle', [SamplingController::class, 'toggle'])
                            ->whereNumber('plan')->name('sampling.toggle');
                    });

                    Route::middleware('mes.permission:quality.defect.manage')->group(function () {
                        Route::post('defects', [DefectController::class, 'store'])->name('defects.store');
                        Route::put('defects/{defect}', [DefectController::class, 'update'])
                            ->whereNumber('defect')->name('defects.update');
                        Route::post('defects/{defect}/rework', [DefectController::class, 'rework'])
                            ->whereNumber('defect')->name('defects.rework');
                    });
                });
            });

            // Excel 导入
            Route::middleware('mes.permission:import.run')->group(function () {
                Route::prefix('import')->name('import.')->group(function () {
                    Route::get('/', [ImportController::class, 'index'])->name('index');
                    Route::get('template/{type}', [ImportController::class, 'template'])->name('template');
                    Route::post('{type}', [ImportController::class, 'upload'])->name('upload');
                    Route::get('{type}/preview', [ImportController::class, 'preview'])->name('preview');
                    Route::post('{type}/commit', [ImportController::class, 'commit'])->name('commit');
                    Route::delete('{type}/preview', [ImportController::class, 'discard'])->name('discard');
                });
            });

            // 系统后台：按 system.* 细分权限保护
            Route::prefix('system')->name('system.')->group(function () {
                Route::middleware('mes.permission:system.user')->group(function () {
                    Route::get('users', [SystemUserController::class, 'index'])->name('users.index');
                    Route::get('users/create', [SystemUserController::class, 'create'])->name('users.create');
                    Route::post('users', [SystemUserController::class, 'store'])->name('users.store');
                    Route::get('users/{user}/edit', [SystemUserController::class, 'edit'])
                        ->whereNumber('user')->name('users.edit');
                    Route::put('users/{user}/profile', [SystemUserController::class, 'profile'])
                        ->whereNumber('user')->name('users.profile');
                    Route::put('users/{user}', [SystemUserController::class, 'update'])
                        ->whereNumber('user')->name('users.update');
                    Route::delete('users/{user}', [SystemUserController::class, 'destroy'])
                        ->whereNumber('user')->name('users.destroy');

                    Route::get('delegations', [SystemDelegationController::class, 'index'])->name('delegations.index');
                    Route::post('delegations', [SystemDelegationController::class, 'store'])->name('delegations.store');
                    Route::delete('delegations/{delegation}', [SystemDelegationController::class, 'revoke'])
                        ->whereNumber('delegation')->name('delegations.revoke');
                });

                Route::middleware('mes.permission:system.org')->group(function () {
                    Route::get('departments', [SystemDepartmentController::class, 'index'])->name('departments.index');
                    Route::post('departments', [SystemDepartmentController::class, 'store'])->name('departments.store');
                    Route::put('departments/{department}', [SystemDepartmentController::class, 'update'])
                        ->whereNumber('department')->name('departments.update');
                    Route::delete('departments/{department}', [SystemDepartmentController::class, 'destroy'])
                        ->whereNumber('department')->name('departments.destroy');

                    Route::get('positions', [SystemPositionController::class, 'index'])->name('positions.index');
                    Route::get('positions/create', [SystemPositionController::class, 'create'])->name('positions.create');
                    Route::get('positions/{position}/edit', [SystemPositionController::class, 'edit'])
                        ->whereNumber('position')->name('positions.edit');
                    Route::post('positions', [SystemPositionController::class, 'store'])->name('positions.store');
                    Route::put('positions/{position}', [SystemPositionController::class, 'update'])
                        ->whereNumber('position')->name('positions.update');
                    Route::delete('positions/{position}', [SystemPositionController::class, 'destroy'])
                        ->whereNumber('position')->name('positions.destroy');
                });

                Route::middleware('mes.permission:system.role')->group(function () {
                    Route::get('roles', [SystemRoleController::class, 'index'])->name('roles.index');
                    Route::put('roles/{role}', [SystemRoleController::class, 'update'])->name('roles.update');
                });
            });

            // 通知消息（通用共享，各岗位可见；非管理员仅看本人通知）
            Route::middleware('mes.permission:shared.notification')->group(function () {
                Route::get('system/notifications', [SystemNotificationController::class, 'index'])
                    ->name('system.notifications.index');
            });

            // 后台运维与基础配置（控制器内二次校验仅系统管理员）
            Route::get('admin/statuses', [AdminOpsController::class, 'statuses'])->name('admin.statuses');

            // AI 助手与开通设置（2026-12-02，MES 独立 ai_* 表）
            Route::get('ai', [AiController::class, 'welcome'])->name('ai.welcome');
            Route::get('ai/notice', [AiController::class, 'notice'])->name('ai.notice');
            Route::get('ai/chat', [AiController::class, 'chat'])->name('ai.chat');
            Route::post('ai/chat', [AiController::class, 'ask'])->name('ai.ask');
            Route::post('ai/conversations', [AiController::class, 'newConversation'])->name('ai.conversations.store');
            Route::post('ai/conversations/{conversation}/clear', [AiController::class, 'clearConversation'])
                ->whereNumber('conversation')->name('ai.conversations.clear');
            Route::delete('ai/conversations/{conversation}', [AiController::class, 'destroyConversation'])
                ->whereNumber('conversation')->name('ai.conversations.destroy');

            Route::get('admin/ai-setup', [AiController::class, 'settings'])->name('admin.ai-setup');
            Route::put('admin/ai-setup', [AiController::class, 'store'])->name('admin.ai-setup.save');
            Route::put('admin/ai-setup/{provider}', [AiController::class, 'update'])
                ->whereNumber('provider')->name('admin.ai-setup.update');
            Route::post('admin/ai-setup/{provider}/toggle', [AiController::class, 'toggle'])
                ->whereNumber('provider')->name('admin.ai-setup.toggle');
            Route::post('admin/ai-setup/{provider}/test', [AiController::class, 'test'])
                ->whereNumber('provider')->name('admin.ai-setup.test');

            // 企业微信（2026-12-02，MES 独立 wecom_* 表）
            Route::get('wecom', [WecomController::class, 'guide'])->name('wecom.guide');
            Route::post('wecom/bind', [WecomController::class, 'bind'])->name('wecom.bind');
            Route::post('wecom/unbind', [WecomController::class, 'unbind'])->name('wecom.unbind');
            Route::get('admin/wecom-setup', [WecomController::class, 'settings'])->name('wecom.settings');
            Route::put('admin/wecom-setup', [WecomController::class, 'save'])->name('wecom.settings.save');

            // 协同：消息通知收件箱 + 聊天室（2026-12-02）
            Route::get('office/notifications', [OfficeController::class, 'notifications'])->name('office.notifications');
            Route::post('office/notifications/read-all', [OfficeController::class, 'notificationsReadAll'])
                ->name('office.notifications.read-all');
            Route::post('office/notifications/send', [OfficeController::class, 'notifySend'])
                ->name('office.notify.send');
            Route::post('office/notifications/{id}/read', [OfficeController::class, 'notificationRead'])
                ->name('office.notifications.read');
            Route::get('office/chat', [OfficeController::class, 'chatShow'])->name('office.chat.show');
            Route::post('office/chat/send', [OfficeController::class, 'chatSend'])->name('office.chat.send');
            Route::post('office/chat/clear', [OfficeController::class, 'chatClear'])->name('office.chat.clear');

            Route::get('admin/payment-setup', [AdminOpsController::class, 'paymentSetup'])->name('admin.payment-setup');
            Route::put('admin/payment-setup', [AdminOpsController::class, 'savePayment'])->name('admin.payment-setup.save');
            Route::get('admin/base-data', [AdminOpsController::class, 'baseData'])->name('admin.base-data');
            Route::get('admin/monitor', [AdminOpsController::class, 'monitor'])->name('admin.monitor');
            Route::get('admin/audit-logs', [AuditLogController::class, 'index'])->name('admin.audit-logs');
            Route::get('admin/backup', [AdminOpsController::class, 'backups'])->name('admin.backup');
            Route::post('admin/backup', [AdminOpsController::class, 'backupStore'])->name('admin.backup.store');
            Route::post('admin/backup/{backup}/restore', [AdminOpsController::class, 'restoreBackup'])
                ->where('backup', 'mes-backup-[0-9]{8}-[0-9]{6}\.sqlite')
                ->name('admin.backup.restore');
            Route::get('admin/backup/{backup}/download', [AdminOpsController::class, 'backupDownload'])
                ->where('backup', 'mes-backup-[0-9]{8}-[0-9]{6}\.sqlite')
                ->name('admin.backup.download');
            Route::get('admin/purge', [AdminOpsController::class, 'purge'])->name('admin.purge');
            Route::post('admin/purge/clear-cache', [AdminOpsController::class, 'clearCache'])->name('admin.purge.clear-cache');
            Route::post('admin/purge/history', [AdminOpsController::class, 'purgeHistory'])->name('admin.purge.history');
            Route::get('admin/trash', [RecycleBinController::class, 'index'])->name('admin.trash');
            Route::post('admin/trash/{type}/{id}/restore', [RecycleBinController::class, 'restore'])
                ->whereIn('type', ['bom', 'routing', 'sop', 'certification'])
                ->whereNumber('id')->name('admin.trash.restore');
            Route::delete('admin/trash/{type}/{id}', [RecycleBinController::class, 'forceDelete'])
                ->whereIn('type', ['bom', 'routing', 'sop', 'certification'])
                ->whereNumber('id')->name('admin.trash.force-delete');

            // 系统集成接口（2026-12-03，P1-08）
            Route::get('admin/integrations', [IntegrationController::class, 'index'])->name('admin.integrations');
            Route::post('admin/integrations/tokens', [IntegrationController::class, 'storeToken'])->name('admin.integrations.tokens.store');
            Route::post('admin/integrations/tokens/{token}/revoke', [IntegrationController::class, 'revokeToken'])
                ->whereNumber('token')->name('admin.integrations.tokens.revoke');
            Route::post('admin/integrations/webhooks', [IntegrationController::class, 'storeWebhook'])->name('admin.integrations.webhooks.store');
            Route::put('admin/integrations/webhooks/{webhook}', [IntegrationController::class, 'updateWebhook'])
                ->whereNumber('webhook')->name('admin.integrations.webhooks.update');
            Route::post('admin/integrations/webhooks/{webhook}/toggle', [IntegrationController::class, 'toggleWebhook'])
                ->whereNumber('webhook')->name('admin.integrations.webhooks.toggle');
            Route::post('admin/integrations/webhooks/{webhook}/test', [IntegrationController::class, 'testWebhook'])
                ->whereNumber('webhook')->name('admin.integrations.webhooks.test');
            Route::delete('admin/integrations/webhooks/{webhook}', [IntegrationController::class, 'deleteWebhook'])
                ->whereNumber('webhook')->name('admin.integrations.webhooks.delete');
        });

        // 站内聊天：真实群聊/私聊（2026-12-02 起不再使用占位页）
        Route::get('shared/chat', [OfficeController::class, 'chat'])->name('shared.chat');
    });
