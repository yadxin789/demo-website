<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Bom;
use App\Modules\Mes\Models\BomLine;
use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\EcnLine;
use App\Modules\Mes\Models\EcnReview;
use App\Modules\Mes\Models\Routing;
use App\Modules\Mes\Models\RoutingOperation;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Models\WorkOrderOperation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * 工程变更（ECN）与 BOM / 工艺版本（P0-05）。
 *
 * 设计取舍：
 * - 不新建独立的「版本表」，而是让 boms / routings 每一版都是一条真实记录（各自 code 唯一），
 *   历史工单引用的老版本 id 不变，追溯链天然连续。
 * - ECN 生效时克隆当前版本 → 叠加变更行 → 新版本启用、旧版本归档，并记录生效区间。
 * - 变更行只做「组件 / 工序」的增删改，够演示工程变更闭环；工艺参数、图纸版本不在本项范围。
 */
class EcnService
{
    public const OPEN_ORDER_STATUSES = ['draft', 'released', 'in_progress'];

    public function nextNo(): string
    {
        $prefix = 'ECN-' . now()->format('Y') . '-';
        $last = Ecn::query()->where('ecn_no', 'like', $prefix . '%')->orderByDesc('id')->value('ecn_no');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * 建单：自动带出产品当前生效的 BOM / 工艺路线。
     *
     * @param  array<string,mixed>  $data
     */
    public function create(array $data, ?int $userId): Ecn
    {
        $productId = (int) $data['product_material_id'];
        $type = $data['type'];

        $bom = in_array($type, ['bom', 'both'], true)
            ? Bom::query()->where('product_material_id', $productId)->where('status', 'active')->orderByDesc('id')->first()
            : null;
        $routing = in_array($type, ['routing', 'both'], true)
            ? Routing::query()->where('product_material_id', $productId)->where('status', 'active')->orderByDesc('id')->first()
            : null;

        if (in_array($type, ['bom', 'both'], true) && ! $bom) {
            throw ValidationException::withMessages(['product_material_id' => '这个产品还没有生效的 BOM，先在 BOM 页面建一版。']);
        }
        if (in_array($type, ['routing', 'both'], true) && ! $routing) {
            throw ValidationException::withMessages(['product_material_id' => '这个产品还没有生效的工艺路线，先在工艺路线页面建一版。']);
        }

        return Ecn::query()->create([
            'ecn_no' => $this->nextNo(),
            'title' => $data['title'],
            'type' => $type,
            'product_material_id' => $productId,
            'bom_id' => $bom?->id,
            'routing_id' => $routing?->id,
            'reason' => $data['reason'] ?? null,
            'change_desc' => $data['change_desc'] ?? null,
            'impact_note' => $data['impact_note'] ?? null,
            'effective_at' => $data['effective_at'] ?? now()->toDateString(),
            'status' => 'draft',
            'applicant_id' => $userId,
        ]);
    }

    /**
     * 加一条变更行，顺便做「基准版本里有没有这个物料 / 工序号」的校验。
     */
    public function addLine(Ecn $ecn, array $data): EcnLine
    {
        if ($ecn->status === 'applied') {
            throw ValidationException::withMessages(['target' => '这张 ECN 已经生效，不能再改变更行。']);
        }

        $target = $data['target'];
        $change = $data['change_type'];

        if ($target === 'bom') {
            $materialId = (int) ($data['material_id'] ?? 0);
            if ($change === 'add') {
                if (! $materialId) {
                    throw ValidationException::withMessages(['material_id' => '新增组件必须选物料。']);
                }
                if ($ecn->bom_id && BomLine::query()->where('bom_id', $ecn->bom_id)->where('component_material_id', $materialId)->exists()) {
                    throw ValidationException::withMessages(['material_id' => '这个物料已经在基准 BOM 里，要改用量请用「修改」。']);
                }
            } else {
                if ($ecn->bom_id && ! BomLine::query()->where('bom_id', $ecn->bom_id)->where('component_material_id', $materialId)->exists()) {
                    throw ValidationException::withMessages(['material_id' => '基准 BOM 里没有这个物料，不能修改或删除。']);
                }
                if ($change === 'update' && ($data['qty_per'] ?? null) === null && ($data['loss_rate'] ?? null) === null && ($data['seq'] ?? null) === null) {
                    throw ValidationException::withMessages(['qty_per' => '修改组件至少要填用量、损耗率或行序其中一项。']);
                }
            }
        } else {
            $opNo = (int) ($data['op_no'] ?? 0);
            if (! $opNo) {
                throw ValidationException::withMessages(['op_no' => '工序号必填。']);
            }
            $exists = $ecn->routing_id
                ? RoutingOperation::query()->where('routing_id', $ecn->routing_id)->where('op_no', $opNo)->exists()
                : false;
            if ($change === 'add' && $exists) {
                throw ValidationException::withMessages(['op_no' => '基准工艺里已有工序号 ' . $opNo . '，要改请用「修改」。']);
            }
            if ($change !== 'add' && ! $exists) {
                throw ValidationException::withMessages(['op_no' => '基准工艺里没有工序号 ' . $opNo . '。']);
            }
            if ($change === 'add' && empty($data['op_name'])) {
                throw ValidationException::withMessages(['op_name' => '新增工序必须填工序名称。']);
            }
        }

        return $ecn->lines()->create([
            'target' => $target,
            'change_type' => $change,
            'material_id' => $data['material_id'] ?? null,
            'qty_per' => $data['qty_per'] ?? null,
            'loss_rate' => $data['loss_rate'] ?? null,
            'seq' => $data['seq'] ?? null,
            'op_no' => $data['op_no'] ?? null,
            'op_name' => $data['op_name'] ?? null,
            'work_center_id' => $data['work_center_id'] ?? null,
            'std_minutes' => $data['std_minutes'] ?? null,
            'inspection_required' => $data['inspection_required'] ?? false,
            'note' => $data['note'] ?? null,
        ]);
    }

    public function removeLine(Ecn $ecn, EcnLine $line): void
    {
        abort_unless($line->ecn_id === $ecn->id, 404);
        if ($ecn->status === 'applied') {
            throw ValidationException::withMessages(['target' => '这张 ECN 已经生效，不能再删变更行。']);
        }
        $line->delete();
    }

    public function submit(Ecn $ecn): void
    {
        if ($ecn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => '只有草稿可以提交评审。']);
        }
        if ($ecn->lines()->count() === 0) {
            throw ValidationException::withMessages(['status' => '至少加一条变更行再提交评审。']);
        }

        $ecn->update(['status' => 'reviewing', 'submitted_at' => now()]);
    }

    public function approve(Ecn $ecn, ?int $userId): void
    {
        $this->assertNotApplicant($ecn, $userId, '批准');

        if ($ecn->status !== 'reviewing') {
            throw ValidationException::withMessages(['status' => '只有评审中的 ECN 可以审批。']);
        }

        $ecn->update([
            'status' => 'approved',
            'approver_id' => $userId,
            'approved_at' => now(),
        ]);

        $this->recordReview($ecn, $userId, 'approved', '同意变更');
    }

    public function reject(Ecn $ecn, ?int $userId, string $reason): void
    {
        $this->assertNotApplicant($ecn, $userId, '驳回');

        if ($ecn->status !== 'reviewing') {
            throw ValidationException::withMessages(['status' => '只有评审中的 ECN 可以驳回。']);
        }

        $ecn->update([
            'status' => 'rejected',
            'approver_id' => $userId,
            'approved_at' => now(),
            'reject_reason' => $reason,
        ]);

        $this->recordReview($ecn, $userId, 'rejected', $reason);
    }

    /** 申请人不得审批/驳回/生效自己发起的 ECN（职责分离）。 */
    private function assertNotApplicant(Ecn $ecn, ?int $userId, string $action): void
    {
        if ($userId === null) {
            throw ValidationException::withMessages(['approver' => '无法识别当前操作人，不能' . $action . ' ECN。']);
        }
        if ((int) $ecn->applicant_id === (int) $userId) {
            throw ValidationException::withMessages(['approver' => '申请人不能' . $action . '自己发起的 ECN。']);
        }
    }

    private function recordReview(Ecn $ecn, int $userId, string $decision, ?string $comment): void
    {
        $role = \App\Modules\Mes\Models\User::query()->find($userId)?->primaryRoleName();

        EcnReview::query()->create([
            'ecn_id' => $ecn->id,
            'reviewer_id' => $userId,
            'reviewer_role' => $role ?: null,
            'decision' => $decision,
            'comment' => $comment,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * 生效：克隆当前 BOM / 工艺 → 叠加变更行 → 新版本启用、旧版本归档。
     *
     * @return array{bom:?Bom,routing:?Routing,messages:array<int,string>}
     */
    public function apply(Ecn $ecn, ?int $userId): array
    {
        $this->assertNotApplicant($ecn, $userId, '生效');

        if ($ecn->status !== 'approved') {
            throw ValidationException::withMessages(['status' => '只有已审批的 ECN 可以生效。']);
        }
        if ($ecn->effective_at && $ecn->effective_at->isAfter(now()->startOfDay())) {
            throw ValidationException::withMessages(['effective_at' => '计划生效日还没到（' . $ecn->effective_at->format('Y-m-d') . '），到期后再点生效。']);
        }

        $today = now()->toDateString();
        $result = ['bom' => null, 'routing' => null, 'messages' => []];

        if (in_array($ecn->type, ['bom', 'both'], true)) {
            $base = $ecn->bom_id ? Bom::query()->find($ecn->bom_id) : null;
            if (! $base) {
                throw ValidationException::withMessages(['bom_id' => '基准 BOM 不存在，无法生效。']);
            }
            [$version, $code] = $this->nextVersionCode($base->product_material_id, 'bom');
            $new = Bom::query()->create([
                'code' => $code,
                'product_material_id' => $base->product_material_id,
                'version' => $version,
                'status' => 'active',
                'effective_from' => $today,
                'ecn_id' => $ecn->id,
                'remark' => '由 ' . $ecn->ecn_no . ' 生效',
            ]);
            foreach ($base->lines as $line) {
                $new->lines()->create([
                    'component_material_id' => $line->component_material_id,
                    'qty_per' => $line->qty_per,
                    'loss_rate' => $line->loss_rate,
                    'seq' => $line->seq,
                ]);
            }
            $this->applyBomLines($ecn, $new, $result['messages']);
            $this->archiveOld($base, $today);
            $result['bom'] = $new;
        }

        if (in_array($ecn->type, ['routing', 'both'], true)) {
            $base = $ecn->routing_id ? Routing::query()->find($ecn->routing_id) : null;
            if (! $base) {
                throw ValidationException::withMessages(['routing_id' => '基准工艺路线不存在，无法生效。']);
            }
            [$version, $code] = $this->nextVersionCode($base->product_material_id, 'routing');
            $new = Routing::query()->create([
                'code' => $code,
                'product_material_id' => $base->product_material_id,
                'version' => $version,
                'status' => 'active',
                'effective_from' => $today,
                'ecn_id' => $ecn->id,
            ]);
            foreach ($base->operations as $op) {
                $new->operations()->create([
                    'op_no' => $op->op_no,
                    'op_name' => $op->op_name,
                    'work_center_id' => $op->work_center_id,
                    'std_minutes' => $op->std_minutes,
                    'inspection_required' => $op->inspection_required,
                    'required_skills' => $op->required_skills,
                ]);
            }
            $this->applyRoutingLines($ecn, $new, $result['messages']);
            $this->archiveOld($base, $today);
            $result['routing'] = $new;
        }

        $ecn->update(['status' => 'applied', 'applied_at' => now()]);

        return $result;
    }

    /**
     * 影响分析：变更基准版本会影响多少未完工工单、在制数量、待执行工序。
     *
     * @return array<string,mixed>
     */
    public function impact(Ecn $ecn): array
    {
        $orders = WorkOrder::query()
            ->whereIn('status', self::OPEN_ORDER_STATUSES)
            ->where(function ($q) use ($ecn) {
                if ($ecn->bom_id) {
                    $q->where('bom_id', $ecn->bom_id);
                }
                if ($ecn->routing_id) {
                    $q->orWhere('routing_id', $ecn->routing_id);
                }
            })
            ->get();

        $opCount = $orders->isEmpty()
            ? 0
            : WorkOrderOperation::query()
                ->whereIn('work_order_id', $orders->pluck('id'))
                ->whereIn('status', ['pending', 'in_progress'])
                ->count();

        return [
            'orders' => $orders->count(),
            'wip_qty' => (float) $orders->sum(fn (WorkOrder $o) => max(0, (float) $o->plan_qty - (float) $o->done_qty)),
            'pending_ops' => $opCount,
            'order_nos' => $orders->take(6)->pluck('order_no')->all(),
            'bom_changes' => $ecn->lines->where('target', 'bom')->count(),
            'routing_changes' => $ecn->lines->where('target', 'routing')->count(),
        ];
    }

    public function bomVersions(int $productId): Collection
    {
        return Bom::query()->where('product_material_id', $productId)->orderByDesc('id')->get();
    }

    public function routingVersions(int $productId): Collection
    {
        return Routing::query()->where('product_material_id', $productId)->orderByDesc('id')->get();
    }

    /**
     * @return array{0:string,1:string}
     */
    private function nextVersionCode(int $productId, string $type): array
    {
        $models = $type === 'bom'
            ? Bom::query()->where('product_material_id', $productId)->get(['code', 'version'])
            : Routing::query()->where('product_material_id', $productId)->get(['code', 'version']);

        $max = 0;
        foreach ($models as $m) {
            if (preg_match('/V(\d+)$/', (string) $m->version, $match)) {
                $max = max($max, (int) $match[1]);
            }
        }
        $version = 'V' . ($max + 1);

        $base = $models->first()?->code ?? ($type === 'bom' ? 'BOM' : 'RT');
        $root = preg_replace('/-V\d+$/', '', $base);
        $code = $root . '-' . $version;
        if ($type === 'bom') {
            while (Bom::query()->where('code', $code)->exists()) {
                $code = $root . '-' . $version . '-' . substr((string) uniqid(), -4);
            }
        } else {
            while (Routing::query()->where('code', $code)->exists()) {
                $code = $root . '-' . $version . '-' . substr((string) uniqid(), -4);
            }
        }

        return [$version, $code];
    }

    /**
     * @param  array<int,string>  $messages
     */
    private function applyBomLines(Ecn $ecn, Bom $bom, array &$messages): void
    {
        foreach ($ecn->lines()->where('target', 'bom')->get() as $line) {
            $materialId = (int) $line->material_id;
            $existing = $bom->lines()->where('component_material_id', $materialId)->first();

            switch ($line->change_type) {
                case 'add':
                    if ($existing) {
                        $existing->update(['qty_per' => $line->qty_per ?? 1, 'loss_rate' => $line->loss_rate ?? 0]);
                        $messages[] = '组件 ' . $materialId . ' 已存在，按修改处理';
                    } else {
                        $bom->lines()->create([
                            'component_material_id' => $materialId,
                            'qty_per' => $line->qty_per ?? 1,
                            'loss_rate' => $line->loss_rate ?? 0,
                            'seq' => $line->seq ?? ((int) $bom->lines()->max('seq') + 10),
                        ]);
                    }
                    break;
                case 'update':
                    if ($existing) {
                        $existing->update(array_filter([
                            'qty_per' => $line->qty_per,
                            'loss_rate' => $line->loss_rate,
                            'seq' => $line->seq,
                        ], fn ($v) => $v !== null));
                    } else {
                        $messages[] = '组件 ' . $materialId . ' 在基准 BOM 中不存在，跳过修改';
                    }
                    break;
                case 'remove':
                    if ($existing) {
                        $existing->delete();
                    } else {
                        $messages[] = '组件 ' . $materialId . ' 在基准 BOM 中不存在，跳过删除';
                    }
                    break;
            }
        }
    }

    /**
     * @param  array<int,string>  $messages
     */
    private function applyRoutingLines(Ecn $ecn, Routing $routing, array &$messages): void
    {
        foreach ($ecn->lines()->where('target', 'routing')->get() as $line) {
            $opNo = (int) $line->op_no;
            $existing = $routing->operations()->where('op_no', $opNo)->first();

            switch ($line->change_type) {
                case 'add':
                    if ($existing) {
                        $messages[] = '工序 ' . $opNo . ' 已存在，跳过新增';
                        break;
                    }
                    $routing->operations()->create([
                        'op_no' => $opNo,
                        'op_name' => $line->op_name ?? '未命名工序',
                        'work_center_id' => $line->work_center_id,
                        'std_minutes' => $line->std_minutes ?? 0,
                        'inspection_required' => $line->inspection_required ?? false,
                    ]);
                    break;
                case 'update':
                    if ($existing) {
                        $existing->update(array_filter([
                            'op_name' => $line->op_name,
                            'work_center_id' => $line->work_center_id,
                            'std_minutes' => $line->std_minutes,
                            'inspection_required' => $line->inspection_required,
                        ], fn ($v) => $v !== null));
                    } else {
                        $messages[] = '工序 ' . $opNo . ' 在基准工艺中不存在，跳过修改';
                    }
                    break;
                case 'remove':
                    if ($existing) {
                        $existing->delete();
                    } else {
                        $messages[] = '工序 ' . $opNo . ' 在基准工艺中不存在，跳过删除';
                    }
                    break;
            }
        }
    }

    private function archiveOld(Bom|Routing $old, string $today): void
    {
        $old->update([
            'status' => 'archived',
            'effective_to' => $today,
        ]);
    }
}
