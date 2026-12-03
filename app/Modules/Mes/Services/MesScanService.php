<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Lot;
use App\Modules\Mes\Models\Material;
use App\Modules\Mes\Models\ScanEvent;
use App\Modules\Mes\Models\WorkOrder;

/**
 * 扫码解析（MES 扫码采集，2026-12-03）。
 *
 * 现场有三种常见输入：
 *   1. 扫码枪（键盘模拟）直接敲一串码；
 *   2. 摄像头解出来的二维码文本；
 *   3. 人工手输。
 * 统一在这里归一化：去掉 WO:/MAT:/LOT:/SN: 前缀、兼容 JSON 负载、
 * 再按「工单号 → 批次号 → 物料编码」的优先级匹配现有主数据。
 *
 * 只读解析，不写业务表；需要留痕时由调用方 record()。
 */
class MesScanService
{
    /** 前缀 => 类型 */
    private const PREFIXES = [
        'WO' => 'work_order',
        'MO' => 'work_order',
        'MES-WO' => 'work_order',
        'MAT' => 'material',
        'M' => 'material',
        'LOT' => 'lot',
        'L' => 'lot',
        'SN' => 'lot',
    ];

    /** 归一化：返回 [code, typeHint] */
    public function parse(string $raw): array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return ['code' => '', 'type_hint' => null];
        }

        // 二维码里的 JSON，例如 {"type":"LOT","code":"LOT-20261203-001"}
        if (str_starts_with($raw, '{')) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $code = (string) ($json['code'] ?? $json['c'] ?? $json['lot_no'] ?? $json['order_no'] ?? '');
                $hint = $this->normalizeType((string) ($json['type'] ?? $json['t'] ?? ''));

                return ['code' => trim($code), 'type_hint' => $hint];
            }
        }

        // 前缀形式：WO:xxx / MAT-xxx / LOT/xxx
        if (preg_match('/^(MES-WO|WO|MO|MAT|LOT|SN|M|L)[:#\/\-](.+)$/i', $raw, $m)) {
            $prefix = strtoupper($m[1]);
            $code = trim($m[2]);

            // "M-001" 这种也可能是物料编码本身，只在明确前缀时才剥离
            if ($code !== '' && isset(self::PREFIXES[$prefix])) {
                return ['code' => $code, 'type_hint' => self::PREFIXES[$prefix]];
            }
        }

        return ['code' => $raw, 'type_hint' => null];
    }

    /**
     * 解析码值，命中工单 / 批次 / 物料之一。
     *
     * @return array{ok:bool,code:string,code_type:string,ref_type:?string,ref_id:?int,label:string,sub:string,payload:array,message:string}
     */
    public function resolve(string $raw): array
    {
        $raw = trim($raw);
        ['code' => $code, 'type_hint' => $hint] = $this->parse($raw);

        $miss = [
            'ok' => false, 'code' => $raw, 'code_type' => 'unknown', 'ref_type' => null, 'ref_id' => null,
            'label' => '未识别的码', 'sub' => $raw, 'payload' => [],
            'message' => '没有匹配到工单号、批次号或物料编码，请确认码值或到主数据里核对。',
        ];

        if ($raw === '') {
            return $miss;
        }

        // 现场码值常常自带业务前缀（WO-2026-0004 / MJ-FG-001），
        // 所以先按原串查，再按剥掉前缀的码查，避免把真实单号截断。
        $attempts = [];
        if ($hint && $code !== '') {
            $attempts[] = [$code, $hint];
        }
        $attempts[] = [$raw, null];
        if ($code !== '' && $code !== $raw) {
            $attempts[] = [$code, null];
        }

        $types = $hint ? [$hint] : ['work_order', 'lot', 'material'];

        foreach ($attempts as [$probe, $probeHint]) {
            $order = $probeHint ? [$probeHint] : $types;
            foreach ($order as $type) {
                $hit = match ($type) {
                    'work_order' => $this->hitWorkOrder($probe),
                    'lot' => $this->hitLot($probe),
                    'material' => $this->hitMaterial($probe),
                    default => null,
                };

                if ($hit !== null) {
                    $hit['code'] = $raw; // 对外始终回显扫进来的原码

                    return $hit;
                }
            }
        }

        return $miss;
    }

    /** 解析并留痕 */
    public function resolveAndRecord(string $raw, string $action = 'resolve', ?int $userId = null): array
    {
        $hit = $this->resolve($raw);
        $this->record($hit, $action, $userId);

        return $hit;
    }

    public function record(array $hit, string $action, ?int $userId = null): ScanEvent
    {
        return ScanEvent::query()->create([
            'code' => $hit['code'],
            'code_type' => $hit['code_type'],
            'ref_type' => $hit['ref_type'],
            'ref_id' => $hit['ref_id'],
            'action' => $action,
            'user_id' => $userId,
            'payload' => $hit['payload'] ?: null,
        ]);
    }

    private function normalizeType(string $type): ?string
    {
        $type = strtoupper(trim($type));

        return match ($type) {
            'WO', 'WORK_ORDER', 'WORKORDER', 'ORDER' => 'work_order',
            'LOT', 'SN', 'SERIAL' => 'lot',
            'MAT', 'MATERIAL', 'ITEM' => 'material',
            default => null,
        };
    }

    private function hitWorkOrder(string $code): ?array
    {
        $order = WorkOrder::query()
            ->with(['product:id,code,name,unit', 'operations:id,work_order_id,op_no,op_name,status,plan_qty,done_qty'])
            ->whereRaw('lower(order_no) = ?', [mb_strtolower($code)])
            ->first();

        if (! $order) {
            return null;
        }

        $pending = $order->operations
            ->whereIn('status', ['dispatched', 'in_progress'])
            ->values()
            ->map(fn ($op) => [
                'id' => (int) $op->id,
                'op_no' => $op->op_no,
                'op_name' => $op->op_name,
                'status' => $op->status,
                'remain' => max(0, round((float) $op->plan_qty - (float) $op->done_qty, 3)),
            ])
            ->all();

        return [
            'ok' => true,
            'code' => $code,
            'code_type' => 'work_order',
            'ref_type' => 'work_order',
            'ref_id' => (int) $order->id,
            'label' => '工单 ' . $order->order_no,
            'sub' => ($order->product?->code ? $order->product->code . ' ' : '') . ($order->product?->name ?? '')
                . ' · 计划 ' . rtrim(rtrim(number_format((float) $order->plan_qty, 3), '0'), '.')
                . ' · 已完成 ' . rtrim(rtrim(number_format((float) $order->done_qty, 3), '0'), '.'),
            'payload' => [
                'order_no' => $order->order_no,
                'status' => $order->status,
                'product' => $order->product?->name,
                'plan_qty' => (float) $order->plan_qty,
                'done_qty' => (float) $order->done_qty,
                'pending_operations' => $pending,
            ],
            'message' => '命中工单，可直接去报工或查看工单详情。',
        ];
    }

    private function hitLot(string $code): ?array
    {
        $lot = Lot::query()
            ->with(['material:id,code,name,unit', 'workOrder:id,order_no'])
            ->whereRaw('lower(lot_no) = ?', [mb_strtolower($code)])
            ->first();

        if (! $lot) {
            return null;
        }

        return [
            'ok' => true,
            'code' => $code,
            'code_type' => 'lot',
            'ref_type' => 'lot',
            'ref_id' => (int) $lot->id,
            'label' => '批次 ' . $lot->lot_no,
            'sub' => ($lot->material?->code ? $lot->material->code . ' ' : '') . ($lot->material?->name ?? '')
                . ' · ' . rtrim(rtrim(number_format((float) $lot->qty, 3), '0'), '.') . ($lot->material?->unit ?? '')
                . ($lot->workOrder ? ' · ' . $lot->workOrder->order_no : ''),
            'payload' => [
                'lot_no' => $lot->lot_no,
                'material' => $lot->material?->name,
                'qty' => (float) $lot->qty,
                'unit' => $lot->material?->unit,
                'work_order' => $lot->workOrder?->order_no,
                'work_order_id' => $lot->work_order_id ? (int) $lot->work_order_id : null,
                'parent_lot_no' => $lot->parent_lot_no,
                'produced_at' => optional($lot->produced_at)->toDateString(),
                'source' => $lot->source,
            ],
            'message' => '命中批次，可查看追溯、去入库或绑定父子批次。',
        ];
    }

    private function hitMaterial(string $code): ?array
    {
        $material = Material::query()
            ->whereRaw('lower(code) = ?', [mb_strtolower($code)])
            ->first();

        if (! $material) {
            return null;
        }

        $stock = (float) $material->stock_qty;
        $safety = (float) $material->safety_stock;

        return [
            'ok' => true,
            'code' => $code,
            'code_type' => 'material',
            'ref_type' => 'material',
            'ref_id' => (int) $material->id,
            'label' => '物料 ' . $material->code,
            'sub' => $material->name . ($material->spec ? ' · ' . $material->spec : '')
                . ' · 库存 ' . rtrim(rtrim(number_format($stock, 3), '0'), '.') . ($material->unit ?? ''),
            'payload' => [
                'material_code' => $material->code,
                'name' => $material->name,
                'spec' => $material->spec,
                'unit' => $material->unit,
                'stock_qty' => $stock,
                'safety_stock' => $safety,
                'below_safety' => $safety > 0 && $stock < $safety,
                'category' => $material->category,
            ],
            'message' => $safety > 0 && $stock < $safety
                ? '命中物料，当前库存低于安全库存，注意补料。'
                : '命中物料，可查看库存或进入领料发料。',
        ];
    }
}
