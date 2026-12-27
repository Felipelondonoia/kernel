<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 1.4cm 1.5cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #111827; line-height: 1.35; }
  h1 { font-size: 13pt; margin: 0 0 2px; }
  h2 { font-size: 10.5pt; margin: 14px 0 4px; padding: 4px 6px; background: #eef2f7; border-left: 3px solid #1e40af; }
  h3 { font-size: 9pt; margin: 8px 0 2px; }
  .muted { color: #6b7280; }
  table { border-collapse: collapse; width: 100%; margin-top: 4px; }
  th, td { border: 1px solid #d1d5db; padding: 3px 5px; vertical-align: top; text-align: left; }
  th { background: #f3f4f6; font-size: 7.5pt; width: 28%; }
  ul { margin: 2px 0 2px 14px; padding: 0; }
  li { margin: 1px 0; }
  .page { page-break-before: always; }
  .sign td { border: none; padding-top: 36px; width: 33%; }
  .line { border-top: 1px solid #111827; text-align: center; padding-top: 2px; font-size: 7.5pt; }
  .badge { display: inline-block; padding: 1px 6px; border: 1px solid #9ca3af; border-radius: 8px; font-size: 7.5pt; }
</style>
</head>
<body>
@php($p = $d['piar'])
@php($c = $p['content'])
@php($a1 = $c['annex1'])
@php($a2 = $c['annex2'])
@php($a3 = $c['annex3'])
@php($fmt = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->translatedFormat('j \d\e F \d\e Y') : '—')
<h1>Plan Individual de Ajustes Razonables (PIAR)</h1>
<div class="muted">{{ $c['institution'] }} · {{ $c['academic_period'] }} · Decreto 1421 de 2017 · Versión {{ $p['version'] }} generada el {{ $fmt($c['generated_at']) }} · Estado: {{ $p['status_label'] }}</div>

<h2>Anexo 1. Información general del estudiante</h2>
<table>
  <tr><th>Nombre</th><td>{{ $a1['student']['name'] }}</td><th>Documento</th><td>{{ $a1['student']['document'] }}</td></tr>
  <tr><th>Fecha de nacimiento</th><td>{{ $fmt($a1['student']['birth_date']) }}@if($a1['student']['age'] !== null) ({{ $a1['student']['age'] }} años)@endif</td><th>Sexo</th><td>{{ $a1['student']['sex'] ?? '—' }}</td></tr>
  <tr><th>Grado y grupo</th><td>{{ $a1['student']['grade'] }} · {{ $a1['student']['group'] }}</td><th>Sede y jornada</th><td>{{ $a1['student']['campus'] ?? '—' }} · {{ $a1['student']['shift'] ?? '—' }}</td></tr>
  <tr><th>Director de grupo</th><td>{{ $a1['student']['homeroom_teacher'] ?? '—' }}</td><th>Código</th><td>{{ $a1['student']['code'] }}</td></tr>
</table>
<h3>Entorno familiar</h3>
<table>
  <tr><th style="width:auto">Acudiente</th><th style="width:auto">Parentesco</th><th style="width:auto">Teléfono</th><th style="width:auto">Vive con el estudiante</th></tr>
  @forelse ($a1['guardians'] as $g)
    <tr><td>{{ $g['name'] }}@if($g['primary']) (principal)@endif</td><td>{{ $g['relationship'] }}</td><td>{{ $g['phone'] ?? '—' }}</td><td>{{ $g['lives_with'] ? 'Sí' : 'No' }}</td></tr>
  @empty
    <tr><td colspan="4">Sin acudientes registrados.</td></tr>
  @endforelse
</table>
<h3>Entorno de salud</h3>
<table>
  <tr><th>Diagnóstico</th><td>{{ $a1['health']['diagnosis'] ?? 'Reservado: lo consultan orientación, coordinación y la familia.' }}</td></tr>
  <tr><th>Categoría</th><td>@foreach ($a1['health']['categories'] as $cat){{ $cat['label'] }}{{ $cat['disability'] ? '' : ' (no es categoría de discapacidad del Decreto 1421)' }}@if(! $loop->last); @endif @endforeach @if($a1['health']['multiple']) · Discapacidad múltiple @endif</td></tr>
  <tr><th>Soporte del diagnóstico</th><td>{{ $a1['health']['has_medical_support'] ? 'Sí' : 'No' }}@if($a1['health']['source']) · {{ $a1['health']['source'] }}@endif @if($a1['health']['date']) · {{ $fmt($a1['health']['date']) }}@endif</td></tr>
  <tr><th>EPS</th><td>{{ $a1['health']['insurer'] ?? '—' }}</td></tr>
</table>
<h3>Entorno educativo</h3>
<table>
  <tr><th>Trayectoria en la institución</th><td>@foreach ($a1['education']['history'] as $h){{ $h['year'] }}: {{ $h['group'] ?? 'sin grupo' }} ({{ $h['status'] }})@if(! $loop->last); @endif @endforeach</td></tr>
  <tr><th>Asistencia en el año</th><td>{{ $a1['education']['attendance_pct'] !== null ? number_format($a1['education']['attendance_pct'], 1, ',', '.').' %' : 'Sin registros' }}</td></tr>
  <tr><th>Reporta</th><td>{{ $a1['reported_by'] }}</td></tr>
</table>

<div class="page"></div>
<h2>Anexo 2. Plan de ajustes razonables</h2>
<h3>Características del estudiante</h3>
@foreach ($a2['characterization'] as $ch)<p style="margin:2px 0"><strong>{{ $ch['label'] }}.</strong> {{ $ch['text'] }}</p>@endforeach
<table>
  <tr><th>Barreras identificadas</th><td><ul>@foreach ($a2['barriers'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
  <tr><th>Apoyos y recursos</th><td><ul>@foreach ($a2['supports'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
  <tr><th>Ajustes curriculares</th><td>@if($a2['curricular_flexibility'])<span class="badge">Con flexibilización curricular</span>@endif<ul>@foreach ($a2['curricular'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
  <tr><th>Ajustes didácticos y metodológicos</th><td><ul>@foreach ($a2['didactic'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
  <tr><th>Ajustes evaluativos</th><td><ul>@foreach ($a2['evaluative'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
  <tr><th>Ajustes que aplica la plataforma</th><td><ul>@foreach ($a2['platform'] as $x)<li>{{ $x }}</li>@endforeach</ul></td></tr>
</table>
<h3>Objetivos y ajustes por asignatura</h3>
<table>
  <tr><th style="width:18%">Asignatura</th><th style="width:auto">Objetivos de aprendizaje</th><th style="width:34%">Ajustes propios del área</th></tr>
  @foreach ($a2['subjects'] as $s)
    <tr><td><strong>{{ $s['subject'] }}</strong><br><span class="muted">{{ $s['teacher'] ?? 'Sin docente' }}</span></td><td>{{ $s['objectives'] }}</td>
      <td>@if($s['area_adjustments'])<ul>@foreach ($s['area_adjustments'] as $x)<li>{{ $x }}</li>@endforeach</ul>@else Los ajustes generales de este plan. @endif</td></tr>
  @endforeach
</table>
<h3>Actividades en casa</h3>
<ul>@foreach ($a2['home'] as $x)<li>{{ $x }}</li>@endforeach</ul>
<p class="muted">{{ $a2['review'] }}</p>

@if ($d['followup'])
<h3>Seguimiento por periodo</h3>
<table>
  <tr><th style="width:22%">Asignatura</th>@foreach ($d['followup']['assessment_periods'] as $ap)<th style="width:auto">{{ $ap['name'] }}</th>@endforeach</tr>
  @foreach ($d['followup']['subjects'] as $s)
    <tr><td>{{ $s['subject'] }}</td>
      @foreach ($s['periods'] as $pp)<td>@if($pp['score'] !== null){{ number_format($pp['score'], 1, ',', '.') }} · {{ $pp['level'] }}<br><span class="muted">{{ $pp['valuation'] }}</span>@else — @endif</td>@endforeach
    </tr>
  @endforeach
</table>
@endif

<div class="page"></div>
<h2>Anexo 3. Acta de acuerdo</h2>
<p>En {{ $c['institution'] }}, la familia, el estudiante y la institución acuerdan los ajustes razonables descritos en este PIAR para el {{ mb_strtolower($c['academic_period']) }}, y asumen los siguientes compromisos:</p>
<h3>La institución</h3><ul>@foreach ($a3['commitments']['institution'] as $x)<li>{{ $x }}</li>@endforeach</ul>
<h3>La familia</h3><ul>@foreach ($a3['commitments']['family'] as $x)<li>{{ $x }}</li>@endforeach</ul>
<h3>El estudiante</h3><ul>@foreach ($a3['commitments']['student'] as $x)<li>{{ $x }}</li>@endforeach</ul>
<table style="margin-top:8px">
  <tr><th>Aprobó</th><td>{{ $p['reviewer'] ?? 'Pendiente de aprobación' }}@if($p['reviewed_at'] && $p['status'] === 'approved') · {{ $fmt($p['reviewed_at']) }}@endif</td></tr>
  <tr><th>Confirmación de la familia</th><td>{{ $p['family_ack_at'] ? 'Confirmado en la plataforma por '.$p['family_ack_by'].' el '.$fmt($p['family_ack_at']) : 'Pendiente' }}</td></tr>
</table>
<table class="sign">
  <tr>@foreach (array_slice($a3['participants'], 0, 3) as $pt)<td><div class="line">{{ $pt['name'] }}<br>{{ $pt['role'] }}</div></td>@endforeach</tr>
  @if (count($a3['participants']) > 3)<tr>@foreach (array_slice($a3['participants'], 3, 3) as $pt)<td><div class="line">{{ $pt['name'] }}<br>{{ $pt['role'] }}</div></td>@endforeach</tr>@endif
</table>
<p class="muted" style="margin-top:12px">Documento generado automáticamente por la plataforma a partir del diagnóstico registrado. Contiene datos de salud: su tratamiento está protegido por la Ley 1581 de 2012.</p>
</body>
</html>
