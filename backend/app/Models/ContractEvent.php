<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContractEvent extends Model
{
    public const TYPES = ['end_of_contract', 'notice_deadline', 'adjustment_due', 'insurance_expiry', 'deposit_return'];

    protected $fillable = ['contract_id', 'type', 'due_date', 'title', 'details', 'status', 'done_by', 'done_at', 'notes'];

    protected $casts = [
        'contract_id' => 'integer', 'due_date' => 'date', 'details' => 'array', 'done_at' => 'datetime'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(EventNotification::class);
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
