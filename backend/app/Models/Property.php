<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Property extends Model
{
    use BelongsToCompany, HasFactory;

    public const TYPES = ['vivienda', 'comercial', 'cochera', 'oficina', 'otro'];

    protected $fillable = ['company_id', 'type', 'address_line', 'unit', 'city', 'province', 'postal_code', 'notes'];

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function label(): string
    {
        return trim($this->address_line.($this->unit ? ' – '.$this->unit : ''));
    }
}
