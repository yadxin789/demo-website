<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Defect;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\MrbReview;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

/**
 * 不合格品隔离与 MRB（P0-02，2026-12-03）。
 *
 * 三条来源都会落一张隔离单：
 *   1. 检验判定 fail（InspectionService 自动登记不良后调用 openForDefect）
 *   2. 手工登记不良（DefectController@store 调用 openForDefect）
 *   3. 批次直接隔离（QuarantineController@store，扫批次号冻结）
 *
 * MRB 结论四种处置，落定后回写隔离单 + 不良记录，返工还要建返工工单：
 *   rework（返工）/ concession（让步接收）/ scrap（报废）/ release（合格放行）
 */
class QuarantineService
{
    public function __construct(private readonly WorkOrderService $orders)
    {
    }

    public function nextQuarantineNo(): string
    {
        $prefix = 'QR-' . now()->format('Y') . '-';
        $last = Quarantine::query()
            ->where('quarantine_no', 'like', $prefix . '%')
            ->orderByDesc('quarantine_no')
            ->value('quarantine_no');
        $tail = $last ? (int) substr((string) $last, -4) : 0;

        return $prefix . str_pad((string) ($tail + 1), 4, '0', STR_PAD_LEFT);
    }

    public function nextReviewNo(): string
    {
        $prefix = 'MRB-' . now()->format('Y') . '-';
        $last = MrbReview::query()
            ->where('review_no', 'like', $prefix . '%')
            ->orderByDesc('review_no')
            ->value('review_no');
        $tail = $last ? (int) substr((string) $last, -4) : 0;

        return $prefix . str_pad((string) ($tail + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * 新建隔离单（批次 / 手工场景）。
     *
     * @param  array{source_type?:string, defect_id?:?int, inspection_id?:?int, lot_no?:?string, work_order_id?:?int, material_id?:?int, qty:float, unit?:?string, defect_code?:?string, reason?:?string, location?:?string, remark?:?string}  $data
     */
    public function open(array $data, ?int $userId = null): Quarantine
    {
        return Quarantine::query()->create([
            'quarantine_no' => $this->nextQuarantineNo(),
            'source_type' => $data['source_type'] ?? 'manual',
            'defect_id' => $data['defect_id'] ?? null,
            'inspection_id' => $data['inspection_id'] ?? null,
            'lot_no' => $data['lot_no'] ?? null,
            'work_order_id' => $data['work_order_id'] ?? null,
            'material_id' => $data['material_id'] ?? null,
            'qty' => (float) ($data['qty'] ?? 0),
            'unit' => $data['unit'] ?? null,
            'defect_code' => $data['defect_code'] ?? null,
            'reason' => $data['reason'] ?? null,
            'location' => $data['location'] ?? 'RED-01',
            'status' => 'quarantined',
            'created_by' => $userId,
            'quarantined_at' => now(),
            'remark' => $data['remark'] ?? null,
        ]);
    }

    /**
     * 不良记录 → 隔离单；同一条不良已有未结隔离单时不重复开。
     */
    public function openForDefect(Defect $defect, string $sourceType = 'defect', ?int $inspectionId = null, ?int $userId = null): Quarantine
    {
        $existing = Quarantine::query()
            ->where('defect_id', $defect->id)
            ->whereNotIn('status', Quarantine::FINAL)
            ->first();

        if ($existing) {
            return $existing;
        }

        $order = $defect->workOrder;
        $product = $order?->product;

        return $this->open([
            'source_type' => $sourceType === 'inspection' ? 'inspection' : 'defect',
            'defect_id' => $defect->id,
            'inspection_id' => $inspectionId,
            'work_order_id' => $defect->work_order_id,
            'material_id' => $order?->product_material_id,
            'qty' => (float) $defect->qty,
            'unit' => $product?->unit,
            'defect_code' => $defect->defect_code,
            'reason' => $defect->cause ?: null,
            'remark' => $order ? '来源工单 ' . $order->order_no : null,
        ], $userId);
    }

    /**
     * 开 MRB 评审：隔离单进入「评审中」。
     *
     * @param  array<int, int>  $memberIds
     */
    public function openReview(Quarantine $quarantine, ?int $chairId, array $memberIds, ?string $meetingAt, ?string $note, ?int $userId): MrbReview
    {
        return DB::connection('mes')->transaction(function () use ($quarantine, $chairId, $memberIds, $meetingAt, $note, $userId) {
            $review = MrbReview::query()->create([
                'review_no' => $this->nextReviewNo(),
                'quarantine_id' => $quarantine->id,
                'chair_id' => $chairId,
                'member_ids' => array_values(array_filter(array_map('intval', $memberIds))),
                'meeting_at' => $meetingAt ?: now(),
                'note' => $note,
                'status' => 'draft',
            ]);

            $quarantine->update(['status' => 'reviewing']);

            return $review;
        });
    }

    /**
     * MRB 结论：回写隔离单、不良记录，必要时建返工工单。
     *
     * @return array{ok:bool,message:string,rework_order:?WorkOrder}
     */
    public function conclude(MrbReview $review, string $conclusion, ?string $note, ?int $userId): array
    {
        if (! array_key_exists($conclusion, MrbReview::CONCLUSIONS)) {
            return ['ok' => false, 'message' => '处置结论不合法。', 'rework_order' => null];
        }

        $quarantine = $review->quarantine;
        if (! $quarantine) {
            return ['ok' => false, 'message' => '评审没有关联隔离单。', 'rework_order' => null];
        }
        if ($quarantine->isFinal()) {
            return ['ok' => false, 'message' => '这张隔离单已经处置完了，不能再改结论。', 'rework_order' => null];
        }
        if ($review->status === 'concluded') {
            return ['ok' => false, 'message' => '这次评审已经结论过了。', 'rework_order' => null];
        }

        $rework = null;

        DB::connection('mes')->transaction(function () use ($review, $quarantine, $conclusion, $note, $userId, &$rework) {
            $review->update([
                'status' => 'concluded',
                'conclusion' => $conclusion,
                'note' => $note ?: $review->note,
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);

            $quarantine->update([
                'status' => $conclusion,
                'decision' => $conclusion,
                'decision_note' => $note,
                'closed_at' => now(),
            ]);

            if ($quarantine->defect_id) {
                $defect = Defect::query()->find($quarantine->defect_id);
                $defect?->update([
                    'disposal' => $conclusion,
                    'status' => 'closed',
                ]);
            }

            if ($conclusion === 'rework') {
                $order = $quarantine->workOrder;
                $qty = (float) $quarantine->qty;

                if ($order && $qty > 0) {
                    $rework = $this->orders->create([
                        'product_material_id' => (int) $order->product_material_id,
                        'plan_qty' => $qty,
                        'plan_start' => now()->toDateString(),
                        'plan_end' => now()->addDays(3)->toDateString(),
                        'priority' => 1,
                        'customer' => $order->customer,
                        'remark' => 'MRB 返工：隔离单 ' . $quarantine->quarantine_no
                            . ($quarantine->defect_code ? ' · ' . $quarantine->defect_code : '')
                            . " · 源自 {$order->order_no}",
                    ]);
                }
            }
        });

        $label = MrbReview::CONCLUSIONS[$conclusion];

        return [
            'ok' => true,
            'message' => "MRB 结论已落定：{$label}。" . ($rework ? " 已生成返工工单 {$rework->order_no}。" : ''),
            'rework_order' => $rework,
        ];
    }

    /** 快捷放行（无需 MRB）：隔离单 direct release，不良按「合格放行」结案 */
    public function release(Quarantine $quarantine, ?string $note, ?int $userId): array
    {
        if ($quarantine->isFinal()) {
            return ['ok' => false, 'message' => '这张隔离单已经处置过了。'];
        }

        DB::connection('mes')->transaction(function () use ($quarantine, $note, $userId) {
            $quarantine->update([
                'status' => 'released',
                'decision' => 'release',
                'decision_note' => $note ?: '复核合格，直接放行（未开 MRB）',
                'closed_at' => now(),
            ]);

            if ($quarantine->defect_id) {
                Defect::query()->whereKey($quarantine->defect_id)->update([
                    'disposal' => 'release',
                    'status' => 'closed',
                ]);
            }

            if ($quarantine->reviews()->where('status', 'draft')->exists()) {
                $quarantine->reviews()->where('status', 'draft')->update([
                    'status' => 'concluded',
                    'conclusion' => 'release',
                    'decided_by' => $userId,
                    'decided_at' => now(),
                    'note' => trim((string) $note) !== '' ? $note : '复核合格，直接放行',
                ]);
            }
        });

        return ['ok' => true, 'message' => '已放行：' . $quarantine->quarantine_no];
    }

    /**
     * 手工转返工（沿用不良记录页的入口）：把该不良的隔离单一起收口。
     */
    public function closeForDefect(Defect $defect, string $decision, ?string $note): void
    {
        Quarantine::query()
            ->where('defect_id', $defect->id)
            ->whereNotIn('status', Quarantine::FINAL)
            ->update([
                'status' => $decision,
                'decision' => $decision,
                'decision_note' => $note,
                'closed_at' => now(),
            ]);
    }

    /** 批次隔离表单可选的最近批次 */
    public function lotOptions(int $limit = 40)
    {
        return \App\Modules\Mes\Models\Lot::query()
            ->with('material:id,code,name,unit')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'lot_no', 'material_id', 'qty', 'work_order_id']);
    }

    /** 评审成员候选（全部启用的 MES 用户） */
    public function userOptions()
    {
        return \App\Modules\Mes\Models\User::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'username']);
    }

    /** 检验单关联（给隔离单详情展示） */
    public function inspectionLabel(?Inspection $inspection): string
    {
        return $inspection?->inspection_no ?? '—';
    }
}
