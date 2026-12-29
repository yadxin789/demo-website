<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 库存报警：把「低于安全库存 / 断货 / 超储」的物料一次性盘出来。
 *
 * 两个来源，各按各的字段口径：
 *   erp 库：safe_stocks（material_id, warehouse_id, min_qty, max_qty）+ inventory_stock（status=available 的 qty - reserved_qty）
 *   mes 库：materials（safety_stock vs stock_qty，MES 侧是单一仓库口径）
 *
 * 结果同时写：
 *   1) storage/app/alerts/stock-alert-<时间戳>.json   —— 供后续接邮件/企业微信
 *   2) storage/app/alerts/stock-latest.json           —— 固定路径，方便看板或外部脚本读取
 *   3) 日志 storage/logs/laravel.log                  —— 定时任务执行留痕
 *
 * 用法：
 *   php artisan stock:alert
 *   php artisan stock:alert --json
 *   php artisan stock:alert --source=mes
 */
class StockAlertCommand extends Command
{
    protected $signature = 'stock:alert
        {--source=all : all|erp|mes}
        {--json : 只输出 JSON，便于脚本消费}';

    protected $description = '扫描 ERP/MES 库存，输出低于安全库存与断货物料清单';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        $rows = [];

        try {
            if (in_array($source, ['all', 'erp'], true)) {
                $rows = array_merge($rows, $this->scanErp());
            }
            if (in_array($source, ['all', 'mes'], true)) {
                $rows = array_merge($rows, $this->scanMes());
            }
        } catch (Throwable $e) {
            $this->error('库存扫描失败：' . $e->getMessage());
            Log::error('[stock:alert] 扫描失败', ['error' => $e->getMessage()]);

            return self::FAILURE;
        }

        $report = [
            'generated_at' => now()->toDateTimeString(),
            'source' => $source,
            'total' => count($rows),
            'shortage' => count(array_filter($rows, fn ($r) => $r['level'] === 'shortage')),
            'below_safety' => count(array_filter($rows, fn ($r) => $r['level'] === 'below_safety')),
            'over_stock' => count(array_filter($rows, fn ($r) => $r['level'] === 'over_stock')),
            'items' => $rows,
        ];

        $dir = storage_path('app/alerts');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = $dir . '/stock-alert-' . now()->format('Ymd-His') . '.json';
        @file_put_contents($file, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        @file_put_contents($dir . '/stock-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        Log::info('[stock:alert] 库存报警扫描完成', [
            'total' => $report['total'],
            'shortage' => $report['shortage'],
            'below_safety' => $report['below_safety'],
            'over_stock' => $report['over_stock'],
            'file' => $file,
        ]);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '库存报警：共 %d 项（断货 %d、低于安全库存 %d、超储 %d）',
            $report['total'], $report['shortage'], $report['below_safety'], $report['over_stock']
        ));

        if ($rows) {
            $this->table(
                ['来源', '物料编码', '物料名称', '仓库', '现有库存', '阈值', '状态'],
                array_map(fn ($r) => [
                    strtoupper($r['source']),
                    $r['code'],
                    $r['name'],
                    $r['warehouse'] ?? '-',
                    number_format($r['on_hand'], 3),
                    number_format($r['threshold'], 3),
                    match ($r['level']) {
                        'shortage' => '断货',
                        'below_safety' => '低于安全库存',
                        default => '超储',
                    },
                ], array_slice($rows, 0, 30))
            );
        } else {
            $this->line('全部物料库存正常。');
        }

        $this->line('报告：' . $file);

        return self::SUCCESS;
    }

    /** ERP：按仓库维度的安全库存（safe_stocks）比对可用库存 */
    private function scanErp(): array
    {
        $safeStocks = DB::connection('erp')->table('safe_stocks as s')
            ->leftJoin('materials as m', 'm.id', '=', 's.material_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->select('s.material_id', 's.warehouse_id', 's.min_qty', 's.max_qty', 'm.material_code', 'm.name', 'w.name as warehouse_name')
            ->get();

        if ($safeStocks->isEmpty()) {
            return [];
        }

        $rows = [];

        foreach ($safeStocks as $row) {
            $query = DB::connection('erp')->table('inventory_stock')
                ->where('material_id', $row->material_id)
                ->where('status', 'available');

            if ($row->warehouse_id) {
                $query->where('warehouse_id', $row->warehouse_id);
            }

            $onHand = (float) $query->selectRaw('COALESCE(SUM(qty - COALESCE(reserved_qty,0)),0) as q')->value('q');
            $min = (float) $row->min_qty;
            $max = (float) $row->max_qty;

            $level = null;
            if ($min > 0 && $onHand <= 0) {
                $level = 'shortage';
            } elseif ($min > 0 && $onHand < $min) {
                $level = 'below_safety';
            } elseif ($max > 0 && $onHand > $max) {
                $level = 'over_stock';
            }

            if (! $level) {
                continue;
            }

            $rows[] = [
                'source' => 'erp',
                'code' => $row->material_code ?? ('MAT-' . $row->material_id),
                'name' => $row->name ?? '-',
                'warehouse' => $row->warehouse_name,
                'on_hand' => round($onHand, 3),
                'threshold' => round($level === 'over_stock' ? $max : $min, 3),
                'level' => $level,
            ];
        }

        return $rows;
    }

    /** MES：物料主数据自带 safety_stock 与 stock_qty，直接比对 */
    private function scanMes(): array
    {
        $materials = DB::connection('mes')->table('materials')
            ->where('safety_stock', '>', 0)
            ->whereColumn('stock_qty', '<', 'safety_stock')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['code', 'name', 'stock_qty', 'safety_stock']);

        return $materials->map(fn ($m) => [
            'source' => 'mes',
            'code' => $m->code,
            'name' => $m->name,
            'warehouse' => 'MES 主仓',
            'on_hand' => round((float) $m->stock_qty, 3),
            'threshold' => round((float) $m->safety_stock, 3),
            'level' => (float) $m->stock_qty <= 0 ? 'shortage' : 'below_safety',
        ])->all();
    }
}