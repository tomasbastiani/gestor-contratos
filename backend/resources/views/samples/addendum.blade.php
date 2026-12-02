<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Adenda</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; line-height: 1.45; margin: 10px 18px; }
  h1 { font-size: 13pt; text-align: center; margin-bottom: 18px; }
  p { margin: 0 0 10px; }
  .clause { font-weight: bold; }
  .sign td { width: 50%; padding-top: 30px; text-align: center; font-size: 9pt; }
  .demo { font-size: 8pt; color: #777; text-align: center; margin-top: 30px; }
</style>
</head>
<body>
<h1>ADENDA AL {{ $d['title'] }}</h1>

<p>En la ciudad de Villa Ficción, Provincia Ejemplo, {{ $signedText }}, se reúnen las siguientes partes:</p>
@foreach ($d['parties'] as $p)
<p>{{ $loop->first ? 'Por una parte,' : 'Por otra parte,' }} {{ $p['name'] }}, {{ $p['doc_type'] }} {{ $p['doc'] }}, con domicilio en {{ $p['address'] }}, en adelante {{ $p['label'] }};</p>
@endforeach

<p>quienes, en relación con el contrato de locación de la {{ $d['property']['unit_text'] }} de {{ $d['property']['address'] }}, firmado con inicio el {{ $originalStartText }}, acuerdan la presente adenda:</p>

<p><span class="clause">PRIMERA – PRÓRROGA.</span> Se prorroga el plazo de la locación por seis (6) meses, hasta el {{ $newEndText }}.</p>

<p><span class="clause">SEGUNDA – NUEVO PRECIO.</span> El nuevo alquiler mensual será de {{ $a['rent_text'] }}, a partir del {{ $effectiveText }}.</p>

<p><span class="clause">TERCERA – VIGENCIA.</span> Las demás cláusulas del contrato original se mantienen sin cambios.</p>

<table class="sign"><tr>
@foreach ($d['parties'] as $p)
<td>________________________<br>{{ $p['name'] }}<br>{{ $p['label'] }}</td>
@endforeach
</tr></table>

<p class="demo">Documento de ejemplo con datos ficticios generado para demostración.</p>
</body>
</html>
