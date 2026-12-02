<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'type', 'payload'];

    protected $casts = ['payload' => 'array'];

    public static function record(int $companyId, ?int $userId, string $type, array $payload = []): void
    {
        static::withoutGlobalScopes()->create(['company_id' => $companyId, 'user_id' => $userId, 'type' => $type, 'payload' => $payload]);
    }
}
