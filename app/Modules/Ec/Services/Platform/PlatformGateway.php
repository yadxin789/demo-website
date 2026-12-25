<?php

declare(strict_types=1);

namespace App\Modules\Ec\Services\Platform;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 平台调用统一门面：业务代码只经此调用适配器，不直接持有适配器实例。
 *
 * 每次调用记录 `platform_api_logs`；本地模拟实现同样留痕，便于演示对接链路。
 */
class PlatformGateway
{
    public function __construct(private readonly AdapterFactory $factory)
    {
    }

    /**
     * 调用适配器方法并写调用日志。
     *
     * @param  array<string, mixed>  $context  platform_id / shop_id / direction
     * @return array{ok: bool, data: mixed, error?: string}
     */
    public function call(string $adapter, string $method, array $params = [], array $context = []): array
    {
        $started = microtime(true);
        $operator = auth('ec')->user()?->id;

        try {
            $instance = $this->factory->make($adapter);
            $result = $instance->{$method}(...array_values($params));

            $this->writeLog([
                'platform_id' => $context['platform_id'] ?? null,
                'shop_id' => $context['shop_id'] ?? null,
                'direction' => $context['direction'] ?? 'pull',
                'adapter' => $adapter,
                'method' => $method,
                'endpoint' => $context['endpoint'] ?? null,
                'request_summary' => json_encode($params, JSON_UNESCAPED_UNICODE),
                'response_summary' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'status' => 'success',
                'http_code' => 200,
                'duration_ms' => $this->elapsed($started),
                'error_message' => null,
                'operator_id' => $operator,
            ]);

            return ['ok' => true, 'data' => $result];
        } catch (Throwable $e) {
            $this->writeLog([
                'platform_id' => $context['platform_id'] ?? null,
                'shop_id' => $context['shop_id'] ?? null,
                'direction' => $context['direction'] ?? 'pull',
                'adapter' => $adapter,
                'method' => $method,
                'endpoint' => $context['endpoint'] ?? null,
                'request_summary' => json_encode($params, JSON_UNESCAPED_UNICODE),
                'response_summary' => null,
                'status' => 'failed',
                'http_code' => null,
                'duration_ms' => $this->elapsed($started),
                'error_message' => $e->getMessage(),
                'operator_id' => $operator,
            ]);

            return ['ok' => false, 'data' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * 写同步任务明细。
     *
     * @param  array<string, mixed>  $context
     */
    public function logSyncTask(string $taskType, string $status, int $records = 0, string $message = '', array $context = []): void
    {
        DB::connection('ec')->table('sync_task_logs')->insert([
            'task_type' => $taskType,
            'platform_id' => $context['platform_id'] ?? null,
            'shop_id' => $context['shop_id'] ?? null,
            'direction' => $context['direction'] ?? 'pull',
            'records_count' => $records,
            'status' => $status,
            'message' => $message,
            'duration_ms' => $context['duration_ms'] ?? null,
            'started_at' => now(),
            'finished_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 平台状态 → EC 标准状态（按映射表，缺失时回退原值）。
     */
    public function mapStatus(string $platformCode, string $domain, string $platformStatus): string
    {
        $mapped = DB::connection('ec')->table('platform_status_mappings')
            ->where('platform_code', $platformCode)
            ->where('domain', $domain)
            ->where('platform_status', $platformStatus)
            ->value('ec_status');

        return $mapped ?: $platformStatus;
    }

    private function writeLog(array $row): void
    {
        DB::connection('ec')->table('platform_api_logs')->insert($row);
    }

    private function elapsed(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
