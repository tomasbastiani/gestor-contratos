<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContractDocument extends Model
{
    protected $fillable = ['contract_id', 'kind', 'original_name', 'path', 'mime', 'size', 'sha256', 'pages', 'has_text', 'uploaded_by', 'file_deleted_at'];

    protected $casts = [
        'contract_id' => 'integer', 'has_text' => 'boolean', 'file_deleted_at' => 'datetime', 'size' => 'integer', 'pages' => 'integer'];

    protected $hidden = ['path'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function pagesText(): HasMany
    {
        return $this->hasMany(DocumentPage::class)->orderBy('page_number');
    }

    public function hasFile(): bool
    {
        return $this->path !== null && $this->file_deleted_at === null;
    }
}
