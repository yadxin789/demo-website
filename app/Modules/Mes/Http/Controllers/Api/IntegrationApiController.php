<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Api;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AiInsight;
use App\Modules\Mes\Models\DocumentSignature;
use App\Modules\Mes\Models\DocumentVersion;
use App\Modules\Mes\Models\EnergyMeter;
use App\Modules\Mes\Models\EnvironmentSensor;
use App\Modules\Mes\Models\EquipmentTelemetry;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\RecallDrill;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderCostEntry;
use App\Modules\Mes\Services\CostService;
use App\Modules\Mes\Services\DocumentControlService;
use App\Modules\Mes\Services\EnergyService;
use App\Modules\Mes\Services\MesIntegrationService;
use App\Modules\Mes\Services\PredictiveMaintenanceService;
use App\Modules\Mes\Services\RecallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * MES 对外 REST API v1。
 *
 * 所有接口返回统一 JSON：成功 {ok:true,data:...}，失败 {ok:false,error:{code,message}}。
 * Bearer Token 与 Idempotency-Key 由中间件和服务层处理。
 */
class IntegrationApiController extends Controller
{
    public function __construct(
        private readonly MesIntegrationService $service,
        private readonly EnergyService $energy,
        private readonly PredictiveMaintenanceService $predictive,
        private readonly CostService $cost,
        private readonly DocumentControlService $documents,
        private readonly RecallService $recalls,
    ) {
    }

    public function health(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'service' => 'mes-integration',
                'version' => 'v1',
                'time' => now()->toIso8601String(),
                'materials' => Material::query()->count(),
                'work_orders' => WorkOrder::query()->count(),
                'telemetry' => EquipmentTelemetry::query()->count(),
                'energy_meters' => EnergyMeter::query()->count(),
                'environment_sensors' => EnvironmentSensor::query()->count(),
                'work_order_cost_entries' => WorkOrderCostEntry::query()->count(),
                'document_versions' => DocumentVersion::query()->count(),
                'document_signatures' => DocumentSignature::query()->count(),
                'recall_drills' => RecallDrill::query()->count(),
                'ai_insights' => AiInsight::query()->count(),
            ],
        ]);
    }

    public function workOrders(Request $request): JsonResponse
    {
        $rows = $this->service->workOrders($request);

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['count' => count($rows)],
        ]);
    }

    public function upsertWorkOrder(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_no' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]{4,40}$/'],
            'product_code' => ['required', 'string', 'exists:mes.materials,code'],
            'plan_qty' => ['required', 'numeric', 'min:0.001'],
            'bom_code' => ['nullable', 'string', 'exists:mes.boms,code'],
            'routing_code' => ['nullable', 'string', 'exists:mes.routings,code'],
            'factory_code' => ['nullable', 'string', 'exists:mes.factories,code'],
            'plan_start' => ['nullable', 'date_format:Y-m-d'],
            'plan_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:plan_start'],
            'priority' => ['nullable', 'integer', 'between:1,9'],
            'customer' => ['nullable', 'string', 'max:80'],
            'remark' => ['nullable', 'string', 'max:200'],
            'external_ref' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $data = $validator->validated();

        return $this->service->idempotent($request, 'work_order', function () use ($data) {
            $result = $this->service->upsertWorkOrder($data);

            return response()->json($result['body'], $result['status']);
        });
    }

    public function materials(Request $request): JsonResponse
    {
        $rows = $this->service->materials($request);

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['count' => count($rows)],
        ]);
    }

    public function upsertMaterial(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]{2,40}$/'],
            'name' => ['required', 'string', 'max:100'],
            'spec' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:16'],
            'category' => ['required', Rule::in(['raw', 'semi', 'finished'])],
            'safety_stock' => ['nullable', 'numeric', 'min:0'],
            'stock_qty' => ['nullable', 'numeric', 'min:0'],
            'std_cost' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'remark' => ['nullable', 'string', 'max:255'],
            'external_ref' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $data = $validator->validated();

        return $this->service->idempotent($request, 'material', function () use ($data) {
            $result = $this->service->upsertMaterial($data);

            return response()->json($result['body'], $result['status']);
        });
    }

    public function inventory(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'material_code' => ['required', 'string', 'exists:mes.materials,code'],
            'mode' => ['required', Rule::in(['set', 'adjust'])],
            'qty' => ['required', 'numeric'],
            'external_ref' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $data = $validator->validated();

        if ($data['mode'] === 'set' && (float) $data['qty'] < 0) {
            return $this->service->error('invalid_qty', 'set 模式的库存不能为负数。', 422);
        }

        return $this->service->idempotent($request, 'inventory', function () use ($data) {
            $result = $this->service->syncInventory($data);

            return response()->json($result['body'], $result['status']);
        });
    }

    public function equipments(Request $request): JsonResponse
    {
        $rows = $this->service->equipments($request);

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['count' => count($rows)],
        ]);
    }

    public function telemetry(Request $request): JsonResponse
    {
        $payload = $request->has('items')
            ? ['items' => $request->input('items')]
            : ['items' => [$request->all()]];

        $validator = Validator::make($payload, [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.equipment_code' => ['required', 'string', 'max:32'],
            'items.*.metric' => ['required', 'string', 'max:32'],
            'items.*.value' => ['required', 'numeric'],
            'items.*.unit' => ['nullable', 'string', 'max:16'],
            'items.*.recorded_at' => ['nullable', 'date'],
            'items.*.source' => ['nullable', 'string', 'max:32'],
            'items.*.external_ref' => ['nullable', 'string', 'max:64'],
            'items.*.payload' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $items = $validator->validated()['items'];

        return $this->service->idempotent($request, 'iot', function () use ($items) {
            $result = $this->service->ingestTelemetry($items);

            return response()->json($result['body'], $result['status']);
        });
    }

    public function equipmentHealth(Request $request): JsonResponse
    {
        $days = max(7, min(90, (int) $request->query('days', 14)));
        $data = $this->predictive->dashboard($days);

        return response()->json([
            'ok' => true,
            'data' => [
                'summary' => $data['summary'],
                'days' => $data['days'],
                'equipments' => $data['rows']->map(fn ($row) => [
                    'code' => $row->equipment->code,
                    'name' => $row->equipment->name,
                    'work_center' => $row->equipment->workCenter?->code,
                    'health_score' => $row->score,
                    'risk' => $row->risk,
                    'risk_label' => $row->risk_label,
                    'metrics' => $row->metrics->map(fn ($metric) => [
                        'metric' => $metric->metric,
                        'label' => $metric->label,
                        'unit' => $metric->unit,
                        'latest' => $metric->latest === null ? null : round($metric->latest, 4),
                        'state' => $metric->state,
                        'state_label' => $metric->state_label,
                        'trend_per_day' => $metric->slope === null ? null : round($metric->slope, 4),
                        'days_to_warning' => $metric->days_to_warning,
                        'score' => $metric->score,
                    ])->values(),
                    'suggestion' => $row->suggestion,
                ])->values(),
            ],
        ]);
    }

    public function documentControl(Request $request): JsonResponse
    {
        $data = $this->documents->overview();
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        $docs = array_map(fn (array $row) => [
            'code' => $row['code'],
            'title' => $row['title'],
            'control_status' => $row['control_status'],
            'current_version' => $row['current']['version_no'] ?? null,
            'effective_on' => $row['current']['effective_on'] ?? null,
            'approved_by' => $row['current']['decided_by'] ?? null,
            'signed' => $row['current']['signed'] ?? false,
            'pending_version' => $row['open']['version_no'] ?? null,
            'version_count' => $row['version_count'],
        ], array_slice($data['rows'], 0, $limit));

        return response()->json([
            'ok' => true,
            'data' => [
                'summary' => $data['summary'],
                'documents' => $docs,
            ],
            'meta' => [
                'count' => count($docs),
                'note' => '文档受控只读视图：版本与签名在 MES 内通过电子签名流程产生，接口不提供签署能力。',
            ],
        ]);
    }

    public function recalls(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $data = $this->recalls->overview();

        $drills = RecallDrill::query()
            ->latest('issued_at')->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (RecallDrill $d) => [
                'drill_no' => $d->drill_no,
                'lot_no' => $d->lot_no,
                'trigger_type' => $d->trigger_type,
                'trigger_label' => $d->triggerLabel(),
                'status' => $d->status,
                'status_label' => $d->statusLabel(),
                'reason' => $d->reason,
                'depth' => $d->depth,
                'affected_lots' => $d->affected_lots,
                'affected_work_orders' => $d->affected_work_orders,
                'affected_receipts' => $d->affected_receipts,
                'affected_qty' => (float) $d->affected_qty,
                'quarantined_qty' => (float) $d->quarantined_qty,
                'issued_by' => $d->issued_by,
                'issued_at' => $d->issued_at?->toIso8601String(),
                'closed_by' => $d->closed_by,
                'closed_at' => $d->closed_at?->toIso8601String(),
                'close_note' => $d->close_note,
            ])->values()->all();

        return response()->json([
            'ok' => true,
            'data' => [
                'summary' => $data['summary'],
                'drills' => $drills,
            ],
            'meta' => [
                'count' => count($drills),
                'note' => '召回演练只读视图：影响范围在发起时固化为快照；系统无出库/客户数据，数量口径为完工入库记录。',
            ],
        ]);
    }

    public function aiInsights(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $type = (string) $request->query('type', '');
        $query = AiInsight::query();
        if ($type !== '' && array_key_exists($type, AiInsight::TYPES)) {
            $query->where('type', $type);
        }

        $rows = $query->latest('generated_at')->limit($limit)->get()->map(fn (AiInsight $i) => [
            'insight_no' => $i->insight_no,
            'type' => $i->type,
            'type_label' => $i->typeLabel(),
            'title' => $i->title,
            'risk_level' => $i->risk_level,
            'risk_label' => $i->riskLabel(),
            'score' => $i->score !== null ? (float) $i->score : null,
            'summary' => $i->summary,
            'source_count' => $i->source_count,
            'model' => $i->model,
            'generated_by' => $i->generated_by,
            'generated_at' => $i->generated_at?->toIso8601String(),
            'acked_by' => $i->acked_by,
            'acked_at' => $i->acked_at?->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'data' => [
                'counts' => [
                    'total' => AiInsight::query()->count(),
                    'unacked' => AiInsight::query()->whereNull('acked_at')->count(),
                    'high' => AiInsight::query()->whereNull('acked_at')->whereIn('risk_level', ['high', 'critical'])->count(),
                ],
                'insights' => $rows,
            ],
            'meta' => [
                'count' => count($rows),
                'note' => 'AI 辅助只读视图：规则化分析与知识检索结果，不自动改工单、设备或质检结论；视觉结果仅为预检。',
            ],
        ]);
    }

    public function workOrderCosts(Request $request): JsonResponse
    {
        $data = $this->cost->dashboard();
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        $orders = array_map(fn (array $row) => [
            'order_no' => $row['order_no'],
            'product_code' => $row['product_code'],
            'status' => $row['status'],
            'cost_status' => $row['cost_status'],
            'plan_qty' => $row['plan_qty'],
            'done_qty' => $row['done_qty'],
            'material_cost' => $row['material_cost'],
            'issued_material_cost' => $row['issued_material_cost'],
            'wip_material_cost' => $row['wip_material_cost'],
            'labor_cost' => $row['labor_cost'],
            'machine_cost' => $row['machine_cost'],
            'overhead_cost' => $row['overhead_cost'],
            'other_cost' => $row['other_cost'],
            'total_cost' => $row['total_cost'],
            'unit_cost' => $row['unit_cost'],
            'std_total_cost' => $row['std_total_cost'],
            'variance' => $row['variance'],
            'variance_rate' => $row['variance_rate'],
            'actual_minutes' => $row['actual_minutes'],
            'accrued_minutes' => $row['accrued_minutes'],
        ], array_slice($data['rows'], 0, $limit));

        return response()->json([
            'ok' => true,
            'data' => [
                'summary' => $data['summary'],
                'orders' => $orders,
            ],
            'meta' => [
                'count' => count($orders),
                'currency' => 'CNY',
                'note' => '材料按领料量×标准单价并按产出进度结转，未产出部分为在制材料；人工/机器/制造费用按报工工时×工作中心费率，未报工工序按标准工时计提。',
            ],
        ]);
    }

    public function equipmentTelemetry(Request $request, string $equipmentCode): JsonResponse
    {
        $rows = $this->service->telemetry($equipmentCode, $request);

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['equipment_code' => $equipmentCode, 'count' => count($rows)],
        ]);
    }

    public function energy(): JsonResponse
    {
        $rows = $this->energy->apiMeters();

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['count' => count($rows), 'unit' => '按表计单位返回'],
        ]);
    }

    public function energyReadings(Request $request): JsonResponse
    {
        $payload = $request->has('items')
            ? ['items' => $request->input('items')]
            : ['items' => [$request->all()]];

        $validator = Validator::make($payload, [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.meter_code' => ['required', 'string', 'max:32', 'exists:mes.energy_meters,code'],
            'items.*.reading_value' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'items.*.reading_at' => ['nullable', 'date', 'before_or_equal:now'],
            'items.*.source' => ['nullable', 'string', 'max:16'],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'items.*.external_ref' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $result = $this->energy->ingestEnergy($validator->validated()['items'], 'iot');

        if ($result['errors'] !== []) {
            return $this->invalidArray($result['errors']);
        }

        return response()->json([
            'ok' => true,
            'data' => ['accepted' => $result['accepted'], 'duplicated' => $result['duplicated']],
        ], $result['accepted'] > 0 ? 201 : 200);
    }

    public function environment(): JsonResponse
    {
        $rows = $this->energy->apiSensors();

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['count' => count($rows)],
        ]);
    }

    public function environmentReadings(Request $request): JsonResponse
    {
        $payload = $request->has('items')
            ? ['items' => $request->input('items')]
            : ['items' => [$request->all()]];

        $validator = Validator::make($payload, [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sensor_code' => ['required', 'string', 'max:32', 'exists:mes.environment_sensors,code'],
            'items.*.temperature' => ['required', 'numeric', 'between:-40,80'],
            'items.*.humidity' => ['required', 'numeric', 'between:0,100'],
            'items.*.particle_count' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'items.*.reading_at' => ['nullable', 'date', 'before_or_equal:now'],
            'items.*.source' => ['nullable', 'string', 'max:16'],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'items.*.external_ref' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        $result = $this->energy->ingestEnvironment($validator->validated()['items'], 'iot');

        if ($result['errors'] !== []) {
            return $this->invalidArray($result['errors']);
        }

        return response()->json([
            'ok' => true,
            'data' => ['accepted' => $result['accepted'], 'duplicated' => $result['duplicated']],
        ], $result['accepted'] > 0 ? 201 : 200);
    }

    /** 演示用 Webhook 接收端：只回显事件与签名头，不落业务数据。 */
    public function webhookSink(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'event' => $request->header('X-MES-Event'),
                'delivery' => $request->header('X-MES-Delivery'),
                'signature' => $request->header('X-MES-Signature'),
                'payload_hash' => hash('sha256', $request->getContent()),
                'received_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** @param array<int, array<int, string>> $errors */
    private function invalid(array $errors): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => [
                'code' => 'validation_failed',
                'message' => '请求参数校验失败。',
                'details' => $errors,
            ],
        ], 422);
    }

    /** @param array<int, string> $errors */
    private function invalidArray(array $errors): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => [
                'code' => 'validation_failed',
                'message' => $errors[0] ?? '请求参数校验失败。',
                'details' => $errors,
            ],
        ], 422);
    }
}
