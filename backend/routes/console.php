<?php

use App\Services\Extraction\ExtractionInput;
use App\Services\Extraction\FakeExtractor;
use App\Services\PdfTextExtractor;
use Illuminate\Support\Facades\Artisan;

// Diagnóstico: muestra el texto por página y lo que extrae el driver fake de un PDF.
Artisan::command('contracts:fake-extract {path} {--text}', function (string $path) {
    $r = app(PdfTextExtractor::class)->extract($path);
    if ($this->option('text')) {
        foreach ($r['pages'] as $p) {
            $this->line("--- Página {$p['page_number']} ---\n{$p['text']}");
        }
    }
    $pages = [];
    foreach ($r['pages'] as $p) {
        $pages[$p['page_number']] = $p['text'];
    }
    $out = (new FakeExtractor())->extract(new ExtractionInput($pages, ! $r['has_text']));
    $this->line(json_encode(['fields' => array_map(fn ($f) => $f['value'], $out->fields), 'parties' => $out->parties, 'property' => $out->property, 'warnings' => $out->warnings], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
})->purpose('Prueba el driver fake sobre un PDF');
