<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Bom;
use App\Modules\Mes\Models\Equipment;
use App\Modules\Mes\Models\EquipmentTelemetry;
use App\Modules\Mes\Models\Factory;
use App\Modules\Mes\Models\IntegrationRequest;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\Routing;
use App\Modules\Mes\Models\WorkOrder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * MES 对外集成业务服务。
 *
 * 只做 ERP 工单/物料/库存同步、设备查询与 IoT 遥测落库；不引用其它产品的类或表。
 */
class MesIntegrationService
{
    /** 写接口幂等：同一 key 重复提交返回第一次响应。 */
    public function idempotent(Request $request, string $scope, Closure $callback): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if ($key === '') {
            $key = trim((string) $request->input('external_ref', ''));
        }

        if ($key === '') {
            return $callback();
        }

        $keyHash = hash('sha256', $scope.'|'.$key);
        $requestHash = hash('sha256', $request->getContent());
        $existing = IntegrationRequest::query()->where('key_hash', $keyHash)->first();

        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $requestHash)) {
                return $this->error('idempotency_conflict', '同一 Idempotency-Key 提交了不同内容。', 409);
            }

            return response()
                ->json($existing->response, $existing->status_code)
                ->header('X-MES-Idempotent-Replay', 'true');
        }

        $response = $callback();

        if ($response->getStatusCode() < 400) {
            IntegrationRequest::create([
                'scope' => $scope,
                'idempotency_key' => mb_substr($key, 0, 255),
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
                'status_code' => $response->getStatusCode(),
                'response' => json_decode($response->getContent(), true) ?: [],
                'client_name' => $request->attributes->get('integration_token')?->name,
            ]);
        }

        return $response;
    }

    /** @return array{status:int, body:array<string, mixed>} */
    public function upsertWorkOrder(array $data): array
    {
        $product = Material::query()->where('code', $data['product_code'])->firstOrFail();
        $factory = isset($data['factory_code'])
            ? Factory::query()->where('code', $data['factory_code'])->first()
            : Factory::query()->orderBy('id')->first();

        $bom = isset($data['bom_code'])
            ? Bom::query()->where('code', $data['bom_code'])->first()
            : Bom::query()->where('product_material_id', $product->id)->where('status', 'active')->first();

        $routing = isset($data['routing_code'])
            ? Routing::query()->where('code', $data['routing_code'])->first()
            : Routing::query()->where('product_material_id', $product->id)->where('status', 'active')->first();

        $order = WorkOrder::query()->where('order_no', $data['order_no'])->first();
        $created = $order === null;

        if ($created) {
            $order = new WorkOrder([
                'order_no' => $data['order_no'],
                'product_material_id' => $product->id,
                'bom_id' => $bom?->id,
                'routing_id' => $routing?->id,
                'factory_id' => $factory?->id,
                'plan_qty' => (float) $data['plan_qty'],
                'done_qty' => 0,
                'defect_qty' => 0,
                'status' => 'draft',
                'plan_start' => $data['plan_start'] ?? now()->toDateString(),
                'plan_end' => $data['plan_end'] ?? now()->addDays(7)->toDateString(),
                'priority' => (int) ($data['priority'] ?? 5),
                'customer' => $data['customer'] ?? null,
                'remark' => $data['remark'] ?? null,
                'source' => 'erp',
                'external_ref' => $data['external_ref'] ?? null,
            ]);
            $order->save();
        } else {
            if ($order->status === 'draft' && (float) $order->done_qty <= 0) {
                $order->plan_qty = (float) $data['plan_qty'];
                $order->bom_id = $bom?->id ?? $order->bom_id;
                $order->routing_id = $routing?->id ?? $order->routing_id;
            }

            $order->fill([
                'factory_id' => $factory?->id ?? $order->factory_id,
                'plan_start' => $data['plan_start'] ?? $order->plan_start,
                'plan_end' => $data['plan_end'] ?? $order->plan_end,
                'priority' => (int) ($data['priority'] ?? $order->priority),
                'customer' => $data['customer'] ?? $order->customer,
                'remark' => $data['remark'] ?? $order->remark,
                'source' => 'erp',
                'external_ref' => $data['external_ref'] ?? $order->external_ref,
            ])->save();
        }

        return [
            'status' => $created ? 201 : 200,
            'body' => [
                'ok' => true,
                'data' => ['work_order' => $this->workOrderRow($order->refresh()), 'created' => $created],
            ],
        ];
    }

    /** @return array{status:int, body:array<string, mixed>} */
    public function upsertMaterial(array $data): array
    {
        $material = Material::query()->where('code', $data['code'])->first();
        $created = $material === null;

        if ($created) {
            $material = new Material([
                'code' => $data['code'],
                'name' => $data['name'],
                'unit' => $data['unit'] ?? '件',
                'category' => $data['category'],
                'stock_qty' => (float) ($data['stock_qty'] ?? 0),
                'safety_stock' => (float) ($data['safety_stock'] ?? 0),
                'std_cost' => (float) ($data['std_cost'] ?? 0),
                'is_active' => $data['is_active'] ?? true,
            ]);
        }

        $fillable = ['name', 'spec', 'unit', 'category', 'safety_stock', 'stock_qty', 'std_cost', 'is_active', 'remark'];

        foreach ($fillable as $field) {
            if (array_key_exists($field, $data)) {
                $material->{$field} = $data[$field];
            }
        }

        $material->save();

        return [
            'status' => $created ? 201 : 200,
            'body' => [
                'ok' => true,
                'data' => ['material' => $this->materialRow($material), 'created' => $created],
            ],
        ];
    }

    /** @return array{status:int, body:array<string, mixed>} */
    public function syncInventory(array $data): array
    {
        $material = Material::query()->where('code', $data['material_code'])->firstOrFail();
        $before = (float) $material->stock_qty;
        $qty = (float) $data['qty'];

        $after = $data['mode'] === 'set' ? $qty : $before + $qty;
        $material->stock_qty = $after;
        $material->save();

        return [
            'status' => 200,
            'body' => [
                'ok' => true,
                'data' => [
                    'material_code' => $material->code,
                    'mode' => $data['mode'],
                    'before' => $before,
                    'change' => $after - $before,
                    'after' => $after,
                ],
            ],
        ];
    }

    /** @return array{status:int, body:array<string, mixed>} */
    public function ingestTelemetry(array $items, string $source = 'iot'): array
    {
        $codes = array_values(array_unique(array_column($items, 'equipment_code')));
        $equipments = Equipment::query()->whereIn('code', $codes)->get()->keyBy('code');

        foreach ($codes as $code) {
            if (! $equipments->has($code)) {
                return [
                    'status' => 422,
                    'body' => $this->errorBody('unknown_equipment', '设备编码不存在：'.$code),
                ];
            }
        }

        $accepted = 0;
        $duplicated = 0;

        foreach ($items as $item) {
            $equipment = $equipments->get($item['equipment_code']);

            if (isset($item['external_ref'])
                && EquipmentTelemetry::query()->where('external_ref', $item['external_ref'])->exists()) {
                $duplicated++;
                continue;
            }

            EquipmentTelemetry::create([
                'equipment_id' => $equipment->id,
                'equipment_code' => $equipment->code,
                'metric' => $item['metric'],
                'value' => (float) $item['value'],
                'unit' => $item['unit'] ?? null,
                'recorded_at' => isset($item['recorded_at']) ? Carbon::parse($item['recorded_at']) : now(),
                'source' => $item['source'] ?? $source,
                'payload' => $item['payload'] ?? null,
                'external_ref' => $item['external_ref'] ?? null,
            ]);

            $accepted++;
        }

        return [
            'status' => 201,
            'body' => [
                'ok' => true,
                'data' => ['accepted' => $accepted, 'duplicated' => $duplicated],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function workOrders(Request $request): array
    {
        return WorkOrder::query()
            ->with('product:id,code,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('updated_since'), fn ($q) => $q->where('updated_at', '>=', Carbon::parse($request->input('updated_since')))
            )
            ->orderByDesc('updated_at')
            ->limit($this->limit($request))
            ->get()
            ->map(fn (WorkOrder $order) => $this->workOrderRow($order))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function materials(Request $request): array
    {
        return Material::query()
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('keyword'), function ($q) use ($request) {
                $keyword = '%'.$request->input('keyword').'%';
                $q->where(fn ($inner) => $inner->where('code', 'like', $keyword)->orWhere('name', 'like', $keyword));
            })
            ->orderBy('code')
            ->limit($this->limit($request))
            ->get()
            ->map(fn (Material $material) => $this->materialRow($material))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function equipments(Request $request): array
    {
        return Equipment::query()
            ->with('workCenter:id,code,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderBy('code')
            ->limit($this->limit($request))
            ->get()
            ->map(fn (Equipment $equipment) => [
                'id' => $equipment->id,
                'code' => $equipment->code,
                'name' => $equipment->name,
                'status' => $equipment->status,
                'work_center' => $equipment->workCenter?->code,
                'last_check_at' => $equipment->last_check_at?->toDateTimeString(),
                'updated_at' => $equipment->updated_at?->toDateTimeString(),
            ])
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function telemetry(string $equipmentCode, Request $request): array
    {
        return EquipmentTelemetry::query()
            ->where('equipment_code', $equipmentCode)
            ->when($request->filled('metric'), fn ($q) => $q->where('metric', $request->input('metric')))
            ->when($request->filled('since'), fn ($q) => $q->where('recorded_at', '>=', Carbon::parse($request->input('since')))
            )
            ->orderByDesc('recorded_at')
            ->limit($this->limit($request))
            ->get()
            ->map(fn (EquipmentTelemetry $row) => [
                'metric' => $row->metric,
                'value' => (float) $row->value,
                'unit' => $row->unit,
                'recorded_at' => $row->recorded_at?->toIso8601String(),
                'source' => $row->source,
                'payload' => $row->payload,
            ])
            ->all();
    }

    public function error(string $code, string $message, int $status = 400): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }

    /** @return array<string, mixed> */
    public function errorBody(string $code, string $message): array
    {
        return ['ok' => false, 'error' => ['code' => $code, 'message' => $message]];
    }

    public function limit(Request $request, int $default = 50, int $max = 100): int
    {
        return max(1, min($max, (int) $request->input('limit', $default)));
    }

    /** @return array<string, mixed> */
    private function workOrderRow(WorkOrder $order): array
    {
        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'product_code' => $order->product?->code,
            'plan_qty' => (float) $order->plan_qty,
            'done_qty' => (float) $order->done_qty,
            'defect_qty' => (float) $order->defect_qty,
            'plan_start' => $order->plan_start?->toDateString(),
            'plan_end' => $order->plan_end?->toDateString(),
            'priority' => (int) $order->priority,
            'source' => $order->source,
            'external_ref' => $order->external_ref,
            'updated_at' => $order->updated_at?->toDateTimeString(),
        ];
    }

    /** @return array<string, mixed> */
    private function materialRow(Material $material): array
    {
        return [
            'id' => $material->id,
            'code' => $material->code,
            'name' => $material->name,
            'spec' => $material->spec,
            'unit' => $material->unit,
            'category' => $material->category,
            'stock_qty' => (float) $material->stock_qty,
            'safety_stock' => (float) $material->safety_stock,
            'std_cost' => (float) $material->std_cost,
            'is_active' => (bool) $material->is_active,
            'updated_at' => $material->updated_at?->toDateTimeString(),
        ];
    }
}
