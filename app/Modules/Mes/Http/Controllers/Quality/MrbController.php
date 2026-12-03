<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers\Quality;

use App\Modules\Mes\Http\Controllers\Controller;
use App\Modules\Mes\Models\MrbReview;
use App\Modules\Mes\Models\Quarantine;
use App\Modules\Mes\Services\QuarantineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * MRB 评审（P0-02）。
 *
 * 开评审：指定主持人与评审成员、会议时间，隔离单变「评审中」；
 * 落结论：返工 / 让步接收 / 报废 / 合格放行，回写隔离单与不良记录，返工自动建返工工单。
 */
class MrbController extends Controller
{
    public function __construct(private readonly QuarantineService $quarantines)
    {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        $reviews = MrbReview::query()
            ->with([
                'quarantine:id,quarantine_no,lot_no,qty,status,work_order_id,defect_code',
                'quarantine.workOrder:id,order_no,product_material_id',
                'chair:id,name',
                'decider:id,name',
            ])
            ->when($status !== '', fn ($b) => $b->where('status', $status))
            ->orderByRaw("case status when 'draft' then 0 else 1 end")
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stat = [
            'draft' => MrbReview::query()->where('status', 'draft')->count(),
            'concluded' => MrbReview::query()->where('status', 'concluded')->count(),
            'rework' => MrbReview::query()->where('conclusion', 'rework')->count(),
            'scrap' => MrbReview::query()->where('conclusion', 'scrap')->count(),
            'concession' => MrbReview::query()->where('conclusion', 'concession')->count(),
        ];

        return view('mes::quality.mrb.index', [
            'reviews' => $reviews,
            'status' => $status,
            'stat' => $stat,
            'conclusions' => MrbReview::CONCLUSIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quarantine_id' => ['required', 'integer', 'exists:mes.quarantines,id'],
            'chair_id' => ['nullable', 'integer', 'exists:mes.users,id'],
            'member_ids' => ['nullable', 'array', 'max:12'],
            'member_ids.*' => ['integer', 'exists:mes.users,id'],
            'meeting_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [], [
            'quarantine_id' => '隔离单',
            'chair_id' => '主持人',
            'meeting_at' => '评审时间',
        ]);

        $quarantine = Quarantine::query()->findOrFail($data['quarantine_id']);

        if ($quarantine->isFinal()) {
            return redirect()->route('mes.quality.quarantines.show', $quarantine)
                ->with('error', '这张隔离单已经处置完了，不用再评审。');
        }

        $review = $this->quarantines->openReview(
            $quarantine,
            isset($data['chair_id']) ? (int) $data['chair_id'] : null,
            (array) ($data['member_ids'] ?? []),
            $data['meeting_at'] ?? null,
            $data['note'] ?? null,
            auth('mes')->id(),
        );

        return redirect()->route('mes.quality.quarantines.show', $quarantine)
            ->with('status', "已开 MRB 评审 {$review->review_no}，隔离单进入「评审中」。");
    }

    public function conclude(Request $request, MrbReview $review): RedirectResponse
    {
        $data = $request->validate([
            'conclusion' => ['required', 'in:rework,concession,scrap,release'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [], [
            'conclusion' => '处置结论',
            'note' => '结论说明',
        ]);

        $res = $this->quarantines->conclude($review, $data['conclusion'], $data['note'] ?? null, auth('mes')->id());

        if (! $res['ok']) {
            return redirect()->route('mes.quality.quarantines.show', $review->quarantine)
                ->with('error', $res['message']);
        }

        $target = $res['rework_order']
            ? route('mes.work-orders.show', $res['rework_order'])
            : route('mes.quality.quarantines.show', $review->quarantine);

        return redirect($target)->with('status', $res['message']);
    }
}
