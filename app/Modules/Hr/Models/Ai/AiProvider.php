<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models\Ai;

use Illuminate\Database\Eloquent\Model;

class AiProvider extends Model
{
    protected $connection = 'hr';
    protected $table = 'ai_providers';

    protected $fillable = ['name', 'provider_code', 'api_base', 'model', 'api_key', 'status'];
    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'api_key' => 'encrypted',
        ];
    }

    public function ready(): bool
    {
        return $this->status
            && (string) $this->api_base !== ''
            && (string) $this->model !== ''
            && (string) $this->api_key !== '';
    }
}
