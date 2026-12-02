<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('demo:pdf {path}', function (string $path) {
    file_put_contents($path, \App\Support\PdfMaker::fromPages([
        '<h2>CONTRATO DE LOCACIÓN</h2><p>Entre Ana Ficticia, DNI 20.123.456, en adelante LA LOCADORA, y Bruno Inventado, DNI 30.111.222, en adelante EL LOCATARIO, se celebra el presente contrato sobre el inmueble de Calle Ficticia 742.</p><p>El plazo es de veinticuatro (24) meses a partir del día 1 de marzo de 2026.</p>',
        '<p>El alquiler mensual será de PESOS SEISCIENTOS CINCUENTA MIL ($ 650.000) y se actualizará cada cuatro (4) meses conforme el IPC.</p>',
    ]));
    $this->info('ok');
})->purpose('Genera un PDF de prueba');
