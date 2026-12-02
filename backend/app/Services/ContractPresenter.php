<?php

namespace App\Services;

use App\Models\Assertion;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Support\FieldSchema;

/**
 * Serializa contratos para la API. El contenido de los contratos se devuelve
 * siempre como texto plano (la UI nunca lo interpreta como HTML).
 */
class ContractPresenter
{
    public function row(Contract $c): array
    {
        $tenant = $c->partiesByRole('locatario')->first();
        $nextAdjustment = $c->relationLoaded('events')
            ? $c->events->first(fn ($e) => $e->type === 'adjustment_due' && $e->status === 'pending')
            : null;

        return [
            'id' => $c->id,
            'label' => $c->label(),
            'status' => $c->status,
            'relation' => $c->relation,
            'contract_type' => $c->contract_type,
            'property' => $c->property ? ['id' => $c->property->id, 'label' => $c->property->label()] : null,
            'tenant' => $tenant?->full_name,
            'start_date' => $c->start_date?->toDateString(),
            'end_date' => $c->end_date?->toDateString(),
            'rent_amount' => $c->rent_amount,
            'rent_currency' => $c->rent_currency,
            'adjustment_type' => $c->adjustment_type,
            'adjustment_index' => $c->adjustment_index,
            'next_adjustment_date' => $nextAdjustment?->due_date?->toDateString(),
            'responsible' => $c->responsible ? ['id' => $c->responsible->id, 'name' => $c->responsible->name] : null,
            'requires_manual_entry' => $c->requires_manual_entry,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    public function detail(Contract $c): array
    {
        $c->loadMissing([
            'property', 'responsible', 'parent', 'children', 'parties', 'documents', 'assertions',
            'rentHistory.creator', 'events', 'notes.user', 'statusHistory.user',
        ]);

        $fields = [];
        foreach (Contract::DATA_FIELDS as $f) {
            $v = $c->{$f};
            $fields[$f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }

        return array_merge($this->row($c), [
            'fields' => $fields,
            'parent' => $c->parent ? ['id' => $c->parent->id, 'label' => $c->parent->label(), 'status' => $c->parent->status] : null,
            'children' => $c->children->map(fn ($ch) => ['id' => $ch->id, 'relation' => $ch->relation, 'status' => $ch->status])->values(),
            'responsible_user_id' => $c->responsible_user_id,
            'parties' => $c->parties->map(fn ($p) => [
                'id' => $p->id,
                'pivot_id' => $p->pivot->id,
                'role' => $p->pivot->role,
                'signer' => (bool) $p->pivot->signer,
                'full_name' => $p->full_name,
                'kind' => $p->kind,
                'document_type' => $p->document_type,
                'document_number' => $p->document_number,
                'email' => $p->email,
                'phone' => $p->phone,
            ])->values(),
            'property_detail' => $c->property,
            'documents' => $c->documents->map(fn (ContractDocument $d) => [
                'id' => $d->id,
                'kind' => $d->kind,
                'original_name' => $d->original_name,
                'size' => $d->size,
                'pages' => $d->pages,
                'has_text' => $d->has_text,
                'has_file' => $d->hasFile(),
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values(),
            'assertions' => $c->assertions->sortBy('id')->map(fn (Assertion $a) => $this->assertion($a))->values(),
            'rent_history' => $c->rentHistory->map(fn ($r) => [
                'id' => $r->id,
                'amount' => $r->amount,
                'currency' => $r->currency,
                'valid_from' => $r->valid_from?->toDateString(),
                'reason' => $r->reason,
                'index_name' => $r->index_name,
                'index_from_value' => $r->index_from_value,
                'index_to_value' => $r->index_to_value,
                'pct_applied' => $r->pct_applied,
                'notes' => $r->notes,
                'created_by' => $r->creator?->name,
            ])->values(),
            'events' => $c->events->map(fn ($e) => [
                'id' => $e->id,
                'type' => $e->type,
                'due_date' => $e->due_date?->toDateString(),
                'title' => $e->title,
                'status' => $e->status,
                'notes' => $e->notes,
                'details' => $e->details,
            ])->values(),
            'notes' => $c->notes->map(fn ($n) => [
                'id' => $n->id,
                'body' => $n->body,
                'user' => $n->user?->name,
                'user_id' => $n->user_id,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values(),
            'status_history' => $c->statusHistory->map(fn ($h) => [
                'from' => $h->from_status,
                'to' => $h->to_status,
                'user' => $h->user?->name ?? 'Sistema',
                'comment' => $h->comment,
                'at' => $h->created_at?->toIso8601String(),
            ])->values(),
            'extraction' => [
                'driver' => $c->extractor_driver,
                'version' => $c->extractor_version,
                'overall_confidence' => $c->overall_confidence,
                'error' => $c->extraction_error,
                'warnings' => $c->extraction_warnings ?? [],
                'tokens_in' => $c->ai_tokens_in,
                'tokens_out' => $c->ai_tokens_out,
            ],
            'warnings' => app(ConsistencyChecker::class)->check($c),
            'critical' => app(ContractActivator::class)->criticalStatus($c),
            'missing_critical' => app(ContractActivator::class)->missing($c),
            'scanned' => $c->documents->isNotEmpty() && $c->documents->every(fn ($d) => ! $d->has_text),
            'validate_all_threshold' => $c->company?->validateAllThreshold(),
            'terminated_at' => $c->terminated_at?->toDateString(),
            'termination_reason' => $c->termination_reason,
            'activated_at' => $c->activated_at?->toIso8601String(),
        ]);
    }

    public function assertion(Assertion $a): array
    {
        return [
            'id' => $a->id,
            'field' => $a->field,
            'label' => FieldSchema::label($a->field),
            'group' => str_starts_with($a->field, 'parties') ? 'parties' : ($a->field === 'property' ? 'property' : (FieldSchema::fields()[$a->field]['group'] ?? 'other')),
            'value' => $a->rawValue(),
            'value_display' => $a->value_display,
            'previous_value' => $a->previous_value['v'] ?? null,
            'page_number' => $a->page_number,
            'document_id' => $a->contract_document_id,
            'quote' => $a->quote,
            'quote_verified' => $a->quote_verified,
            'confidence' => $a->confidence,
            'source' => $a->source,
            'status' => $a->status,
            'validated_at' => $a->validated_at?->toIso8601String(),
        ];
    }
}
