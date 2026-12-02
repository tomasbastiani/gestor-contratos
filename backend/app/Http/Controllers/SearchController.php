<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Services\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buscador global: texto de las páginas y campos principales, limitado a la empresa.
 * El fragmento se devuelve en partes (antes / coincidencia / después) como texto plano.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, SearchService $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:200']]);
        $term = trim($data['q']);
        $user = $request->user();
        $words = $search->words($term) ?: [$term];

        $results = [];
        $pages = $search->pageMatches($user, $term, 100);
        $contracts = Contract::query()->whereIn('id', $pages->pluck('contract_id')->unique())->with(['property', 'parties'])->get()->keyBy('id');
        foreach ($pages as $p) {
            $c = $contracts->get($p->contract_id);
            if (! $c) {
                continue;
            }
            $results[] = [
                'contract_id' => $c->id,
                'label' => $c->label(),
                'status' => $c->status,
                'source' => 'document',
                'document_id' => $p->document_id,
                'page' => (int) $p->page_number,
                'snippet' => self::snippet((string) $p->text, $words),
            ];
        }

        // Coincidencias en datos (partes, inmueble, cláusulas) de contratos sin coincidencia en el texto.
        $already = collect($results)->pluck('contract_id')->unique()->all();
        $dataIds = array_diff($search->contractIds($user, $term), $already);
        $dataContracts = Contract::query()->whereIn('id', $dataIds)->with(['property', 'parties'])->limit(50)->get();
        foreach ($dataContracts as $c) {
            $haystack = implode(' · ', array_filter([
                $c->property?->label(),
                $c->parties->map(fn ($p) => $p->full_name.($p->document_number ? ' ('.$p->document_number.')' : ''))->implode(', '),
                $c->adjustment_index,
                $c->special_clauses_text,
                $c->adjustment_text,
                $c->guarantee_text,
                $c->jurisdiction,
            ]));
            $results[] = [
                'contract_id' => $c->id,
                'label' => $c->label(),
                'status' => $c->status,
                'source' => 'data',
                'document_id' => null,
                'page' => null,
                'snippet' => self::snippet($haystack, $words),
            ];
        }

        return response()->json(['data' => $results, 'total' => count($results)]);
    }

    /** @return array{before:string, match:string, after:string} */
    public static function snippet(string $text, array $words, int $radius = 90): array
    {
        $flat = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $folded = self::fold($flat);
        $pos = false;
        $len = 0;
        foreach ($words as $w) {
            $p = mb_strpos($folded, self::fold($w));
            if ($p !== false) {
                $pos = $p;
                $len = mb_strlen($w);
                break;
            }
        }
        if ($pos === false) {
            return ['before' => mb_substr($flat, 0, $radius * 2), 'match' => '', 'after' => ''];
        }
        $start = max(0, $pos - $radius);

        return [
            'before' => ($start > 0 ? '…' : '').mb_substr($flat, $start, $pos - $start),
            'match' => mb_substr($flat, $pos, $len),
            'after' => mb_substr($flat, $pos + $len, $radius).(mb_strlen($flat) > $pos + $len + $radius ? '…' : ''),
        ];
    }

    /** Minúsculas y sin tildes, conservando la longitud. */
    private static function fold(string $s): string
    {
        return strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
    }
}
