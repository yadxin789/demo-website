<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\MasterData;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\Skill;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Models\UserSkill;
use App\Modules\Mes\Services\SkillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 人员资质与技能矩阵（MES P1-02）。
 *
 * 一个页面解决三件事：技能目录、人员×技能矩阵、证书到期预警。
 * 工序资质要求在工艺路线页维护，派工/报工的持证校验在 WorkOrderService / ReportService。
 */
class SkillController extends Controller
{
    public function __construct(private readonly SkillService $skills) {}

    public function index(): View
    {
        $users = User::query()
            ->with(['department:id,name', 'position:id,name'])
            ->where('status', 'active')
            ->orderBy('team')
            ->orderBy('name')
            ->get(['id', 'name', 'employee_no', 'team', 'department_id', 'position_id']);

        $skills = $this->skills->activeSkills();

        $certs = UserSkill::query()->with(['skill', 'user:id,name'])->get();
        $matrix = $certs->groupBy('user_id')->map(fn ($group) => $group->keyBy('skill_id'));
        $upcoming = $certs
            ->filter(fn (UserSkill $c) => in_array($c->state(), ['soon', 'expired'], true))
            ->sortBy(fn (UserSkill $c) => $c->daysLeft() ?? 99999)
            ->values();

        return view('mes::master.skills.index', [
            'users' => $users,
            'skills' => $skills,
            'matrix' => $matrix,
            'upcoming' => $upcoming,
            'stat' => $this->skills->overview(),
            'levels' => Skill::LEVELS,
        ]);
    }

    public function storeSkill(Request $request): RedirectResponse
    {
        $data = $this->validateSkill($request);
        $data['code'] = strtoupper($data['code']);
        $data['source'] = 'manual';

        Skill::query()->create($data);

        return back()->with('status', "技能 {$data['code']} 已加入技能目录。");
    }

    public function updateSkill(Request $request, Skill $skill): RedirectResponse
    {
        $data = $this->validateSkill($request, $skill);
        $data['code'] = strtoupper($data['code']);
        $skill->update($data);

        return back()->with('status', "技能 {$skill->code} 已更新。");
    }

    public function storeCertification(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('mes.users', 'id')],
            'skill_id' => ['required', 'integer', Rule::exists('mes.skills', 'id')],
            'level' => ['required', 'integer', 'between:1,4'],
            'certified_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:certified_at'],
            'certificate_no' => ['nullable', 'string', 'max:60'],
        ], [], [
            'user_id' => '人员', 'skill_id' => '技能', 'level' => '等级',
            'certified_at' => '发证日期', 'expires_at' => '到期日', 'certificate_no' => '证书号',
        ]);

        $cert = $this->skills->certify($data);

        $userName = User::query()->find($data['user_id'])?->name ?? '人员';

        return back()->with('status', "已为 {$userName} 登记「{$cert->skill?->name}」资质。");
    }

    public function destroyCertification(UserSkill $certification): RedirectResponse
    {
        $name = $certification->skill?->name ?? '技能';
        $certification->delete();

        AuditLog::record(AuditLog::ACTION_MASTER_DELETE, "撤销持证：{$name}", [
            'type' => 'certification', 'id' => $certification->id,
        ]);

        return back()->with('status', "已将「{$name}」持证记录移入回收站，可在后台恢复。");
    }

    /** @return array<string, mixed> */
    private function validateSkill(Request $request, ?Skill $skill = null): array
    {
        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]*$/',
                Rule::unique('mes.skills', 'code')->ignore($skill?->id),
            ],
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', Rule::in(array_keys(Skill::CATEGORIES))],
            'validity_days' => ['nullable', 'integer', 'between:1,3650'],
            'remark' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => '技能编码用字母、数字和短横线，例如 SMT-PLACE。',
        ], [
            'code' => '技能编码', 'name' => '技能名称', 'category' => '类别',
            'validity_days' => '默认有效期', 'remark' => '说明', 'is_active' => '启用',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $data['validity_days'] = $data['validity_days'] ?? null;

        return $data;
    }
}
