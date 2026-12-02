<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $d['title'] }}</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; line-height: 1.45; margin: 10px 18px; }
  h1 { font-size: 13pt; text-align: center; margin-bottom: 18px; }
  p { margin: 0 0 10px; }
  .clause { font-weight: bold; }
  .page-break { page-break-after: always; }
  .sign { margin-top: 40px; }
  .sign td { width: 50%; padding-top: 30px; text-align: center; font-size: 9pt; }
  .demo { font-size: 8pt; color: #777; text-align: center; margin-top: 30px; }
</style>
</head>
<body>
<h1>{{ $d['title'] }}</h1>

<p>En la ciudad de Villa Ficción, Provincia Ejemplo, {{ $signedText }}, se reúnen las siguientes partes:</p>

@foreach ($d['parties'] as $p)
<p>{{ $loop->first ? 'Por una parte,' : 'Por otra parte,' }} {{ $p['name'] }}, {{ $p['doc_type'] }} {{ $p['doc'] }}, con domicilio en {{ $p['address'] }}, en adelante {{ $p['label'] }};</p>
@endforeach

<p>quienes acuerdan celebrar el presente contrato de locación, sujeto a las siguientes cláusulas:</p>

<p><span class="clause">PRIMERA – OBJETO.</span> {{ $d['parties'][0]['label'] }} da en locación a {{ $d['parties'][1]['label'] }} el inmueble ubicado en {{ $d['property']['address'] }}, {{ $d['property']['unit_text'] }}, de la ciudad de {{ $d['property']['city'] }}, {{ $d['property']['province'] }}, {{ $d['type_clause'] }}.</p>

<p><span class="clause">SEGUNDA – PLAZO.</span> El plazo de la locación se fija en {{ $d['months_words'] }} ({{ $d['months'] }}) meses, a partir del día {{ $startText }}, finalizando el {{ $endText }}, fecha en la que {{ $d['parties'][1]['label'] }} deberá restituir el inmueble libre de ocupantes.</p>

<div class="page-break"></div>

<p><span class="clause">TERCERA – PRECIO.</span> El alquiler mensual será de {{ $d['rent_text'] }}, pagadero por mes adelantado del 1 al {{ $d['payment_day'] }} de cada mes, mediante transferencia bancaria a la cuenta que indique {{ $d['parties'][0]['label'] }}.</p>

<p><span class="clause">CUARTA – AJUSTE.</span> {{ $d['adjustment']['text'] }}.</p>

<p><span class="clause">QUINTA – DEPÓSITO.</span> {{ $d['parties'][1]['label'] }} entrega en este acto un depósito en garantía de {{ $d['deposit']['text'] }}, que será devuelto al finalizar la locación, una vez verificado el estado del inmueble y el pago de los servicios.</p>

@if ($d['guarantee'])
<p><span class="clause">SEXTA – GARANTÍA.</span>
@if ($d['guarantee']['type'] === 'seguro_caucion')
{{ $d['parties'][1]['label'] }} contrata un seguro de caución a favor de {{ $d['parties'][0]['label'] }}, póliza N° {{ $d['guarantee']['policy'] }}, con vigencia hasta el {{ $insuranceEndText }}, emitida por Aseguradora Ficticia S.A., y se obliga a renovarla mientras dure la locación.
@else
{{ $d['guarantee']['text'] }}.
@endif
</p>
@endif

<p><span class="clause">SÉPTIMA – RESCISIÓN.</span>
@if ($d['notice'])
{{ $d['parties'][1]['label'] }} podrá rescindir el contrato transcurridos los primeros seis meses, notificando a {{ $d['parties'][0]['label'] }} con un preaviso de {{ $d['notice_words'] }} ({{ $d['notice'] }}) días. En caso de rescisión anticipada durante el primer año, abonará una indemnización equivalente a un mes de alquiler.
@else
{{ $d['parties'][1]['label'] }} podrá rescindir el contrato en las condiciones que acuerden las partes por escrito.
@endif
</p>

<p><span class="clause">OCTAVA – GASTOS.</span> Las expensas ordinarias, los impuestos y los servicios del inmueble estarán a cargo de {{ $d['parties'][1]['label'] }}. La mora en el pago devengará un interés punitorio del 0,5 % diario sobre el monto adeudado.</p>

@if ($d['pets'])
<p><span class="clause">NOVENA – CONVIVENCIA.</span> No se permite la tenencia de mascotas sin autorización escrita de {{ $d['parties'][0]['label'] }}, ni subalquilar total o parcialmente el inmueble.</p>
@endif

<p><span class="clause">DÉCIMA – JURISDICCIÓN.</span> Para cualquier controversia, las partes se someten a los tribunales ordinarios de Villa Ficción, renunciando a cualquier otro fuero que pudiera corresponderles.</p>

<p>En prueba de conformidad se firman tres ejemplares de un mismo tenor y a un solo efecto, en el lugar y fecha indicados.</p>

<table class="sign"><tr>
@foreach ($d['parties'] as $p)
<td>________________________<br>{{ $p['name'] }}<br>{{ $p['label'] }}</td>
@endforeach
</tr></table>

<p class="demo">Documento de ejemplo con datos ficticios generado para demostración.</p>
</body>
</html>
