<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomCodeRule;
use App\Modules\Erp\Models\MasterData\Material;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 料号编码：按大类规则（前缀 + 定长流水）生成，落库前做唯一性检查；
 * 导入时"自动建料号"也走这里，保证编码规则只有一个出口。
 */
class BomCodeService
{
    public function preview(string $majorCode): string
    {
        $rule = BomCodeRule::query()->where('major_code', $majorCode)->first();

        if (! $rule) {
            return strtoupper($majorCode) . str_pad('1', 6, '0', STR_PAD_LEFT);
        }

        return $this->format($rule, (int) $rule->next_seq);
    }

    public function next(string $majorCode): string
    {
        return DB::transaction(function () use ($majorCode): string {
            $rule = BomCodeRule::query()->where('major_code', $majorCode)->lockForUpdate()->first();

            if (! $rule) {
                throw new RuntimeException("大类 {$majorCode} 还没有配置编码规则。");
            }

            $sequence = (int) $rule->next_seq;

            do {
                $code = $this->format($rule, $sequence);
                $sequence++;
            } while (Material::query()->where('material_code', $code)->exists() && $sequence < 10_000_000);

            $rule->forceFill(['next_seq' => $sequence, 'sample' => $code])->save();

            return $code;
        });
    }

    protected function format(BomCodeRule $rule, int $sequence): string
    {
        return strtoupper((string) $rule->prefix) . str_pad((string) $sequence, max(1, (int) $rule->digits), '0', STR_PAD_LEFT);
    }
}
