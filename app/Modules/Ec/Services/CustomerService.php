<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services;

use Illuminate\Support\Facades\DB;

/**
 * 客户档案与分组规则：建档默认统计值、资料更新、分组建档。
 * 唯一性与存在性校验留在控制器。
 */
class CustomerService
{
    public function db()
    {
        return DB::connection('ec');
    }

    /**
     * 建档客户，统计字段初始为零，返回客户 id。
     */
    public function createCustomer(array $data, int $tenantId): int
    {
        $id = $this->db()->table('customers')->insertGetId($data + [
            'tenant_id' => $tenantId,
            'total_orders' => 0, 'total_amount' => 0, 'last_order_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('customer.create', $data['nickname'], ['group_id' => $data['group_id'] ?? null]);

        return $id;
    }

    /**
     * 更新客户资料。
     */
    public function updateCustomer(object $customer, array $data): void
    {
        $this->db()->table('customers')->where('id', $customer->id)->update($data + ['updated_at' => now()]);
        EcAuditLogger::log('customer.update', $customer->nickname, ['group_id' => $data['group_id'] ?? null]);
    }

    /**
     * 建档客户分组。
     */
    public function createGroup(array $data): void
    {
        $this->db()->table('customer_groups')->insert($data + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EcAuditLogger::log('customer_group.create', $data['code'], ['name' => $data['name']]);
    }
}
