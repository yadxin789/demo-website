<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Api;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\EquipmentTelemetry;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\MesIntegrationService;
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
    public function __construct(private readonly MesIntegrationService $service)
    {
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

    public function equipmentTelemetry(Request $request, string $equipmentCode): JsonResponse
    {
        $rows = $this->service->telemetry($equipmentCode, $request);

        return response()->json([
            'ok' => true,
            'data' => $rows,
            'meta' => ['equipment_code' => $equipmentCode, 'count' => count($rows)],
        ]);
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

    /** @param array<string, array<int, string>> $errors */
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
}
