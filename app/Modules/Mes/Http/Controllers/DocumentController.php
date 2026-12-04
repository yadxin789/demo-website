<?php

declare(strict_types=1);

namespace App\Modules\Mes\Http\Controllers;

use App\Modules\Mes\Models\DocumentSignature;
use App\Modules\Mes\Models\DocumentVersion;
use App\Modules\Mes\Models\SopDocument;
use App\Modules\Mes\Models\User;
use App\Modules\Mes\Services\DocumentControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 文档受控与电子签名（MES P2-04）。
 *
 * 受控总览、单文档版本时间线与签名台账；所有状态变更都走电子签名并写入审计。
 */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentControlService $service)
    {
    }

    public function index(Request $request): View
    {
        $keyword = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $data = $this->service->overview($keyword !== '' ? $keyword : null, $status !== '' ? $status : null);

        return view('mes::documents.index', [
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'keyword' => $keyword,
            'status' => $status,
        ]);
    }

    public function show(SopDocument $sop): View
    {
        return view('mes::documents.show', $this->service->detail($sop));
    }

    public function signatures(Request $request): View
    {
        $action = (string) $request->query('action', '');

        return view('mes::documents.signatures', [
            'rows' => $this->service->signatures($action, 100),
            'action' => $action,
        ]);
    }

    /** 新建草稿版本；未受控的 SOP 首次调用即「纳入受控」 */
    public function storeVersion(Request $request, SopDocument $sop): RedirectResponse
    {
        $data = $request->validate([
            'version_no' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]+\/\d+$/'],
            'title' => ['required', 'string', 'max:120'],
            'content' => ['nullable', 'string', 'max:2000'],
            'change_note' => ['nullable', 'string', 'max:200'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ], [], [
            'version_no' => '版本号', 'title' => '标题', 'content' => '正文要点', 'file' => '附件',
        ]);

        /** @var User $user */
        $user = auth('mes')->user();

        $payload = $data;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $payload['file_path'] = $file->store('sop', 'local');
            $payload['file_name'] = $file->getClientOriginalName();
        }

        $version = $this->service->createDraft($sop, $payload, $user);

        return redirect()->route('mes.documents.show', $sop)
            ->with('status', "已创建版本 {$version->version_no}，请提交审批。");
    }

    public function submit(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string']], [], ['password' => '登录密码']);

        $this->service->submit($version, $this->user(), $data['password']);

        return redirect()->route('mes.documents.show', $version->sop_document_id)
            ->with('status', "版本 {$version->version_no} 已提交审批，等待审核人签名。");
    }

    public function approve(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'meaning' => ['required', 'string', 'max:200'],
            'effective_on' => ['nullable', 'date'],
        ], [], ['password' => '登录密码', 'meaning' => '签名含义', 'effective_on' => '生效日期']);

        $this->service->approve($version, $this->user(), $data['password'], $data['meaning'], $data['effective_on'] ?? null);

        return redirect()->route('mes.documents.show', $version->sop_document_id)
            ->with('status', "版本 {$version->version_no} 已批准生效。");
    }

    public function reject(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'meaning' => ['required', 'string', 'max:200'],
        ], [], ['password' => '登录密码', 'meaning' => '驳回意见']);

        $this->service->reject($version, $this->user(), $data['password'], $data['meaning']);

        return redirect()->route('mes.documents.show', $version->sop_document_id)
            ->with('status', "版本 {$version->version_no} 已驳回。");
    }

    public function obsolete(Request $request, SopDocument $sop): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'meaning' => ['required', 'string', 'max:200'],
        ], [], ['password' => '登录密码', 'meaning' => '作废原因']);

        $this->service->obsolete($sop, $this->user(), $data['password'], $data['meaning']);

        return redirect()->route('mes.documents.show', $sop)
            ->with('status', '文档已作废，现场查询不再显示为有效版本。');
    }

    public function acknowledge(Request $request, DocumentVersion $version): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string']], [], ['password' => '登录密码']);

        $this->service->acknowledge($version, $this->user(), $data['password']);

        return redirect()->route('mes.documents.show', $version->sop_document_id)
            ->with('status', '阅读确认已签名。');
    }

    /** 下载该版本附件；无附件时导出正文 txt */
    public function download(DocumentVersion $version): StreamedResponse
    {
        if ($version->file_path && Storage::disk('local')->exists($version->file_path)) {
            return Storage::disk('local')->download($version->file_path, $version->file_name ?: basename($version->file_path));
        }

        $code = (string) ($version->sop?->code ?? 'SOP');
        $body = "SOP 编号：{$code}\n标题：{$version->title}\n版本：{$version->version_no}\n"
            . '版本状态：' . $version->statusLabel() . "\n"
            . '生效日期：' . ($version->effective_on?->toDateString() ?? '—') . "\n\n" . ($version->content ?? '');

        $fileBase = str_replace(['/', '\\'], '-', "{$code}-{$version->version_no}");

        return response()->streamDownload(function () use ($body) {
            echo $body;
        }, "{$fileBase}.txt", ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth('mes')->user();

        return $user;
    }
}
