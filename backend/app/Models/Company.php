<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'cuit', 'address', 'phone', 'email', 'logo_path', 'timezone',
        'ai_enabled', 'alert_settings', 'critical_fields', 'agents_see_only_assigned',
        'validate_all_threshold',
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'alert_settings' => 'array',
        'critical_fields' => 'array',
        'agents_see_only_assigned' => 'boolean',
        'validate_all_threshold' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Company $c) {
            $c->slug = $c->slug ?: Str::slug($c->name).'-'.Str::lower(Str::random(4));
            $c->alert_settings = $c->alert_settings ?: config('contracts.default_alert_settings');
            $c->critical_fields = $c->critical_fields ?: config('contracts.default_critical_fields');
            $c->validate_all_threshold = $c->validate_all_threshold ?? config('contracts.validate_all_threshold');
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Anticipaciones de aviso para un tipo de evento. */
    public function alertOffsets(string $eventType): array
    {
        $settings = $this->alert_settings ?: config('contracts.default_alert_settings');

        return array_values(array_map('intval', $settings[$eventType] ?? []));
    }

    public function criticalFields(): array
    {
        return $this->critical_fields ?: config('contracts.default_critical_fields');
    }

    public function validateAllThreshold(): float
    {
        return (float) ($this->validate_all_threshold ?? config('contracts.validate_all_threshold'));
    }
}
