<?php

declare(strict_types=1);

namespace App\Modules\Ec\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class EcAiAttachment extends Model
{
    protected $connection = 'ec';
    protected $table = 'ai_attachments';

    protected $fillable = [
        'conversation_id', 'message_id', 'user_id', 'type', 'original_name',
        'path', 'mime_type', 'size', 'text_extracted', 'extracted_text',
    ];

    protected $casts = [
        'size' => 'integer',
        'text_extracted' => 'boolean',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(EcAiConversation::class, 'conversation_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(EcAiMessage::class, 'message_id');
    }

    public function isImage(): bool
    {
        return $this->type === 'image' || str_starts_with((string) $this->mime_type, 'image/');
    }

    public function readableSize(): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float) $this->size;
        $unit = 0;
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return round($size, 2) . ' ' . $units[$unit];
    }

    public function icon(): string
    {
        if ($this->isImage()) {
            return 'fa-regular fa-file-image';
        }

        return match (strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION))) {
            'pdf' => 'fa-regular fa-file-pdf',
            'doc', 'docx' => 'fa-regular fa-file-word',
            'xls', 'xlsx', 'csv' => 'fa-regular fa-file-excel',
            'ppt', 'pptx' => 'fa-regular fa-file-powerpoint',
            'zip', 'rar', '7z' => 'fa-regular fa-file-zipper',
            default => 'fa-regular fa-file-lines',
        };
    }

    public function absolutePath(): string
    {
        return Storage::disk('ai_chat')->path($this->path);
    }

    public function exists(): bool
    {
        return Storage::disk('ai_chat')->exists($this->path);
    }
}
