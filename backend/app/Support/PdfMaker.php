<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Genera PDFs locales con dompdf (contratos de ejemplo, tests).
 */
class PdfMaker
{
    /** PDF con texto a partir de una vista Blade. */
    public static function fromView(string $view, array $data): string
    {
        return Pdf::loadView($view, $data)->setPaper('a4')->output();
    }

    /** PDF con texto a partir de HTML (cada elemento de $pages es una página). */
    public static function fromPages(array $pages): string
    {
        $html = '<html><head><meta charset="utf-8"><style>body{font-family: DejaVu Sans; font-size: 11pt;} .pb{page-break-after: always;}</style></head><body>';
        foreach (array_values($pages) as $i => $p) {
            $html .= '<div'.($i < count($pages) - 1 ? ' class="pb"' : '').'>'.$p.'</div>';
        }
        $html .= '</body></html>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    /**
     * PDF "escaneado": una imagen con texto embebida, sin capa de texto.
     */
    public static function scanned(array $lines): string
    {
        $w = 1240;
        $h = 1754;
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 250, 250, 246);
        $ink = imagecolorallocate($img, 40, 40, 40);
        imagefilledrectangle($img, 0, 0, $w, $h, $white);
        $y = 120;
        foreach ($lines as $line) {
            // Fuente de mapa de bits de GD (escalada) para no depender de archivos TTF.
            $tmp = imagecreatetruecolor(strlen($line) * 9, 16);
            $bg = imagecolorallocate($tmp, 250, 250, 246);
            $fg = imagecolorallocate($tmp, 40, 40, 40);
            imagefilledrectangle($tmp, 0, 0, strlen($line) * 9, 16, $bg);
            imagestring($tmp, 5, 0, 0, $line, $fg);
            imagecopyresampled($img, $tmp, 100, $y, 0, 0, strlen($line) * 18, 32, strlen($line) * 9, 16);
            imagedestroy($tmp);
            $y += 50;
        }
        imageline($img, 100, $y + 40, 600, $y + 40, $ink);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        $html = '<html><body style="margin:0"><img src="data:image/png;base64,'.base64_encode($png).'" style="width:100%"></body></html>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }
}
