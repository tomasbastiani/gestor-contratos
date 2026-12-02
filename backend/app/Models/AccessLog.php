<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessLog extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'contract_id', 'contract_document_id', 'action', 'ip_hash'];

    protected $casts = ['contract_id' => 'integer', 'user_id' => 'integer', 'contract_document_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
