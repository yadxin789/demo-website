<?php

namespace App\Modules\Shop\Services\System;

use App\Modules\Shop\Models\AutomationRun;
use App\Modules\Shop\Models\PosSavedOrder;
use App\Modules\Shop\Models\UserSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 垃圾数据清理：统计并清理可安全删除的历史残留数据。
 * 仅清理过期会话、过期挂单、陈旧自动化记录与失败队列任务，不触碰业务单据与账务数据。
 */
class PurgeService
{
    private const SESSION_RETENTION_DAYS = 90;

    private const AUTOMATION_RETENTION_DAYS = 90;

    private const FAILED_JOB_RETENTION_DAYS = 7;

    /**
     * 可清理分类及当前数量。
     *
     * @return array<int, array{key: string, label: string, description: string, count: int}>
     */
    public function categories(): array
    {
        return [
            [
                'key' => 'expired_sessions',
                'label' => '过期登录会话',
                'description' => '已退出且超过 90 天的历史登录记录',
                'count' => $this->expiredSessionsQuery()->count(),
            ],
            [
                'key' => 'stale_saved_orders',
                'label' => '过期挂单',
                'description' => '收银台已过有效期、尚未取出的挂单',
                'count' => $this->staleSavedOrdersQuery()->count(),
            ],
            [
                'key' => 'old_automation_runs',
                'label' => '陈旧自动化记录',
                'description' => '超过 90 天的调度 / 队列自动化运行记录',
                'count' => $this->oldAutomationRunsQuery()->count(),
            ],
            [
                'key' => 'failed_jobs',
                'label' => '失败队列任务',
                'description' => '超过 7 天的失败任务记录',
                'count' => $this->oldFailedJobsQuery()->count(),
            ],
        ];
    }

    /**
     * 执行清理，返回各分类删除条数与合计。
     *
     * @return array<string, int>
     */
    public function purge(): array
    {
        $deleted = [
            'expired_sessions' => (int) $this->expiredSessionsQuery()->delete(),
            'stale_saved_orders' => (int) $this->staleSavedOrdersQuery()->delete(),
            'old_automation_runs' => (int) $this->oldAutomationRunsQuery()->delete(),
            'failed_jobs' => (int) $this->oldFailedJobsQuery()->delete(),
        ];

        $deleted['total'] = array_sum($deleted);

        return $deleted;
    }

    private function expiredSessionsQuery()
    {
        return UserSession::whereNotNull('logout_at')
            ->where('logout_at', '<', Carbon::today()->subDays(self::SESSION_RETENTION_DAYS));
    }

    private function staleSavedOrdersQuery()
    {
        return PosSavedOrder::where('expired_at', '<', now());
    }

    private function oldAutomationRunsQuery()
    {
        return AutomationRun::whereNotNull('finished_at')
            ->where('finished_at', '<', Carbon::today()->subDays(self::AUTOMATION_RETENTION_DAYS));
    }

    private function oldFailedJobsQuery()
    {
        return DB::table('failed_jobs')->where('failed_at', '<', Carbon::now()->subDays(self::FAILED_JOB_RETENTION_DAYS));
    }
}
