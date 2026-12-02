<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UploadBatch extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'files_total', 'files_done', 'files_failed', 'status', 'items'];

    protected $casts = ['items' => 'array'];

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }
}
