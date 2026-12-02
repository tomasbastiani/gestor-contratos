<?php

namespace App\Models;

use App\Casts\DecimalString;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assertion extends Model
{
    public const STATUSES = ['suggested', 'validated', 'corrected', 'rejected'];

    public const ACCEPTED = ['validated', 'corrected'];

    protected $fillable = [
        'contract_id', 'contract_document_id', 'field', 'value', 'value_display', 'page_number', 'quote',
        'quote_verified', 'confidence', 'source', 'status', 'validated_by', 'validated_at', 'previous_value',
    ];

    protected $casts = [
        'contract_id' => 'integer',
        'value' => 'array',
        'previous_value' => 'array',
        'quote_verified' => 'boolean',
        'confidence' => DecimalString::class.':3',
        'validated_at' => 'datetime',
        'page_number' => 'integer',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ContractDocument::class, 'contract_document_id');
    }

    public function isAccepted(): bool
    {
        return in_array($this->status, self::ACCEPTED, true);
    }

    /** El valor real (se guarda envuelto en {"v": ...} para admitir escalares y null). */
    public function rawValue(): mixed
    {
        $v = $this->value;

        return is_array($v) && array_key_exists('v', $v) ? $v['v'] : $v;
    }
}
