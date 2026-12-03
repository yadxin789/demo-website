<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AndonCall;
use App\Modules\Mes\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Andon 安灯呼叫（P0-06）。
 *
 * 职责：发号、建单、响应、解决、升级（升级写站内通知给班组长）、看板统计。
 * 升级只加级别和通知，不改变 open/acknowledged/resolved 状态，避免「状态」和「升级」两个维度打架。
 */
class AndonService
{
    public function nextNo(): string
    {
        $prefix = 'ANDON-' . now()->format('Y') . '-';
        $last = AndonCall::query()->where('call_no', 'like', $prefix . '%')->orderByDesc('id')->value('call_no');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function create(array $data, ?int $userId): AndonCall
    {
        return AndonCall::query()->create([
            'call_no' => $this->nextNo(),
            'source_type' => $data['source_type'],
            'work_order_id' => $data['work_order_id'] ?? null,
            'equipment_id' => $data['equipment_id'] ?? null,
            'work_center_id' => $data['work_center_id'] ?? null,
            'station' => $data['station'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'severity' => $data['severity'] ?? 'medium',
            'status' => 'open',
            'caller_id' => $userId,
            'called_at' => now(),
        ]);
    }

    public function acknowledge(AndonCall $call, ?int $userId): void
    {
        if ($call->status !== 'open') {
            throw ValidationException::withMessages(['status' => '这张呼叫已经被响应或已解决。']);
        }

        $now = now();

        $call->update([
            'status' => 'acknowledged',
            'responder_id' => $userId,
            'acknowledged_at' => $now,
            'response_minutes' => max(0, (int) $call->called_at?->diffInMinutes($now)),
        ]);
    }

    public function resolve(AndonCall $call, ?int $userId, string $resolution): void
    {
        if ($call->status === 'resolved') {
            throw ValidationException::withMessages(['status' => '这张呼叫已经解决过了。']);
        }
        if (trim($resolution) === '') {
            throw ValidationException::withMessages(['resolution' => '解决时要写处理结果。']);
        }

        $now = now();
        $call->update([
            'status' => 'resolved',
            'responder_id' => $call->responder_id ?: $userId,
            'acknowledged_at' => $call->acknowledged_at ?: $now,
            'response_minutes' => $call->response_minutes ?? max(0, (int) $call->called_at?->diffInMinutes($now)),
            'resolved_at' => $now,
            'resolution' => $resolution,
        ]);
    }

    /**
     * 升级：级别 +1（最多 3 级），并给班组长写站内通知。返回通知人数。
     */
    public function escalate(AndonCall $call, ?int $userId, ?string $note = null): int
    {
        if ($call->status === 'resolved') {
            throw ValidationException::withMessages(['status' => '已解决的呼叫不需要升级。']);
        }
        if ($call->escalation_level >= 3) {
            throw ValidationException::withMessages(['status' => '已经升到最高级（3 级），请联系生产经理。']);
        }

        $level = $call->escalation_level + 1;
        $call->update([
            'escalated' => true,
            'escalation_level' => $level,
            'escalated_at' => now(),
            'escalation_note' => $note,
        ]);

        $leaders = User::query()->role('leader')->get(['id', 'name']);
        if ($leaders->isEmpty()) {
            return 0;
        }

        $payload = json_encode([
            'title' => '安灯升级（' . $level . ' 级）：' . $call->call_no . ' ' . $call->title,
            'body' => '来源：' . $call->sourceLabel()
                . '｜位置：' . ($call->station ?: '未填')
                . '｜级别：' . $call->severityLabel()
                . '｜已等待 ' . $call->waitedMinutes() . ' 分钟'
                . ($note ? '｜备注：' . $note : ''),
            'level' => $level >= 2 ? 'danger' : 'warning',
            'from' => 'Andon 看板',
        ], JSON_UNESCAPED_UNICODE);

        foreach ($leaders as $leader) {
            DB::connection('mes')->table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'mes.andon.escalation',
                'notifiable_type' => User::class,
                'notifiable_id' => (int) $leader->id,
                'data' => $payload,
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $leaders->count();
    }

    /**
     * 看板统计：未闭环、待响应、处理中、今日呼叫、平均响应、超时。
     *
     * @return array<string,mixed>
     */
    public function stats(): array
    {
        $open = AndonCall::query()->where('status', 'open')->count();
        $ack = AndonCall::query()->where('status', 'acknowledged')->count();

        $today = AndonCall::query()->where('called_at', '>=', now()->startOfDay())->count();
        $resolvedToday = AndonCall::query()->where('resolved_at', '>=', now()->startOfDay())->count();

        $avgResponse = AndonCall::query()->whereNotNull('response_minutes')->avg('response_minutes');

        $overdue = AndonCall::query()
            ->where('status', 'open')
            ->where('called_at', '<=', now()->subMinutes(AndonCall::OVERDUE_MINUTES))
            ->count();

        return [
            'open' => $open,
            'acknowledged' => $ack,
            'active' => $open + $ack,
            'today' => $today,
            'resolved_today' => $resolvedToday,
            'avg_response' => $avgResponse !== null ? round((float) $avgResponse, 1) : null,
            'overdue' => $overdue,
        ];
    }

    /**
     * 异常墙：未闭环呼叫，紧急在前、等待久的在前。
     *
     * @return Collection<int,AndonCall>
     */
    public function activeCalls(): Collection
    {
        $weight = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

        return AndonCall::query()
            ->with(['workOrder:id,order_no', 'equipment:id,code,name', 'workCenter:id,code,name', 'caller:id,name', 'responder:id,name'])
            ->whereIn('status', ['open', 'acknowledged'])
            ->orderBy('called_at')
            ->get()
            ->sortBy(fn (AndonCall $c) => ($weight[$c->severity] ?? 9) * 100000 + $c->waitedMinutes())
            ->values();
    }
}
