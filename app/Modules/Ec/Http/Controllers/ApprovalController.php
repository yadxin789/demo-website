<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Enums\ApprovalStatus;
use App\Modules\Ec\Models\ApprovalFlow;
use App\Modules\Ec\Models\ApprovalInstance;
use App\Modules\Ec\Services\ApprovalService;
use App\Modules\Ec\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(): View
    {
        $instances = ApprovalInstance::orderBy('id', 'desc')->paginate(10);
        $flows = ApprovalFlow::orderBy('id')->get();
        $pendingCount = ApprovalInstance::whereIn('status', ['submitted', 'processing'])->count();

        return view('ec::approval.index', compact('instances', 'flows', 'pendingCount'));
    }

    public function flowStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('approval_flows')->where('code', $value)->exists()) {
                    $fail('流程编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'business_type' => ['required', 'string', 'max:40'],
            'node_names' => ['required', 'string', 'max:255'],
            'remark' => ['nullable', 'string'],
        ]);
        app(ApprovalService::class)->createFlow($data);

        return redirect()->route('ec.approval.index')->with('status', '审批流程已定义');
    }

    public function instanceStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_type' => ['required', 'string', 'max:40'],
            'business_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:180'],
            'initiator_id' => ['nullable', 'integer'],
        ]);
        app(ApprovalService::class)->createInstance($data, auth('ec')->id());

        return redirect()->route('ec.approval.index')->with('status', '审批实例已提交，等待处理');
    }

    public function decide(Request $request, int $id, string $decision): RedirectResponse
    {
        $instance = TenantContext::scopeQuery(
            $this->db()->table('approval_instances'), 'approval_instances'
        )->where('id', $id)->firstOrFail();
        if (ApprovalStatus::isClosed($instance->status)) {
            return back()->with('error', '该审批已结束，不可再操作');
        }

        app(ApprovalService::class)->decide($instance, $decision, $request->input('comment'), auth('ec')->id());

        return redirect()->route('ec.approval.index')->with('status', $decision === 'approved' ? '审批已通过' : '审批已驳回');
    }
}
