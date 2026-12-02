<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends Model
{
    use BelongsToCompany, HasFactory;

    public const STATUSES = ['draft', 'extracting', 'to_validate', 'active', 'ending_soon', 'expired', 'terminated', 'renewed'];

    public const LIVE_STATUSES = ['active', 'ending_soon'];

    public const TYPES = ['vivienda', 'comercial', 'cochera', 'otro'];

    public const CURRENCIES = ['ARS', 'USD'];

    public const ADJUSTMENT_TYPES = ['none', 'index', 'fixed_pct', 'fixed_amount_schedule', 'other'];

    public const ADJUSTMENT_INDEXES = ['ICL', 'IPC', 'CVS', 'CER', 'UVA', 'casa_propia', 'otro'];

    public const GUARANTEE_TYPES = ['propietaria', 'seguro_caucion', 'recibo_sueldo', 'fianza_personal', 'otra', 'ninguna'];

    public const PARTY_ROLES = ['locador', 'locatario', 'garante', 'apoderado', 'administrador'];

    /** Campos simples del contrato que se pueden extraer, validar y editar. */
    public const DATA_FIELDS = [
        'contract_type', 'signed_date', 'start_date', 'end_date', 'duration_months',
        'rent_amount', 'rent_currency', 'payment_day', 'payment_method_text',
        'adjustment_type', 'adjustment_index', 'adjustment_frequency_months', 'adjustment_pct', 'adjustment_text', 'first_adjustment_date',
        'deposit_amount', 'deposit_currency', 'deposit_return_text',
        'guarantee_type', 'guarantee_text', 'insurance_policy_number', 'insurance_end_date',
        'early_termination_text', 'notice_days', 'early_termination_penalty_text',
        'late_interest_text', 'expenses_text', 'jurisdiction', 'renewal_text', 'special_clauses_text',
    ];

    public const DATE_FIELDS = ['signed_date', 'start_date', 'end_date', 'first_adjustment_date', 'insurance_end_date'];

    public const MONEY_FIELDS = ['rent_amount', 'deposit_amount'];

    public const INT_FIELDS = ['duration_months', 'payment_day', 'adjustment_frequency_months', 'notice_days'];

    /** Campos que, al cambiar, regeneran los eventos. */
    public const EVENT_FIELDS = [
        'start_date', 'end_date', 'notice_days', 'adjustment_type', 'adjustment_index',
        'adjustment_frequency_months', 'adjustment_pct', 'first_adjustment_date', 'insurance_end_date',
    ];

    // company_id se asigna solo desde código interno (nunca desde el request).
    protected $guarded = ['id'];

    protected $casts = [
        'signed_date' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
        'first_adjustment_date' => 'date',
        'insurance_end_date' => 'date',
        'terminated_at' => 'date',
        'activated_at' => 'datetime',
        'rent_amount' => DecimalString::class.':2',
        'deposit_amount' => DecimalString::class.':2',
        'adjustment_pct' => DecimalString::class.':4',
        'overall_confidence' => DecimalString::class.':3',
        'extraction_warnings' => 'array',
        'requires_manual_entry' => 'boolean',
        'duration_months' => 'integer',
        'payment_day' => 'integer',
        'adjustment_frequency_months' => 'integer',
        'notice_days' => 'integer',
        'ai_tokens_in' => 'integer',
        'ai_tokens_out' => 'integer',
        'company_id' => 'integer',
        'responsible_user_id' => 'integer',
        'property_id' => 'integer',
        'parent_contract_id' => 'integer',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'parent_contract_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Contract::class, 'parent_contract_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function parties(): BelongsToMany
    {
        return $this->belongsToMany(Party::class, 'contract_parties')->withPivot('id', 'role', 'signer')->withTimestamps();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContractDocument::class);
    }

    public function assertions(): HasMany
    {
        return $this->hasMany(Assertion::class);
    }

    public function rentHistory(): HasMany
    {
        return $this->hasMany(RentHistory::class)->orderBy('valid_from')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContractEvent::class)->orderBy('due_date');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ContractNote::class)->latest('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ContractStatusHistory::class)->latest('id');
    }

    /** Contratos visibles para el usuario (operadores con "solo asignados"). */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if (! $user->isOwner() && $user->company?->agents_see_only_assigned) {
            $q->where('responsible_user_id', $user->id);
        }

        return $q;
    }

    public function partiesByRole(string $role)
    {
        return $this->parties->filter(fn ($p) => $p->pivot->role === $role)->values();
    }

    /** Título legible: "Av. Siempreviva 742 – 3°B" o el nombre del locatario. */
    public function label(): string
    {
        if ($this->property) {
            return $this->property->label();
        }
        $tenant = $this->partiesByRole('locatario')->first();

        return $tenant?->full_name ?? 'Contrato #'.$this->id;
    }

    public function setStatus(string $to, ?int $userId = null, ?string $comment = null): void
    {
        $from = $this->status;
        if ($from === $to) {
            return;
        }
        $this->status = $to;
        $this->save();
        $this->statusHistory()->create([
            'user_id' => $userId,
            'from_status' => $from,
            'to_status' => $to,
            'comment' => $comment,
        ]);
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE_STATUSES, true);
    }
}
