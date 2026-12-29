<?php

declare(strict_types=1);

namespace App\Modules\Erp\Http\Controllers;

use App\Modules\Erp\Models\Finance\CustomerInvoice;
use App\Modules\Erp\Models\Finance\Payment;
use App\Modules\Erp\Models\Finance\SupplierBill;
use App\Modules\Erp\Models\Purchasing\GoodsReceipt;
use App\Modules\Erp\Models\Sales\Shipment;
use App\Modules\Erp\Services\GlPostingService;
use Illuminate\Http\Request;

/**
 * 业务凭证中心：业务单据 ⇄ 总账凭证的对照与补生成。
 *
 * 为什么要这一页：自动记账挂在业务动作上（开票/账单/收付款执行/质检入库/出库），
 * 但历史单据、失败重试、审批后才计应收等场景需要"看得见、补得上"的入口，
 * 否则财务闭环只是黑盒。本页把五类单据与凭证号一一列出，支持单条与一键补齐。
 */
class GlBusinessPostingController extends Controller
{
    public function __construct(protected GlPostingService $glPosting)
    {
    }

    public function index(Request $request)
    {
        $limit = 50;
        $groups = [];

        $documents = [
            GlPostingService::TYPE_CUSTOMER_INVOICE => CustomerInvoice::withoutGlobalScopes()
                ->with('customer')
                ->whereIn('status', array_merge(GlPostingService::POSTABLE[GlPostingService::TYPE_CUSTOMER_INVOICE], ['pending_approval']))
                ->orderByDesc('id')->limit($limit)->get(),
            GlPostingService::TYPE_SUPPLIER_BILL => SupplierBill::withoutGlobalScopes()
                ->with('supplier')
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SUPPLIER_BILL])
                ->orderByDesc('id')->limit($limit)->get(),
            GlPostingService::TYPE_PAYMENT => Payment::with(['customer', 'supplier'])
                ->orderByDesc('id')->limit($limit)->get(),
            GlPostingService::TYPE_GOODS_RECEIPT => GoodsReceipt::withoutGlobalScopes()
                ->with(['supplier'])
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_GOODS_RECEIPT])
                ->orderByDesc('id')->limit($limit)->get(),
            GlPostingService::TYPE_SHIPMENT => Shipment::with(['customer', 'lines'])
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SHIPMENT])
                ->orderByDesc('id')->limit($limit)->get(),
        ];

        foreach ($documents as $type => $rows) {
            $groups[$type] = [
                'label' => GlPostingService::TYPES[$type],
                'rows' => $rows->map(fn ($doc) => $this->glPosting->describe($type, $doc))->all(),
            ];
        }

        $stats = ['total' => 0, 'posted' => 0, 'pending' => 0];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $stats['total']++;
                $row['voucher'] ? $stats['posted']++ : $stats['pending']++;
            }
        }

        return view('erp::finance.gl.business-documents', compact('groups', 'stats'));
    }

    public function post(string $type, int $id)
    {
        if (! isset(GlPostingService::TYPES[$type])) {
            abort(404);
        }

        try {
            $voucher = $this->glPosting->post($type, $id);

            return back()->with('success', sprintf('已生成凭证 %s（%s #%d）。', $voucher->voucher_no, GlPostingService::TYPES[$type], $id));
        } catch (\DomainException $e) {
            return back()->with('error', '生成失败：' . $e->getMessage());
        }
    }

    public function postAll()
    {
        $created = 0;
        $failed = 0;

        $targets = [
            GlPostingService::TYPE_CUSTOMER_INVOICE => CustomerInvoice::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_CUSTOMER_INVOICE])->pluck('id'),
            GlPostingService::TYPE_SUPPLIER_BILL => SupplierBill::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SUPPLIER_BILL])->pluck('id'),
            GlPostingService::TYPE_PAYMENT => Payment::whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_PAYMENT])->pluck('id'),
            GlPostingService::TYPE_GOODS_RECEIPT => GoodsReceipt::withoutGlobalScopes()
                ->whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_GOODS_RECEIPT])->pluck('id'),
            GlPostingService::TYPE_SHIPMENT => Shipment::whereIn('status', GlPostingService::POSTABLE[GlPostingService::TYPE_SHIPMENT])->pluck('id'),
        ];

        foreach ($targets as $type => $ids) {
            foreach ($ids as $id) {
                if ($this->glPosting->isPosted($type, (int) $id)) {
                    continue;
                }
                $this->glPosting->tryPost($type, (int) $id) ? $created++ : $failed++;
            }
        }

        return back()->with('success', sprintf('批量补齐完成：新生成 %d 张凭证，%d 张因状态或金额原因跳过。', $created, $failed));
    }
}