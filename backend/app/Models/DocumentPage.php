<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPage extends Model
{
    protected $fillable = ['contract_document_id', 'page_number', 'text', 'needs_ocr'];

    protected $casts = ['needs_ocr' => 'boolean', 'page_number' => 'integer'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(ContractDocument::class, 'contract_document_id');
    }
}
