<?php

declare(strict_types=1);

namespace App\Modules\Mes\Database\Seeders;

use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sprint 1：历史 OQC 检验单回填放行状态。
 *
 * 旧数据只有 result=pass，没有 release_status；若不回填，已完工工单会被
 * OQC 入库门禁挡住。这里把历史 pass 单标记为 released，放行人记为 QE，
 * 并在备注中说明是迁移回填，便于审计区分“真实放行”与“历史迁移”。
 */
class OqcBackfillSeeder extends Seeder
{
    public function run(): void
    {
        $qeId = User::query()->where('email', 'qe@mes.demo')->value('id');

        Inspection::query()
            ->where('type', 'OQC')
            ->where('result', 'pass')
            ->whereNull('release_status')
            ->orderBy('id')
            ->chunkById(200, function ($inspections) use ($qeId): void {
                foreach ($inspections as $inspection) {
                    $inspection->forceFill([
                        'release_status' => 'released',
                        'submitted_by' => $inspection->inspector_id,
                        'released_by' => $qeId,
                        'released_at' => $inspection->inspected_at ?? $inspection->created_at ?? now(),
                        'release_remark' => 'Sprint 1 历史 OQC 放行回填',
                    ])->save();
                }
            });
    }
}
