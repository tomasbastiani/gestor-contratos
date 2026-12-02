<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #222;">
<h2 style="color:#283593">Avisos de contratos</h2>
<ul>
@foreach ($items as $it)
    <li style="margin-bottom:8px">
        <strong>{{ \App\Services\EventGenerator::typeLabel($it['event']->type) }}</strong>
        – contrato #{{ $it['event']->contract_id }}
        – {{ $it['event']->due_date->format('d/m/Y') }}
        ({{ $it['days_left'] === 0 ? 'hoy' : 'en '.$it['days_left'].' días' }})
        @if ($it['late']) <em>(aviso atrasado)</em> @endif
        <br><a href="{{ $frontend }}/contratos/{{ $it['event']->contract_id }}">Ver contrato</a>
    </li>
@endforeach
</ul>
<p style="font-size:12px;color:#777">Esta herramienta organiza la información de tus contratos. No constituye asesoramiento legal.</p>
</body>
</html>
