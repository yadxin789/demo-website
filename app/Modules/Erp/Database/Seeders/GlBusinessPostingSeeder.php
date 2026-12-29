<?php

namespace App\Modules\Erp\Database\Seeders;

use App\Modules\Erp\Models\Finance\CustomerInvoice;
use App\Modules\Erp\Models\Finance\Payment;
use App\Modules\Erp\Models\Finance\SupplierBill;
use App\Modules\Erp\Models\Purchasing\GoodsReceipt;
use App\Modules\Erp\Models\Sales\Shipment;
use App\Modules\Erp\Models\Sales\ShipmentLine;
use App\Modules\Erp\Services\GlPostingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 财务闭环演示数据：把已存在的业务单据批量补生成总账凭证。
 *
 * 自动记账是在业务动作发生时触发的；本 Seeder 负责把"功能上线前就存在"的历史单据补齐，
 * 让演示库一进来就是"业务单据 ⇄ 总账凭证"一一对应的状态。
 *
 * 两个附加职责：
 *  1) 历史出货单没有明细（shipment_lines 是本轮新增的表），按销售订单行的累计结转成本回填，
 *     使"销售出库 → 结转成本"对历史单同样成立；一单多出货的订单无法精确拆分，跳过不回填（凭证中心会显示原因）。
 *  2) 幂等：GlPostingService 以 (source_type, source_id) 判重，重复执行不会重复入账。
 */
class GlBusinessPostingSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(GlPostingService::class);

        $backfilled = $this->backfillShipmentLines();

        $types = [
            GlPostingService::TYPE_CUSTOMER_INVOICE => CustomerInvoice::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_CUSTOMER_INVOICE])->orderBy('id')->pluck('id'),
            GlPostingService::TYPE_SUPPLIER_BILL => SupplierBill::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SUPPLIER_BILL])->orderBy('id')->pluck('id'),
            GlPostingService::TYPE_PAYMENT => Payment::query()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_PAYMENT])->orderBy('id')->pluck('id'),
            GlPostingService::TYPE_GOODS_RECEIPT => GoodsReceipt::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_GOODS_RECEIPT])->orderBy('id')->pluck('id'),
            GlPostingService::TYPE_SHIPMENT => Shipment::query()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SHIPMENT])->orderBy('id')->pluck('id'),
        ];

        $summary = ['回填出货明细 ' . $backfilled . ' 张'];
        foreach ($types as $type => $ids) {
            $counts = $this->postAll($service, $type, $ids);
            $summary[] = sprintf('%s 新生成 %d / 跳过 %d', GlPostingService::TYPES[$type], $counts['posted'], $counts['skipped']);
        }

        $this->command?->info('业务凭证补齐：' . implode('；', $summary));
    }

    /**
     * 历史出货单按订单行累计结转成本回填明细（仅当该订单只有一张出货单时，避免重复计价）。
     */
    private function backfillShipmentLines(): int
    {
        $count = 0;

        $shipments = Shipment::query()
            ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SHIPMENT])
            ->orderBy('id')->get();

        foreach ($shipments as $shipment) {
            if (ShipmentLine::where('shipment_id', $shipment->id)->exists()) {
                continue;
            }

            $sameOrder = Shipment::where('sales_order_id', $shipment->sales_order_id)->count();
            if ($sameOrder !== 1) {
                continue;   // 一单多出货：无法精确拆分到单张出货单
            }

            $orderLines = DB::connection('erp')->table('sales_order_lines')
                ->where('order_id', $shipment->sales_order_id)->get();

            $rows = [];
            foreach ($orderLines as $line) {
                $cost = round((float) $line->std_cost_amount, 2);
                $qty = (float) $line->shipped_qty;
                if ($cost <= 0 || $qty <= 0) {
                    continue;
                }
                $rows[] = [
                    'shipment_id' => $shipment->id,
                    'order_line_id' => $line->id,
                    'material_id' => $line->material_id,
                    'qty' => $qty,
                    'unit_cost' => round($cost / $qty, 4),
                    'cost_amount' => $cost,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if ($rows) {
                DB::connection('erp')->table('shipment_lines')->insert($rows);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, int|string>  $ids
     * @return array{posted:int, skipped:int}
     */
    private function postAll(GlPostingService $service, string $type, $ids): array
    {
        $posted = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            if ($service->isPosted($type, (int) $id)) {
                $skipped++;

                continue;
            }

            if ($service->tryPost($type, (int) $id)) {
                $posted++;
            } else {
                $skipped++;
            }
        }

        return ['posted' => $posted, 'skipped' => $skipped];
    }
}