<?php

declare(strict_types=1);

namespace App\Modules\Mes\Models\Ai;

use App\Modules\Mes\Models\BaseModel;

class AiProvider extends BaseModel
{
    protected $table = 'ai_providers';
    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['status' => 'boolean', 'api_key' => 'encrypted'];
    }

    public function ready(): bool
    {
        return $this->status
            && (string) $this->api_base !== ''
            && (string) $this->model !== ''
            && (string) $this->api_key !== '';
    }
}
