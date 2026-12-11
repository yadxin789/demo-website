<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\EcAiAttachment;
use App\Modules\Ec\Models\EcAiConversation;
use App\Modules\Ec\Models\EcAiMessage;
use App\Modules\Ec\Services\EcAiService;
use App\Modules\Ec\Support\EcAiModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * EC AI 智能助手：页面与交互完全复用 PM 的「多会话 + 技能 + 附件」结构，
 * 回答仍由 EC 本地演示规则引擎生成（不调用外部大模型）。
 */
class AiController extends Controller
{
    private const MODEL_ID = 1;

    public function chat(Request $request, EcAiService $ai): View
    {
        $userId = (int) auth('ec')->id();

        $conversations = EcAiConversation::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $conversation = null;
        if ($request->filled('c')) {
            $conversation = EcAiConversation::query()
                ->where('user_id', $userId)
                ->find((int) $request->query('c'));
        }
        if (! $conversation) {
            $conversation = $conversations->first();
        }

        $messages = $conversation ? $conversation->messages()->with('attachments')->get() : collect();
        $models = collect([$this->model()]);
        $skills = $this->skills();

        return view('ec::ai.chat', [
            'conversations' => $conversations,
            'conversation' => $conversation,
            'messages' => $messages,
            'skills' => $skills,
            'models' => $models,
            'currentModel' => $models->first(),
            'providerInfo' => ['name' => '本地演示', 'model' => 'EC 规则引擎'],
            'model' => 'ec-rule-engine',
            'visionEnabled' => false,
            'rateLimit' => ['minute' => 30, 'daily' => 200],
        ]);
    }

    public function ask(Request $request, EcAiService $ai): JsonResponse
    {
        $request->validate([
            'message' => 'nullable|string|max:4000',
            'conversation_id' => 'nullable|integer',
            'model_id' => 'nullable|integer',
            'skill' => 'nullable|string|max:100',
            'images.*' => 'nullable|file|mimes:jpg,jpeg,png,gif,bmp,webp|max:10240',
            'files.*' => 'nullable|file|max:20480',
        ]);

        $message = trim((string) $request->input('message', ''));
        $hasUpload = $request->hasFile('images') || $request->hasFile('files');
        if ($message === '' && ! $hasUpload) {
            return response()->json(['reply' => '请输入问题，或上传图片 / 文件后再发送。'], 422);
        }

        $user = auth('ec')->user();
        $conversation = $this->resolveConversation($request->input('conversation_id'), $request->input('skill'));

        [$attachmentMeta, $fileContext, $notes] = $this->handleUploads($request, $conversation);

        $promptParts = [];
        if ($fileContext !== '') {
            $promptParts[] = "【附件说明】以下是用户本轮上传文件的可读文本内容，请直接引用回答。\n\n" . $fileContext;
        }
        if ($message !== '') {
            $promptParts[] = $message;
        }
        foreach ($notes as $note) {
            $promptParts[] = $note;
        }

        $reply = $ai->answer($user, implode("\n\n", $promptParts));

        $model = $this->model();

        $userMessage = EcAiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $message !== '' ? $message : '（用户仅上传了附件，见下方附件）',
            'meta' => ['model_id' => $model->id, 'model_name' => $model->badge(), 'provider' => '本地演示'],
        ]);
        $assistantMessage = EcAiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $reply,
            'meta' => ['model_id' => $model->id, 'model_name' => $model->badge(), 'provider' => '本地演示'],
        ]);

        EcAiAttachment::query()->where('conversation_id', $conversation->id)
            ->whereNull('message_id')
            ->update(['message_id' => $userMessage->id]);

        $conversation->update([
            'title' => $this->titleForConversation($conversation, $message),
            'skill_slug' => $request->filled('skill') ? $request->input('skill') : $conversation->skill_slug,
            'model_id' => $model->id,
            'message_count' => $conversation->messages()->count(),
            'last_message_at' => now(),
        ]);

        return response()->json([
            'reply' => $reply,
            'conversation_id' => $conversation->id,
            'conversation_title' => $conversation->title,
            'user_message_id' => $userMessage->id,
            'message_id' => $assistantMessage->id,
            'model_id' => $model->id,
            'model_name' => $model->badge(),
            'provider_name' => '本地演示',
            'attachments' => $attachmentMeta,
        ]);
    }

    public function storeConversation(Request $request): RedirectResponse
    {
        $conversation = EcAiConversation::query()->create([
            'user_id' => (int) auth('ec')->id(),
            'title' => '新会话',
            'skill_slug' => $request->input('skill') ?: null,
            'model_id' => self::MODEL_ID,
            'last_message_at' => now(),
        ]);

        return redirect()->route('ec.ai', ['c' => $conversation->id]);
    }

    public function renameConversation(Request $request, int $conversation): JsonResponse
    {
        $row = $this->ownedConversation($conversation);
        $validated = $request->validate([
            'title' => 'nullable|string|max:200',
            'model_id' => 'nullable|integer',
        ]);

        $patch = [];
        if (! empty($validated['title'])) {
            $patch['title'] = $validated['title'];
        }
        if (! empty($validated['model_id'])) {
            $patch['model_id'] = (int) $validated['model_id'];
        }
        if ($patch) {
            $row->update($patch);
        }

        return response()->json([
            'ok' => true,
            'title' => $row->title,
            'model_id' => $row->model_id,
            'model_name' => $this->model()->badge(),
        ]);
    }

    public function destroyConversation(int $conversation): JsonResponse|RedirectResponse
    {
        $row = $this->ownedConversation($conversation);
        $this->deleteConversationFiles($row);
        $row->forceDelete();

        if (request()->ajax() || request()->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('ec.ai')->with('status', '会话已删除');
    }

    public function clearConversation(int $conversation): RedirectResponse
    {
        $row = $this->ownedConversation($conversation);
        $this->deleteConversationFiles($row);
        $row->messages()->delete();
        $row->update(['message_count' => 0, 'last_message_at' => now()]);

        return back()->with('status', '当前会话消息已清空');
    }

    public function exportConversation(int $conversation): StreamedResponse
    {
        $row = $this->ownedConversation($conversation);
        $row->load(['messages.attachments']);

        $lines = ['# ' . $row->title, '', '> 导出时间：' . now()->format('Y-m-d H:i:s'), ''];
        foreach ($row->messages as $msg) {
            $lines[] = '## ' . ($msg->role === 'user' ? '👤 我' : '🤖 AI 助手');
            $lines[] = '';
            $lines[] = (string) $msg->content;
            if ($msg->attachments->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '附件：' . $msg->attachments->map(fn (EcAiAttachment $a) => $a->original_name)->implode('、');
            }
            $lines[] = '';
        }

        $filename = 'AI会话_' . Str::of($row->title)->replace(['/', '\\'], '_')->limit(40, '') . '.md';

        return response()->streamDownload(function () use ($lines) {
            echo implode("\n", $lines);
        }, $filename, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    public function previewAttachment(int $attachment)
    {
        $row = $this->ownedAttachment($attachment);
        if (! $row->exists()) {
            abort(404, '文件不存在或已被清理');
        }

        return response()->file($row->absolutePath(), [
            'Content-Type' => $row->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . rawurlencode($row->original_name) . '"',
        ]);
    }

    public function downloadAttachment(int $attachment)
    {
        $row = $this->ownedAttachment($attachment);
        if (! $row->exists()) {
            abort(404, '文件不存在或已被清理');
        }

        return response()->download($row->absolutePath(), $row->original_name);
    }

    /** @return Collection<int, object> */
    private function skills(): Collection
    {
        return collect([
            (object) ['slug' => 'shop-ops', 'name' => '店铺运营', 'description' => '店铺订单、GMV、发货与售后口径的运营问答'],
            (object) ['slug' => 'inventory', 'name' => '库存补货', 'description' => '安全库存、在途与仓间分布的补货建议'],
            (object) ['slug' => 'finance', 'name' => '财务对账', 'description' => '结算、对账差异与回款口径的核对'],
        ]);
    }

    private function model(): EcAiModel
    {
        return new EcAiModel(
            id: self::MODEL_ID,
            name: 'EC 规则引擎',
            model_id: 'ec-rule-engine',
            provider: (object) ['name' => '本地演示'],
        );
    }

    private function resolveConversation($conversationId = null, ?string $skill = null): EcAiConversation
    {
        $userId = (int) auth('ec')->id();

        if ($conversationId) {
            $found = EcAiConversation::query()->where('user_id', $userId)->find((int) $conversationId);
            if ($found) {
                if ($skill && $found->skill_slug !== $skill) {
                    $found->update(['skill_slug' => $skill]);
                }

                return $found;
            }
        }

        return EcAiConversation::query()->create([
            'user_id' => $userId,
            'title' => '新会话',
            'skill_slug' => $skill ?: null,
            'model_id' => self::MODEL_ID,
            'last_message_at' => now(),
        ]);
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: string, 2: array<int, string>}
     */
    private function handleUploads(Request $request, EcAiConversation $conversation): array
    {
        $meta = [];
        $contextParts = [];
        $notes = [];
        $userId = (int) auth('ec')->id();
        $dir = 'ec/u' . $userId . '/' . date('Ymd');

        foreach ($request->file('images', []) as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $path = $file->storeAs($dir, Str::random(16) . '.' . $file->getClientOriginalExtension(), 'ai_chat');
            $row = EcAiAttachment::query()->create([
                'conversation_id' => $conversation->id,
                'user_id' => $userId,
                'type' => 'image',
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            $meta[] = [
                'id' => $row->id,
                'type' => 'image',
                'name' => $row->original_name,
                'size' => $row->size,
                'readable_size' => $row->readableSize(),
                'preview_url' => route('ec.ai.attachments.preview', $row->id),
            ];
            $notes[] = '本次还上传了图片「' . $row->original_name . '」。当前演示规则引擎不解析图片内容，请用文字描述需求。';
        }

        foreach ($request->file('files', []) as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs($dir, Str::random(16) . '.' . $ext, 'ai_chat');
            $text = $this->extractText($file->getRealPath(), $ext);

            $row = EcAiAttachment::query()->create([
                'conversation_id' => $conversation->id,
                'user_id' => $userId,
                'type' => 'file',
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'text_extracted' => (bool) $text,
                'extracted_text' => $text ? mb_substr($text, 0, 20000) : null,
            ]);
            $meta[] = [
                'id' => $row->id,
                'type' => 'file',
                'name' => $row->original_name,
                'size' => $row->size,
                'readable_size' => $row->readableSize(),
                'download_url' => route('ec.ai.attachments.download', $row->id),
            ];

            if ($text !== '') {
                $contextParts[] = "=== 文件：{$row->original_name} ===";
                $contextParts[] = mb_substr($text, 0, 20000);
            } else {
                $notes[] = '文件「' . $row->original_name . '」暂不支持自动解析内容（仅作记录），如需分析请粘贴文本。';
            }
        }

        return [$meta, implode("\n", $contextParts), $notes];
    }

    private function extractText(string $realPath, string $ext): string
    {
        if (! in_array($ext, ['txt', 'md', 'csv', 'json', 'xml', 'log', 'yaml', 'yml', 'ini', 'sql', 'html', 'htm'], true)) {
            return '';
        }

        $text = @file_get_contents($realPath);

        return is_string($text) ? $text : '';
    }

    private function titleForConversation(EcAiConversation $conversation, string $message): string
    {
        if ($conversation->title && $conversation->title !== '新会话') {
            return $conversation->title;
        }
        $first = $conversation->messages()->where('role', 'user')->value('content') ?: $message;
        $first = trim((string) $first);
        if ($first === '') {
            return $conversation->title ?: '新会话';
        }

        return mb_strimwidth(str_replace(["\r", "\n"], ' ', $first), 0, 24, '…');
    }

    private function deleteConversationFiles(EcAiConversation $conversation): void
    {
        $attachments = EcAiAttachment::query()->where('conversation_id', $conversation->id)->get();
        foreach ($attachments as $attachment) {
            Storage::disk('ai_chat')->delete($attachment->path);
        }
        EcAiAttachment::query()->where('conversation_id', $conversation->id)->delete();
    }

    private function ownedConversation(int $id): EcAiConversation
    {
        $row = EcAiConversation::query()->where('user_id', (int) auth('ec')->id())->find($id);
        abort_unless($row, 404);

        return $row;
    }

    private function ownedAttachment(int $id): EcAiAttachment
    {
        $row = EcAiAttachment::query()->where('user_id', (int) auth('ec')->id())->find($id);
        abort_unless($row, 404);

        return $row;
    }
}
