<?php

namespace App\Services;

use App\Models\AccessLog;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda los PDFs en el disco privado y extrae su texto por página.
 */
class DocumentStore
{
    public function __construct(private PdfTextExtractor $extractor)
    {
    }

    public static function disk()
    {
        return Storage::disk('private');
    }

    /** Busca un documento con el mismo hash en la empresa. */
    public function findDuplicate(int $companyId, string $sha256): ?ContractDocument
    {
        return ContractDocument::query()
            ->where('sha256', $sha256)
            ->whereHas('contract', fn ($q) => $q->withoutGlobalScopes()->where('company_id', $companyId))
            ->with(['contract' => fn ($q) => $q->withoutGlobalScopes()])
            ->first();
    }

    public function store(Contract $contract, UploadedFile $file, string $kind, ?User $user): ContractDocument
    {
        $sha = hash_file('sha256', $file->getRealPath());
        $dir = "contracts/{$contract->company_id}/{$contract->id}";
        $name = Str::uuid()->toString().'.pdf';
        self::disk()->putFileAs($dir, $file, $name);

        return $contract->documents()->create([
            'kind' => $kind,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => "$dir/$name",
            'mime' => 'application/pdf',
            'size' => $file->getSize(),
            'sha256' => $sha,
            'uploaded_by' => $user?->id,
        ]);
    }

    /** Guarda un PDF desde contenido binario (seeders e importaciones). */
    public function storeContent(Contract $contract, string $content, string $originalName, string $kind, ?int $userId): ContractDocument
    {
        $dir = "contracts/{$contract->company_id}/{$contract->id}";
        $name = Str::uuid()->toString().'.pdf';
        self::disk()->put("$dir/$name", $content);

        return $contract->documents()->create([
            'kind' => $kind,
            'original_name' => $originalName,
            'path' => "$dir/$name",
            'mime' => 'application/pdf',
            'size' => strlen($content),
            'sha256' => hash('sha256', $content),
            'uploaded_by' => $userId,
        ]);
    }

    /** Extrae el texto por página y lo guarda en document_pages. */
    public function extractText(ContractDocument $doc): array
    {
        $result = $this->extractor->extract(self::disk()->path($doc->path));
        $doc->pagesText()->delete();
        foreach ($result['pages'] as $p) {
            $doc->pagesText()->create($p);
        }
        $doc->update(['pages' => count($result['pages']) ?: null, 'has_text' => $result['has_text']]);

        return $result;
    }

    public function absolutePath(ContractDocument $doc): string
    {
        return self::disk()->path($doc->path);
    }

    /** Elimina el archivo y conserva los datos (y el texto, para la búsqueda y las citas). */
    public function deleteFile(ContractDocument $doc): void
    {
        if ($doc->path && self::disk()->exists($doc->path)) {
            self::disk()->delete($doc->path);
        }
        $doc->update(['path' => null, 'file_deleted_at' => now()]);
    }

    public static function logAccess(User $user, Contract $contract, ?ContractDocument $doc, string $action, ?string $ip): void
    {
        AccessLog::create([
            'company_id' => $contract->company_id,
            'user_id' => $user->id,
            'contract_id' => $contract->id,
            'contract_document_id' => $doc?->id,
            'action' => $action,
            // Solo el hash de la IP (con la APP_KEY como sal), nunca la IP en claro.
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]);
    }
}
