<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomEcnRecord;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomSnapshot;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ECN（工程变更单）：draft → pending → approved/rejected → effective。
 *
 * 生效时：版本号 +1（1.0.0 → 1.0.1）、工程回到草稿待重新评审发布、生成只读生效快照，
 * 并把上一版快照的生效截止日锁到生效前一天。ECN 只可追加，不提供删除。
 */
class BomEcnService
{
    public const TRANSITIONS = [
        BomEcnRecord::DRAFT => [BomEcnRecord::PENDING],
        BomEcnRecord::PENDING => [BomEcnRecord::APPROVED, BomEcnRecord::REJECTED],
        BomEcnRecord::APPROVED => [BomEcnRecord::EFFECTIVE],
        BomEcnRecord::REJECTED => [],
        BomEcnRecord::EFFECTIVE => [],
    ];

    public function __construct(
        protected BomSnapshotService $snapshots,
    ) {
    }

    public function create(BomHeader $header, array $data): BomEcnRecord
    {
        $seq = (int) BomEcnRecord::query()->where('bom_header_id', $header->id)->count() + 1;

        return BomEcnRecord::create([
            'bom_header_id' => $header->id,
            'code' => 'ECN-' . $header->bom_code . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'change_type' => $data['change_type'] ?? BomEcnRecord::TYPE_MODIFY,
            'content' => $data['content'],
            'reason' => $data['reason'] ?? null,
            'status' => BomEcnRecord::DRAFT,
            'effective_mode' => $data['effective_mode'] ?? BomEcnRecord::MODE_IMMEDIATE,
            'effective_date' => $data['effective_date'] ?? null,
            'batch_no' => $data['batch_no'] ?? null,
            'impact' => $data['impact'] ?? null,
            'disposal' => $data['disposal'] ?? null,
            'affected_version' => $header->version,
            'actor_id' => auth()->id(),
        ]);
    }

    public function canTransition(BomEcnRecord $ecn, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$ecn->status] ?? [], true);
    }

    public function transition(BomEcnRecord $ecn, string $to, ?string $note = null): BomEcnRecord
    {
        if (! $this->canTransition($ecn, $to)) {
            throw new RuntimeException("ECN 不能从 {$ecn->statusLabel()} 流转到 {$to}。");
        }

        return match ($to) {
            BomEcnRecord::PENDING => $this->submit($ecn),
            BomEcnRecord::APPROVED => $this->decide($ecn, true, $note),
            BomEcnRecord::REJECTED => $this->decide($ecn, false, $note),
            BomEcnRecord::EFFECTIVE => $this->effective($ecn),
            default => $ecn,
        };
    }

    public function submit(BomEcnRecord $ecn): BomEcnRecord
    {
        $ecn->forceFill(['status' => BomEcnRecord::PENDING])->save();

        return $ecn;
    }

    public function decide(BomEcnRecord $ecn, bool $approved, ?string $note = null): BomEcnRecord
    {
        $ecn->forceFill([
            'status' => $approved ? BomEcnRecord::APPROVED : BomEcnRecord::REJECTED,
            'approver_id' => auth()->id(),
            'approval_note' => $note,
        ])->save();

        return $ecn;
    }

    public function effective(BomEcnRecord $ecn): BomEcnRecord
    {
        if ($ecn->status !== BomEcnRecord::APPROVED) {
            throw new RuntimeException('只有已批准的 ECN 可以生效。');
        }

        $effectiveFrom = $ecn->effective_mode === BomEcnRecord::MODE_DATE && $ecn->effective_date
            ? $ecn->effective_date->toDateString()
            : now()->toDateString();

        DB::transaction(function () use ($ecn, $effectiveFrom): void {
            $header = BomHeader::query()->find($ecn->bom_header_id);

            if ($header === null) {
                throw new RuntimeException('ECN 关联的 BOM 工程不存在。');
            }

            $previous = $this->snapshots->latest($header);

            $nextVersion = $this->nextVersion((string) $header->version);
            $header->forceFill([
                'version' => $nextVersion,
                'status' => BomHeader::STATUS_DRAFT,
                'effective_from' => $effectiveFrom,
                'effective_to' => null,
                'validated_at' => null,
                'checksum' => null,
            ])->save();

            $ecn->forceFill(['affected_version' => $nextVersion])->save();

            $snapshot = $this->snapshots->create($header, $nextVersion . '-' . now()->format('YmdHis'));
            $this->snapshots->stampEffective($snapshot, $effectiveFrom);

            if ($previous && $previous->id !== $snapshot->id) {
                $this->snapshots->stampEffective($previous, null, \Illuminate\Support\Carbon::parse($effectiveFrom)->subDay()->toDateString());
            }

            $ecn->forceFill([
                'status' => BomEcnRecord::EFFECTIVE,
                'snapshot_id' => $snapshot->id,
            ])->save();
        });

        return $ecn->refresh();
    }

    public function nextVersion(string $version): string
    {
        if (preg_match('/^[Vv]?(\d+)\.(\d+)\.(\d+)$/', $version, $matches) === 1) {
            return 'V' . $matches[1] . '.' . $matches[2] . '.' . ((int) $matches[3] + 1);
        }

        if (preg_match('/^[Vv]?(\d+)\.(\d+)$/', $version, $matches) === 1) {
            return 'V' . $matches[1] . '.' . ((int) $matches[2] + 1) . '.0';
        }

        return $version . '-rev';
    }

    /** 时间轴：快照与 ECN 合并倒序。 */
    public function timeline(BomHeader $header): array
    {
        $events = [];

        foreach ($header->snapshots()->get() as $snapshot) {
            $events[] = [
                'at' => $snapshot->created_at,
                'type' => 'snapshot',
                'title' => '版本快照 ' . $snapshot->version,
                'detail' => '校验和 ' . substr((string) $snapshot->checksum, 0, 12) . '…',
                'model' => $snapshot,
            ];
        }

        foreach ($header->ecns()->get() as $ecn) {
            $events[] = [
                'at' => $ecn->updated_at ?? $ecn->created_at,
                'type' => 'ecn',
                'title' => $ecn->code . ' · ' . $ecn->statusLabel(),
                'detail' => $ecn->typeLabel() . '：' . mb_substr((string) $ecn->content, 0, 40),
                'model' => $ecn,
            ];
        }

        usort($events, fn (array $a, array $b): int => ($b['at']?->timestamp ?? 0) <=> ($a['at']?->timestamp ?? 0));

        return $events;
    }

    public function latestSnapshot(BomHeader $header): ?BomSnapshot
    {
        return $this->snapshots->latest($header);
    }
}
