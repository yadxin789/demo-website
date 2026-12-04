<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\SpcAlarm;
use App\Modules\Mes\Services\SpcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SPC 统计过程控制（P0-03）。
 *
 * 一个页面回答三个问题：过程稳不稳（X̄-R 控制图与判异规则）、
 * 能力够不够（Cp/Cpk/Ppk）、不良集中在哪（柏拉图）。
 * 超限告警由检验提交时自动落库，这里只做确认。
 */
class SpcController extends Controller
{
    public function __construct(private readonly SpcService $spc)
    {
    }

    public function index(Request $request): View
    {
        $metrics = $this->spc->metrics();
        $metric = $this->spc->resolveMetric((string) $request->query('metric', ''));

        $days = max(1, min(365, (int) $request->query('days', 30)));
        $subgroup = max(2, min(10, (int) $request->query('subgroup', 5)));

        return view('mes::quality.spc.index', [
            'metrics' => $metrics,
            'metric' => $metric,
            'analysis' => $metric ? $this->spc->analysis($metric, $days, $subgroup) : null,
            'pareto' => $this->spc->pareto($days),
            'alarms' => $this->spc->alarms($days),
            'days' => $days,
            'subgroup' => $subgroup,
            'canManage' => (bool) auth('mes')->user()?->can('quality.spc.manage'),
        ]);
    }

    /** 确认一条告警 */
    public function ack(SpcAlarm $alarm): RedirectResponse
    {
        if ($alarm->status === 'open') {
            $alarm->update([
                'status' => 'ack',
                'ack_by' => auth('mes')->id(),
                'ack_at' => now(),
            ]);
        }

        return back()->with('status', '告警已确认：' . $alarm->inspection_no . ' / ' . $alarm->item_name);
    }
}
