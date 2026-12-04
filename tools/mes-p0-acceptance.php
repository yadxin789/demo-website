<?php

declare(strict_types=1);

/**
 * Sprint 1 / P0 服务层验收：
 *  1. ECN 申请人不得审批自己的单
 *  2. OQC 提交人不得放行自己的单
 *  3. OQC 未放行时工单不能入库；QE 放行后可入库
 *
 * 全部在 mes 库事务内执行，结束回滚，不改演示数据。
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Mes\Models\Ecn;
use App\Modules\Mes\Models\Inspection;
use App\Modules\Mes\Models\WorkOrder;
use App\Modules\Mes\Services\CompletionService;
use App\Modules\Mes\Services\EcnService;
use App\Modules\Mes\Services\InspectionService;
use Illuminate\Support\Facades\DB;

config(['database.default' => 'mes']);
DB::setDefaultConnection('mes');

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fail;
    if (! $ok) {
        $fail++;
    }
    echo str_pad($label, 52) . ($ok ? 'OK' : 'FAIL') . ($detail !== '' ? "  {$detail}" : '') . PHP_EOL;
}

/** 捕获 ValidationException 的文案；返回 null 表示没有抛异常 */
function rejection(callable $fn): ?string
{
    try {
        $fn();
    } catch (Illuminate\Validation\ValidationException $e) {
        return (string) collect($e->errors())->flatten()->first();
    } catch (Throwable $e) {
        return get_class($e) . ': ' . $e->getMessage();
    }

    return null;
}

DB::connection('mes')->beginTransaction();

try {
    // 隔离演示数据：工单 4 只保留本脚本临时创建的 OQC
    Inspection::query()->where('work_order_id', 4)->delete();

    // 1) ECN 职责分离
    $ecn = Ecn::query()->create([
        'ecn_no' => 'ECN-P0-TEST-' . date('His'),
        'title' => 'P0 职责分离验收',
        'type' => 'bom',
        'product_material_id' => 1,
        'status' => 'reviewing',
        'applicant_id' => 11,
        'source' => 'manual',
    ]);

    $selfApprove = rejection(fn () => app(EcnService::class)->approve($ecn, 11));
    check('ECN 申请人自批被拦截', $selfApprove !== null && str_contains($selfApprove, '申请人不能'), (string) $selfApprove);

    $selfApply = rejection(fn () => app(EcnService::class)->apply($ecn, 11));
    check('ECN 申请人生效自己的单被拦截', $selfApply !== null && str_contains($selfApply, '不能生效'), (string) $selfApply);

    $otherApprove = rejection(fn () => app(EcnService::class)->approve($ecn->fresh(), 6));
    check('非申请人审批通过', $otherApprove === null, (string) $otherApprove);
    check('审批写入会签记录', $ecn->fresh()->reviews()->where('decision', 'approved')->count() === 1);

    // 2) OQC 双人放行（批次级：检验单绑定批次）
    $lotNo = 'LOT-P0-TEST-' . date('His');
    $inspection = Inspection::query()->create([
        'inspection_no' => 'QC-P0-TEST-' . date('His'),
        'work_order_id' => 4,
        'type' => 'OQC',
        'lot_no' => $lotNo,
        'result' => 'pass',
        'release_status' => 'submitted',
        'inspector_id' => 18,
        'submitted_by' => 18,
        'inspected_at' => now(),
    ]);

    $selfRelease = rejection(fn () => app(InspectionService::class)->release($inspection, 18));
    check('OQC 提交人自放行被拦截', $selfRelease !== null && str_contains($selfRelease, '提交人不能放行'), (string) $selfRelease);

    // 3) OQC 未放行 → 入库被门禁拦住
    $order = WorkOrder::query()->findOrFail(4);
    $blocked = app(CompletionService::class)->receive($order, ['qty' => 1, 'warehouse' => '成品库'], 1);
    check('OQC 未放行时入库被拦截', $blocked['ok'] === false && str_contains($blocked['message'], 'OQC 未放行'), $blocked['message']);

    // 4) QE 放行 → 指定批次可入库，未放行批次仍被拦截
    $released = app(InspectionService::class)->release($inspection->fresh(), 15);
    check('QE 放行 OQC 成功', $released->release_status === 'released' && $released->released_by === 15);
    check('放行时间已写入', $released->released_at !== null);

    $wrongLot = app(CompletionService::class)->receive($order->fresh(), ['qty' => 1, 'lot_no' => 'LOT-NOT-RELEASED', 'warehouse' => '成品库'], 1);
    check('未放行批次入库被拦截', $wrongLot['ok'] === false && str_contains($wrongLot['message'], 'OQC 未放行'), $wrongLot['message']);

    Inspection::query()->create([
        'inspection_no' => 'QC-P0-TEST2-' . date('His'),
        'work_order_id' => 4,
        'type' => 'OQC',
        'lot_no' => $lotNo . '-B',
        'result' => 'pass',
        'release_status' => 'released',
        'inspector_id' => 18,
        'submitted_by' => 18,
        'released_by' => 15,
        'released_at' => now(),
        'inspected_at' => now(),
    ]);

    $ambiguous = app(CompletionService::class)->receive($order->fresh(), ['qty' => 1, 'warehouse' => '成品库'], 1);
    check('多批次未指定批次被拦截', $ambiguous['ok'] === false && str_contains($ambiguous['message'], '多个已放行批次'), $ambiguous['message']);

    $passed = app(CompletionService::class)->receive($order->fresh(), ['qty' => 1, 'lot_no' => $lotNo, 'warehouse' => '成品库'], 1);
    check('OQC 放行后按批次入库成功', $passed['ok'] === true, $passed['message']);
} finally {
    DB::connection('mes')->rollBack();
}

echo PHP_EOL;
if ($fail === 0) {
    echo 'P0 服务层验收全部通过' . PHP_EOL;
    exit(0);
}

echo "P0 服务层验收失败 {$fail} 项" . PHP_EOL;
exit(1);
