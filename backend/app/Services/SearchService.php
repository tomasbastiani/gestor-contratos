<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Búsqueda full-text sobre el texto de las páginas y los campos principales,
 * siempre limitada a la empresa del usuario. En MySQL usa índices FULLTEXT;
 * en SQLite (tests) usa LIKE.
 */
class SearchService
{
    /** IDs de contratos que coinciden con el término. */
    public function contractIds(User $user, string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $like = '%'.$this->escapeLike($term).'%';
        $base = Contract::query()->visibleTo($user);

        $ids = (clone $base)->where(function ($w) use ($like, $term) {
            $w->whereHas('parties', fn ($p) => $p->where('full_name', 'like', $like)->orWhere('document_number', 'like', $like))
                ->orWhereHas('property', fn ($p) => $p->where('address_line', 'like', $like)->orWhere('city', 'like', $like))
                ->orWhere('adjustment_index', $term)
                ->orWhere('jurisdiction', 'like', $like)
                ->orWhere('special_clauses_text', 'like', $like)
                ->orWhere('adjustment_text', 'like', $like)
                ->orWhere('guarantee_text', 'like', $like)
                ->orWhere('insurance_policy_number', 'like', $like);
            if (ctype_digit($term)) {
                $w->orWhere('contracts.id', (int) $term);
            }
        })->pluck('id')->all();

        $pageContractIds = $this->pageMatches($user, $term)->pluck('contract_id')->all();

        return array_values(array_unique(array_merge($ids, $pageContractIds)));
    }

    /** Páginas que coinciden (con contrato y número de página). */
    public function pageMatches(User $user, string $term, int $limit = 200)
    {
        $visible = Contract::query()->visibleTo($user)->select('id');
        $q = DB::table('document_pages')
            ->join('contract_documents', 'contract_documents.id', '=', 'document_pages.contract_document_id')
            ->whereIn('contract_documents.contract_id', $visible)
            ->select('contract_documents.contract_id', 'contract_documents.id as document_id', 'document_pages.page_number', 'document_pages.text');

        $words = $this->words($term);
        if (DB::getDriverName() === 'mysql' && $words) {
            $boolean = implode(' ', array_map(fn ($w) => '+'.$w.'*', $words));
            $q->whereRaw('MATCH(document_pages.text) AGAINST (? IN BOOLEAN MODE)', [$boolean])
                ->orderByRaw('MATCH(document_pages.text) AGAINST (? IN BOOLEAN MODE) DESC', [$boolean]);
        } else {
            foreach ($words ?: [$term] as $w) {
                $q->where('document_pages.text', 'like', '%'.$this->escapeLike($w).'%');
            }
        }

        return $q->limit($limit)->get();
    }

    /** Palabras útiles para MATCH (sin operadores ni palabras muy cortas). */
    public function words(string $term): array
    {
        $clean = preg_replace('/[+\-><()~*"@]+/u', ' ', $term) ?? $term;
        $words = preg_split('/\s+/u', mb_strtolower(trim($clean))) ?: [];

        return array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 3));
    }

    private function escapeLike(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }
}
