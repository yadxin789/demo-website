<?php

declare(strict_types=1);

namespace App\Modules\Ec\Support;

/**
 * EC 演示用 AI 模型描述对象：仅用于页面模型选择器与消息徽标，
 * 结构与 PM 的 AiModel（fullLabel / badge / provider / is_vision）保持一致。
 */
final class EcAiModel
{
    public function __construct(
        public int $id,
        public string $name,
        public string $model_id,
        public object $provider,
        public bool $is_vision = false,
    ) {
    }

    public function fullLabel(): string
    {
        return ($this->provider->name ?? '') . ' · ' . $this->name;
    }

    public function badge(): string
    {
        return $this->name;
    }
}
