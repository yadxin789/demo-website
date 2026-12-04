<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MES 文档受控与电子签名（P2-04）。
 *
 * 两张表，不建快照表：
 * - document_versions：受控版本（草稿 / 待审 / 生效 / 驳回 / 作废），带正文、附件与文件指纹；
 * - document_signatures：电子签名流水（提交 / 批准 / 驳回 / 作废 / 阅读确认），
 *   记录签名人、角色、含义声明、密码校验结果、IP、UA 与签名时的内容指纹。
 *
 * 迁移时把已有 sop_documents 各回填成一条版本记录，保证历史 SOP 立即纳入受控台账，
 * 后续改版走「新建版本 → 提交 → 批准」流程，不再原地覆盖。
 */
return new class extends Migration
{
    protected $connection = 'mes';

    public function up(): void
    {
        Schema::connection('mes')->create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_document_id')->constrained('sop_documents')->cascadeOnDelete();
            $table->unsignedInteger('seq')->default(1);                  // 同一 SOP 的版本序号
            $table->string('version_no', 20);                            // A/0、B/0
            $table->string('title', 120);
            $table->text('content')->nullable();
            $table->string('file_path', 191)->nullable();
            $table->string('file_name', 191)->nullable();
            $table->string('file_hash', 64)->nullable();                 // 附件 sha256（签名时点）
            $table->string('content_hash', 64)->nullable();              // 正文+附件组合指纹
            $table->string('status', 16)->default('draft');              // draft/pending/effective/rejected/obsolete
            $table->string('change_note', 200)->nullable();              // 改版说明
            $table->string('created_by', 64)->nullable();                // 编制人
            $table->date('effective_on')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_by', 64)->nullable();
            $table->text('decision_note')->nullable();                   // 批准/驳回意见
            $table->timestamps();

            $table->unique(['sop_document_id', 'version_no']);
            $table->index(['sop_document_id', 'status']);
        });

        Schema::connection('mes')->create('document_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_version_id')->constrained('document_versions')->cascadeOnDelete();
            $table->foreignId('sop_document_id')->constrained('sop_documents')->cascadeOnDelete();
            $table->string('action', 16);                                // submit/approve/reject/obsolete/acknowledge
            $table->string('signer_name', 64);
            $table->string('signer_role', 32)->nullable();
            $table->string('meaning', 200);                              // 签名含义声明
            $table->string('content_hash', 64)->nullable();
            $table->boolean('password_ok')->default(true);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 191)->nullable();
            $table->timestamp('signed_at');

            $table->index(['sop_document_id', 'action']);
            $table->index('signed_at');
        });

        // 回填：已有 SOP 各生成一条版本记录
        $now = now();
        $rows = DB::connection('mes')->table('sop_documents')->orderBy('id')->get();
        foreach ($rows as $row) {
            $status = match ($row->status) {
                'active' => 'effective',
                'draft' => 'draft',
                'obsolete' => 'obsolete',
                default => 'draft',
            };

            DB::connection('mes')->table('document_versions')->insert([
                'sop_document_id' => $row->id,
                'seq' => 1,
                'version_no' => $row->version ?: 'A/0',
                'title' => $row->title,
                'content' => $row->content,
                'file_path' => $row->file_path,
                'file_name' => $row->file_name,
                'file_hash' => null,
                'content_hash' => null,
                'status' => $status,
                'change_note' => '受控前历史版本，迁移回填',
                'created_by' => $row->author,
                'effective_on' => $row->effective_on,
                'submitted_at' => $row->created_at,
                'decided_at' => $status === 'effective' ? $row->updated_at : null,
                'decided_by' => null,
                'decision_note' => '迁移回填，无电子签名',
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::connection('mes')->dropIfExists('document_signatures');
        Schema::connection('mes')->dropIfExists('document_versions');
    }
};
