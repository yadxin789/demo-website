<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use App\Modules\Ec\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * 订单状态流转与履约规则：付款、取消、发货出库、异常标记、备注。
 * 状态合法性走 OrderStatus 枚举；库存联动委托 InventoryService；写操作整体包在事务内。
 */
class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
    ) {
    }

    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 确认收款：插入收款记录、订单置已付款、写状态日志。
     */
    public function pay(object $order, ?int $userId): void
    {
        if (! OrderStatus::canTransition($order->order_status, OrderStatus::PAID->value)) {
            abort(422, '仅待付款订单可确认付款');
        }

        $this->db()->transaction(function () use ($order, $userId) {
            $this->db()->table('order_payments')->insert([
                'order_id' => $order->id, 'channel' => '演示支付',
                'transaction_no' => 'PAY' . date('YmdHis') . random_int(100, 999),
                'amount' => $order->paid_amount, 'status' => 'paid', 'paid_at' => now(),
                'serial_no' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->db()->table('platform_orders')->where('id', $order->id)->update([
                'order_status' => 'paid', 'payment_status' => 'paid', 'paid_at' => now(), 'updated_at' => now(),
            ]);
            $this->db()->table('order_status_logs')->insert([
                'order_id' => $order->id, 'status' => 'paid', 'action_type' => 'pay', 'user_id' => $userId,
                'remark' => '收款确认', 'created_at' => now(),
            ]);
            EcAuditLogger::log('order.pay', $order->order_no, ['amount' => $order->paid_amount]);
        });
    }

    /**
     * 取消订单：释放预留、回写订单（已付款转退款中）、写日志。
     */
    public function cancel(object $order, ?int $userId): void
    {
        if (! OrderStatus::canTransition($order->order_status, OrderStatus::CANCELLED->value)) {
            abort(422, '当前订单状态不可取消');
        }

        $this->db()->transaction(function () use ($order, $userId) {
            $this->inventory->releaseReservations($order->id);
            $paid = $order->order_status === 'paid';
            $this->db()->table('platform_orders')->where('id', $order->id)->update([
                'order_status' => 'cancelled', 'payment_status' => $paid ? 'refunded' : 'unpaid',
                'updated_at' => now(),
            ]);
            $this->db()->table('order_status_logs')->insert([
                'order_id' => $order->id, 'status' => 'cancelled', 'action_type' => 'cancel', 'user_id' => $userId,
                'remark' => $paid ? '已付款订单取消，预留已释放，退款走售后流程' : '待付款订单已关闭', 'created_at' => now(),
            ]);
            EcAuditLogger::log('order.cancel', $order->order_no, ['paid' => $paid]);
        });
    }

    /**
     * 履约发货：创建出库单、逐 SKU 扣减库存与预留、写履约单与订单状态。
     *
     * @param  array{warehouse_id:int, logistics_company:string, tracking_no:string}  $data
     */
    public function ship(object $order, array $data, ?int $userId): void
    {
        if (! OrderStatus::canTransition($order->order_status, OrderStatus::SHIPPED->value)) {
            abort(422, '当前订单状态不可发货');
        }

        $items = $this->db()->table('order_items')->where('order_id', $order->id)->get();

        $this->db()->transaction(function () use ($order, $data, $userId, $items) {
            $docId = $this->inventory->createDocument('OUT', 'outbound', (int) $data['warehouse_id'], '订单发货 ' . $order->order_no, $userId);

            foreach ($items as $item) {
                if (! $item->sku_id) {
                    continue;
                }
                $qty = (int) $item->quantity;
                $this->inventory->applyOutboundLine(
                    (int) $item->sku_id,
                    (int) $data['warehouse_id'],
                    $qty,
                    $docId,
                    '订单发货 ' . $order->order_no,
                    [
                        'reduceReserved' => true,
                        'markReservedShipped' => true,
                        'order_id' => $order->id,
                        'fallbackNoBatch' => true,
                    ]
                );
            }

            $this->db()->table('fulfillment_orders')->updateOrInsert(
                ['order_id' => $order->id],
                [
                    'warehouse_id' => $data['warehouse_id'], 'status' => 'shipped',
                    'shipped_by' => $userId, 'shipped_at' => now(),
                    'logistics_company' => $data['logistics_company'], 'tracking_no' => $data['tracking_no'],
                    'remark' => '演示发货', 'updated_at' => now(),
                ]
            );
            $this->db()->table('platform_orders')->where('id', $order->id)->update([
                'order_status' => 'shipped', 'shipped_at' => now(), 'updated_at' => now(),
            ]);
            $this->db()->table('order_status_logs')->insert([
                'order_id' => $order->id, 'status' => 'shipped', 'action_type' => 'ship', 'user_id' => $userId,
                'remark' => $data['logistics_company'] . ' ' . $data['tracking_no'], 'created_at' => now(),
            ]);
            EcAuditLogger::log('order.ship', $order->order_no, [
                'tracking_no' => $data['tracking_no'], 'warehouse_id' => $data['warehouse_id'],
            ]);
        });
    }

    /**
     * 切换异常标记，返回新标记。
     */
    public function toggleException(object $order): bool
    {
        $flag = ! (bool) $order->exception_flag;
        $this->db()->table('platform_orders')->where('id', $order->id)->update([
            'exception_flag' => $flag, 'updated_at' => now(),
        ]);
        EcAuditLogger::log('order.exception', $order->order_no, ['flag' => $flag]);

        return $flag;
    }

    public function addNote(int $orderId, string $note, ?int $userId): void
    {
        $this->db()->table('order_status_logs')->insert([
            'order_id' => $orderId, 'status' => 'note', 'action_type' => 'note', 'user_id' => $userId,
            'remark' => $note, 'created_at' => now(),
        ]);
        EcAuditLogger::log('order.note', (string) $orderId, ['note' => $note]);
    }
}
