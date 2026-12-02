<?php

namespace App\Models;

use App\Casts\DecimalString;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentHistory extends Model
{
    protected $table = 'rent_history';

    protected $fillable = [
        'contract_id', 'amount', 'currency', 'valid_from', 'reason', 'index_name', 'index_from_value',
        'index_to_value', 'pct_applied', 'notes', 'contract_event_id', 'created_by',
    ];

    protected $casts = [
        'contract_id' => 'integer',
        'amount' => DecimalString::class.':2',
        'index_from_value' => DecimalString::class.':6',
        'index_to_value' => DecimalString::class.':6',
        'pct_applied' => DecimalString::class.':4',
        'valid_from' => 'date',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
