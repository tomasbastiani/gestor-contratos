<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Party extends Model
{
    use BelongsToCompany, HasFactory;

    public const DOCUMENT_TYPES = ['DNI', 'CUIT', 'CUIL', 'PASAPORTE', 'otro'];

    protected $fillable = ['company_id', 'kind', 'full_name', 'document_type', 'document_number', 'email', 'phone', 'address', 'notes'];

    public function contracts(): BelongsToMany
    {
        return $this->belongsToMany(Contract::class, 'contract_parties')->withPivot('role', 'signer')->withTimestamps();
    }
}
