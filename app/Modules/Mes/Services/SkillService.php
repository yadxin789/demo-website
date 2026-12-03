<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Skill;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\UserSkill;
use Illuminate\Support\Collection;

/**
 * 人员资质服务（MES P1-02）。
 *
 * 核心是一件小事：给定「工序要求的技能编码」和「某个人」，判断他是否持有效证。
 * 派工、报工都走这里，避免两处各写一套判断。
 */
class SkillService
{
    /** @var array<int, Collection<int, UserSkill>> 请求内缓存，避免同一页反复查库 */
    private array $certCache = [];

    /** @return Collection<int, Skill> */
    public function activeSkills(): Collection
    {
        return Skill::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('code')
            ->get();
    }

    /** @return Collection<int, UserSkill> */
    public function certificationsOf(int $userId): Collection
    {
        return $this->certCache[$userId] ??= UserSkill::query()
            ->with('skill')
            ->where('user_id', $userId)
            ->get()
            ->keyBy('skill_id');
    }

    /**
     * 校验某人是否满足一组技能要求。
     *
     * @param  array<int, string>  $codes  工序要求的技能编码
     * @return array{required: array<int, array{code:string,name:string}>, missing: array<int, array{code:string,name:string,reason:string}>, ok: bool}
     */
    public function assess(?int $userId, array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
        if ($codes === []) {
            return ['required' => [], 'missing' => [], 'ok' => true];
        }

        $skills = Skill::query()->whereIn('code', $codes)->get()->keyBy('code');
        $certs = $userId ? $this->certificationsOf($userId) : collect();

        $required = [];
        $missing = [];

        foreach ($codes as $code) {
            $skill = $skills->get($code);
            if (! $skill) {
                $missing[] = ['code' => $code, 'name' => $code, 'reason' => '技能未维护'];

                continue;
            }

            $required[] = ['code' => $skill->code, 'name' => $skill->name];

            $cert = $certs->get($skill->id);
            if (! $cert) {
                $missing[] = ['code' => $skill->code, 'name' => $skill->name, 'reason' => '未持证'];

                continue;
            }

            $days = $cert->daysLeft();
            if ($days !== null && $days < 0) {
                $missing[] = [
                    'code' => $skill->code,
                    'name' => $skill->name,
                    'reason' => '证书已过期 ' . abs($days) . ' 天',
                ];
            }
        }

        return ['required' => $required, 'missing' => $missing, 'ok' => $missing === []];
    }

    /**
     * 授证 / 改证：同一人同一技能只留一条，重复提交即更新。
     *
     * @param  array{user_id:int, skill_id:int, level?:int, certified_at?:?string, expires_at?:?string, certificate_no?:?string}  $data
     */
    public function certify(array $data): UserSkill
    {
        $skill = Skill::query()->findOrFail((int) $data['skill_id']);

        $certifiedAt = ! empty($data['certified_at']) ? $data['certified_at'] : today()->toDateString();
        $expiresAt = $data['expires_at'] ?? null;
        if (! $expiresAt && $skill->validity_days) {
            $expiresAt = today()->addDays((int) $skill->validity_days)->toDateString();
        }

        return UserSkill::query()->updateOrCreate(
            ['user_id' => (int) $data['user_id'], 'skill_id' => $skill->id],
            [
                'level' => (int) ($data['level'] ?? 1),
                'certified_at' => $certifiedAt,
                'expires_at' => $expiresAt,
                'certificate_no' => $data['certificate_no'] ?? null,
                'source' => 'manual',
            ]
        );
    }

    /**
     * 工单详情用：给每道工序算出「要求 / 缺什么 / 是否合格」。
     *
     * @param  iterable<int, \App\Modules\Mes\Models\WorkOrderOperation>  $operations
     * @return array<int, array{required: array<int, array{code:string,name:string}>, missing: array<int, array{code:string,name:string,reason:string}>, ok: bool}>
     */
    public function assessOperations(iterable $operations): array
    {
        $result = [];
        foreach ($operations as $op) {
            $result[$op->id] = $this->assess($op->assignee_id, (array) ($op->required_skills ?? []));
        }

        return $result;
    }

    /** 人员资质概览：持证人数、证书数、30 天内到期、已过期。 */
    public function overview(): array
    {
        $certs = UserSkill::query()->get();
        $activeUsers = User::query()->where('status', 'active')->count();

        return [
            'certs' => $certs->count(),
            'covered' => $certs->pluck('user_id')->unique()->count(),
            'people' => $activeUsers,
            'soon' => $certs->filter(fn (UserSkill $c) => $c->state() === 'soon')->count(),
            'expired' => $certs->filter(fn (UserSkill $c) => $c->state() === 'expired')->count(),
        ];
    }
}
