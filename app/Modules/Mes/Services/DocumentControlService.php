<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\AuditLog;
use App\Modules\Mes\Models\DocumentSignature;
use App\Modules\Mes\Models\DocumentVersion;
use App\Modules\Mes\Models\SopDocument;
use App\Modules\Mes\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * 文档受控与电子签名（MES P2-04）。
 *
 * 口径：
 * - 一个 SOP 可有多条版本记录，同一时刻最多一条生效版本；改版必须新建版本；
 * - 版本状态：draft 草稿 → pending 待审批 → effective 生效；驳回回 rejected 可再提交；
 *   旧生效版本被新版本替代后自动转 obsolete，并留系统签名；
 * - 电子签名只增不删，记录签名人、角色、含义声明、密码校验、IP/UA 与内容指纹；
 * - 批准 / 驳回 / 作废必须重新输入登录密码，且批准人不能是提交人（职责分离）；
 * - 内容指纹 = sha256(标题 + 正文 + 附件 sha256)；附件被替换后页面提示指纹不一致。
 *
 * 这里同样不建快照表：版本记录本身就是受控对象，正文与附件路径直接落库，
 * 审批动作只改状态并追加签名，任何历史状态都能从签名流水复原。
 */
class DocumentControlService
{
    public const STATUS_LABELS = DocumentVersion::STATUS;

    /** 受控总览：文档行 + KPI */
    public function overview(?string $keyword = null, ?string $status = null): array
    {
        $query = SopDocument::query()
            ->with([
                'operation:id,routing_id,op_no,op_name,work_center_id',
                'operation.routing:id,code,product_id',
                'operation.routing.product:id,code,name',
                'versions' => fn ($q) => $q->orderByDesc('seq'),
            ]);

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('code', 'like', "%{$keyword}%")
                    ->orWhere('title', 'like', "%{$keyword}%");
            });
        }

        $rows = $query->orderBy('code')->get()->map(function (SopDocument $sop) {
            $versions = $sop->versions;
            $current = $versions->firstWhere('status', 'effective');
            $open = $versions->firstWhere('status', 'pending')
                ?? $versions->first(fn (DocumentVersion $v) => in_array($v->status, ['draft', 'rejected'], true));
            $latest = $versions->first();

            return [
                'id' => $sop->id,
                'code' => $sop->code,
                'title' => $sop->title,
                'operation' => $sop->operation?->op_name,
                'product' => $sop->operation?->routing?->product?->name,
                'version_count' => $versions->count(),
                'current' => $current ? [
                    'version_no' => $current->version_no,
                    'effective_on' => $current->effective_on?->toDateString(),
                    'decided_by' => $current->decided_by,
                    'decided_at' => $current->decided_at?->format('Y-m-d H:i'),
                    'signed' => $current->signatures()->where('action', 'approve')->exists(),
                ] : null,
                'open' => $open ? [
                    'id' => $open->id,
                    'version_no' => $open->version_no,
                    'status' => $open->status,
                    'status_label' => $open->statusLabel(),
                    'change_note' => $open->change_note,
                    'submitted_at' => $open->submitted_at?->format('Y-m-d H:i'),
                    'created_by' => $open->created_by,
                ] : null,
                'latest' => $latest ? [
                    'version_no' => $latest->version_no,
                    'status' => $latest->status,
                    'status_label' => $latest->statusLabel(),
                ] : null,
                'controlled' => $versions->count() > 0,
                'control_status' => $this->controlStatus($versions),
            ];
        });

        if ($status !== null && $status !== '') {
            $rows = $rows->filter(fn (array $row) => $row['control_status'] === $status)->values();
        }

        return [
            'rows' => $rows->all(),
            'summary' => $this->summary($rows->all()),
        ];
    }

    /** 状态：effective / pending / draft / rejected / obsolete / uncontrolled */
    private function controlStatus($versions): string
    {
        if ($versions->isEmpty()) {
            return 'uncontrolled';
        }
        if ($versions->contains('status', 'pending')) {
            return 'pending';
        }
        if ($versions->contains(fn (DocumentVersion $v) => in_array($v->status, ['draft', 'rejected'], true))) {
            return $versions->contains('status', 'rejected') ? 'rejected' : 'draft';
        }
        if ($versions->contains('status', 'effective')) {
            return 'effective';
        }

        return 'obsolete';
    }

    /** @param array<int, array<string, mixed>> $rows */
    public function summary(array $rows): array
    {
        $total = count($rows);
        $effective = 0;
        $pending = 0;
        $draft = 0;
        $rejected = 0;
        $obsolete = 0;
        $uncontrolled = 0;

        foreach ($rows as $row) {
            match ($row['control_status']) {
                'effective' => $effective++,
                'pending' => $pending++,
                'draft' => $draft++,
                'rejected' => $rejected++,
                'obsolete' => $obsolete++,
                default => $uncontrolled++,
            };
        }

        return [
            'total' => $total,
            'effective' => $effective,
            'pending' => $pending,
            'draft' => $draft,
            'rejected' => $rejected,
            'obsolete' => $obsolete,
            'uncontrolled' => $uncontrolled,
            'signed_versions' => DocumentVersion::query()
                ->whereHas('signatures', fn ($q) => $q->where('action', 'approve'))
                ->count(),
            'signatures' => DocumentSignature::query()->count(),
            'acknowledgements' => DocumentSignature::query()->where('action', 'acknowledge')->count(),
            'coverage' => $total > 0 ? round($effective / $total * 100, 1) : 0.0,
        ];
    }

    /** 版本时间线（详情页） */
    public function detail(SopDocument $sop): array
    {
        $sop->load([
            'operation:id,routing_id,op_no,op_name,work_center_id',
            'operation.workCenter:id,code,name',
            'operation.routing:id,code,product_id',
            'operation.routing.product:id,code,name',
        ]);

        $versions = DocumentVersion::query()
            ->where('sop_document_id', $sop->id)
            ->with(['signatures'])
            ->orderByDesc('seq')
            ->get();

        $current = $versions->firstWhere('status', 'effective');
        $open = $versions->firstWhere('status', 'pending')
            ?? $versions->first(fn (DocumentVersion $v) => in_array($v->status, ['draft', 'rejected'], true));

        $baseVersion = $current?->version_no ?? $versions->first()?->version_no;

        return [
            'sop' => $sop,
            'versions' => $versions,
            'current' => $current,
            'open' => $open,
            'next_version' => $baseVersion === null ? 'A/0' : $this->nextVersionNo($baseVersion),
            'integrity' => $current ? $this->integrity($current) : null,
            'acknowledged' => $current
                ? DocumentSignature::query()
                    ->where('document_version_id', $current->id)
                    ->where('action', 'acknowledge')
                    ->where('signer_name', (string) auth('mes')->user()?->name)
                    ->exists()
                : false,
        ];
    }

    /** 签名台账 */
    public function signatures(string $action = '', int $limit = 100): array
    {
        $query = DocumentSignature::query()
            ->with(['version:id,sop_document_id,version_no', 'version.sop:id,code,title'])
            ->orderByDesc('signed_at')
            ->orderByDesc('id');

        if ($action !== '') {
            $query->where('action', $action);
        }

        return $query->limit($limit)->get()->map(fn (DocumentSignature $s) => [
            'id' => $s->id,
            'action' => $s->action,
            'action_label' => $s->actionLabel(),
            'document_code' => $s->version?->sop?->code,
            'document_title' => $s->version?->sop?->title,
            'version_no' => $s->version?->version_no,
            'signer_name' => $s->signer_name,
            'signer_role' => $s->signer_role,
            'meaning' => $s->meaning,
            'password_ok' => $s->password_ok,
            'ip' => $s->ip,
            'signed_at' => $s->signed_at?->format('Y-m-d H:i:s'),
            'content_hash' => $s->content_hash,
        ])->all();
    }

    /** 新建草稿版本（不改动现行版本） */
    public function createDraft(SopDocument $sop, array $data, User $user): DocumentVersion
    {
        $open = DocumentVersion::query()
            ->where('sop_document_id', $sop->id)
            ->whereIn('status', ['draft', 'pending'])
            ->exists();

        if ($open) {
            throw ValidationException::withMessages(['version' => '该 SOP 已有草稿或待审批版本，请先处理后再新建。']);
        }

        $current = DocumentVersion::query()
            ->where('sop_document_id', $sop->id)
            ->where('status', 'effective')
            ->first();

        $versionNo = trim((string) ($data['version_no'] ?? '')) ?: $this->nextVersionNo($current?->version_no ?? 'A/0');

        $dup = DocumentVersion::query()
            ->where('sop_document_id', $sop->id)
            ->where('version_no', $versionNo)
            ->exists();

        if ($dup) {
            throw ValidationException::withMessages(['version_no' => "版本号 {$versionNo} 已存在。"]);
        }

        $seq = (int) DocumentVersion::query()->where('sop_document_id', $sop->id)->max('seq') + 1;

        $version = DocumentVersion::query()->create([
            'sop_document_id' => $sop->id,
            'seq' => $seq,
            'version_no' => $versionNo,
            'title' => $data['title'] ?? $sop->title,
            'content' => $data['content'] ?? null,
            'file_path' => $data['file_path'] ?? null,
            'file_name' => $data['file_name'] ?? null,
            'file_hash' => isset($data['file_path']) ? $this->fileHash($data['file_path']) : null,
            'status' => 'draft',
            'change_note' => $data['change_note'] ?? null,
            'created_by' => $user->name,
            'effective_on' => null,
        ]);

        AuditLog::record(AuditLog::ACTION_DOC_VERSION, "新建受控版本：{$sop->code} {$versionNo}", [
            'sop' => $sop->code, 'version' => $versionNo, 'seq' => $seq,
        ]);

        return $version;
    }

    /** 提交审批（电子签名 submit） */
    public function submit(DocumentVersion $version, User $user, string $password): DocumentVersion
    {
        if (! in_array($version->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => '只有草稿或已驳回的版本可以提交审批。']);
        }

        $this->assertPassword($user, $password, 'submit', $version);

        $hash = $this->contentHash($version);

        DB::connection('mes')->transaction(function () use ($version, $user, $hash) {
            $version->update([
                'status' => 'pending',
                'submitted_at' => now(),
                'content_hash' => $hash,
                'file_hash' => $version->file_path ? $this->fileHash($version->file_path) : null,
            ]);

            $this->sign($version, $user, 'submit', '本人确认该版本内容完整、可提交审批', $hash);
        });

        AuditLog::record(AuditLog::ACTION_DOC_SIGN, "提交审批：{$version->sop->code} {$version->version_no}", [
            'sop' => $version->sop->code, 'version' => $version->version_no, 'action' => 'submit',
        ]);

        return $version->refresh();
    }

    /** 批准生效（电子签名 approve，需与提交人不同人） */
    public function approve(DocumentVersion $version, User $user, string $password, string $meaning, ?string $effectiveOn = null): DocumentVersion
    {
        if ($version->status !== 'pending') {
            throw ValidationException::withMessages(['status' => '只有待审批版本可以批准。']);
        }

        $submitter = $version->signatures()->where('action', 'submit')->value('signer_name');
        if ($submitter !== null && $submitter === $user->name) {
            throw ValidationException::withMessages(['signer' => '提交人不能批准自己提交的版本，请由其他审核人批准。']);
        }

        $this->assertPassword($user, $password, 'approve', $version);

        if (trim($meaning) === '') {
            throw ValidationException::withMessages(['meaning' => '批准必须填写签名含义声明。']);
        }

        $hash = $this->contentHash($version);
        $effective = $effectiveOn !== null && $effectiveOn !== '' ? $effectiveOn : now()->toDateString();

        DB::connection('mes')->transaction(function () use ($version, $user, $meaning, $hash, $effective) {
            $previous = DocumentVersion::query()
                ->where('sop_document_id', $version->sop_document_id)
                ->where('status', 'effective')
                ->whereKeyNot($version->id)
                ->get();

            foreach ($previous as $old) {
                $old->update(['status' => 'obsolete']);
                DocumentSignature::query()->create([
                    'document_version_id' => $old->id,
                    'sop_document_id' => $old->sop_document_id,
                    'action' => 'obsolete',
                    'signer_name' => '系统',
                    'signer_role' => '自动',
                    'meaning' => "被 {$version->version_no} 替代自动作废",
                    'content_hash' => $old->content_hash,
                    'password_ok' => true,
                    'ip' => null,
                    'user_agent' => 'system',
                    'signed_at' => now(),
                ]);
            }

            $version->update([
                'status' => 'effective',
                'effective_on' => $effective,
                'decided_at' => now(),
                'decided_by' => $user->name,
                'decision_note' => $meaning,
                'content_hash' => $hash,
            ]);

            // 生效版本同步回 SOP 主表，现场查询与下载始终拿当前版本
            $version->sop()->update([
                'title' => $version->title,
                'content' => $version->content,
                'version' => $version->version_no,
                'file_path' => $version->file_path,
                'file_name' => $version->file_name,
                'status' => 'active',
                'effective_on' => $effective,
            ]);

            $this->sign($version, $user, 'approve', $meaning, $hash);
        });

        AuditLog::record(AuditLog::ACTION_DOC_SIGN, "批准生效：{$version->sop->code} {$version->version_no}", [
            'sop' => $version->sop->code, 'version' => $version->version_no, 'action' => 'approve', 'meaning' => $meaning,
        ]);

        return $version->refresh();
    }

    /** 驳回（电子签名 reject） */
    public function reject(DocumentVersion $version, User $user, string $password, string $meaning): DocumentVersion
    {
        if ($version->status !== 'pending') {
            throw ValidationException::withMessages(['status' => '只有待审批版本可以驳回。']);
        }

        $this->assertPassword($user, $password, 'reject', $version);

        if (trim($meaning) === '') {
            throw ValidationException::withMessages(['meaning' => '驳回必须填写意见。']);
        }

        $hash = $this->contentHash($version);

        DB::connection('mes')->transaction(function () use ($version, $user, $meaning, $hash) {
            $version->update([
                'status' => 'rejected',
                'decided_at' => now(),
                'decided_by' => $user->name,
                'decision_note' => $meaning,
                'content_hash' => $hash,
            ]);

            $this->sign($version, $user, 'reject', $meaning, $hash);
        });

        AuditLog::record(AuditLog::ACTION_DOC_SIGN, "驳回版本：{$version->sop->code} {$version->version_no}", [
            'sop' => $version->sop->code, 'version' => $version->version_no, 'action' => 'reject', 'meaning' => $meaning,
        ]);

        return $version->refresh();
    }

    /** 作废当前生效版本（整份文档停用） */
    public function obsolete(SopDocument $sop, User $user, string $password, string $meaning): DocumentVersion
    {
        $current = DocumentVersion::query()
            ->where('sop_document_id', $sop->id)
            ->where('status', 'effective')
            ->first();

        if ($current === null) {
            throw ValidationException::withMessages(['status' => '该 SOP 没有生效版本，无需作废。']);
        }

        $this->assertPassword($user, $password, 'obsolete', $current);

        if (trim($meaning) === '') {
            throw ValidationException::withMessages(['meaning' => '作废必须填写原因。']);
        }

        DB::connection('mes')->transaction(function () use ($sop, $current, $user, $meaning) {
            $current->update(['status' => 'obsolete']);
            $sop->update(['status' => 'obsolete']);
            $this->sign($current, $user, 'obsolete', $meaning, $current->content_hash);
        });

        AuditLog::record(AuditLog::ACTION_DOC_SIGN, "作废文档：{$sop->code} {$current->version_no}", [
            'sop' => $sop->code, 'version' => $current->version_no, 'action' => 'obsolete', 'meaning' => $meaning,
        ]);

        return $current->refresh();
    }

    /** 现场阅读确认（对生效版本签名 acknowledge） */
    public function acknowledge(DocumentVersion $version, User $user, string $password): DocumentSignature
    {
        if ($version->status !== 'effective') {
            throw ValidationException::withMessages(['status' => '只有生效版本可以阅读确认。']);
        }

        $this->assertPassword($user, $password, 'acknowledge', $version);

        $exists = DocumentSignature::query()
            ->where('document_version_id', $version->id)
            ->where('action', 'acknowledge')
            ->where('signer_name', $user->name)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['signer' => '你已确认过该版本，无需重复签名。']);
        }

        $signature = $this->sign($version, $user, 'acknowledge', '本人已阅读并理解该版本作业要求', $version->content_hash);

        AuditLog::record(AuditLog::ACTION_DOC_SIGN, "阅读确认：{$version->sop->code} {$version->version_no}", [
            'sop' => $version->sop->code, 'version' => $version->version_no, 'action' => 'acknowledge',
        ]);

        return $signature;
    }

    /** 内容指纹：标题 + 正文 + 附件哈希 */
    public function contentHash(DocumentVersion $version): string
    {
        $fileHash = $version->file_path ? $this->fileHash($version->file_path) : '';

        return hash('sha256', implode('|', [
            (string) $version->version_no,
            (string) $version->title,
            (string) $version->content,
            (string) $fileHash,
        ]));
    }

    /** 附件当前哈希是否与签名时一致；无附件时返回 null */
    public function integrity(DocumentVersion $version): ?array
    {
        if (! $version->file_path) {
            return null;
        }

        $actual = $this->fileHash($version->file_path);
        $expected = $version->file_hash;

        return [
            'actual' => $actual,
            'expected' => $expected,
            'ok' => $expected === null || $expected === $actual,
        ];
    }

    public function fileHash(string $path): ?string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        return hash_file('sha256', $disk->path($path)) ?: null;
    }

    /** A/0 → B/0；A/3 → B/0；非法格式追加 -2 */
    public function nextVersionNo(string $current): string
    {
        if (preg_match('/^([A-Z])\/(\d+)$/', $current, $m) === 1) {
            $letter = $m[1] === 'Z' ? 'AA' : chr(ord($m[1]) + 1);

            return $letter . '/0';
        }

        if (preg_match('/^([A-Z]+)\/(\d+)$/', $current, $m) === 1) {
            return $m[1] . '/' . ((int) $m[2] + 1);
        }

        return $current . '-2';
    }

    private function sign(DocumentVersion $version, User $user, string $action, string $meaning, ?string $hash): DocumentSignature
    {
        return DocumentSignature::query()->create([
            'document_version_id' => $version->id,
            'sop_document_id' => $version->sop_document_id,
            'action' => $action,
            'signer_name' => $user->name,
            'signer_role' => $user->roleLabel(),
            'meaning' => mb_substr($meaning, 0, 200),
            'content_hash' => $hash,
            'password_ok' => true,
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 191),
            'signed_at' => now(),
        ]);
    }

    private function assertPassword(User $user, string $password, string $action, DocumentVersion $version): void
    {
        if ($password === '' || ! Hash::check($password, (string) $user->password)) {
            AuditLog::record(AuditLog::ACTION_DOC_SIGN, "电子签名失败：{$version->sop?->code} {$version->version_no} {$action}", [
                'sop' => $version->sop?->code, 'version' => $version->version_no,
                'action' => $action, 'password_ok' => false,
            ]);

            throw ValidationException::withMessages(['password' => '登录密码不正确，电子签名未生效。']);
        }
    }
}
