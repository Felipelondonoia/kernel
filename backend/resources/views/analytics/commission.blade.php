<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 1cm 1.2cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #111827; }
  h1 { font-size: 12pt; margin: 0; }
  .muted { color: #6b7280; }
  table { border-collapse: collapse; width: 100%; margin-top: 8px; }
  th, td { border: 1px solid #d1d5db; padding: 2px 3px; }
  th { background: #f3f4f6; font-size: 6.5pt; text-transform: uppercase; }
  td.n { text-align: center; }
  .low { color: #b91c1c; font-weight: bold; }
  tfoot td { background: #f9fafb; font-weight: bold; }
  .note { margin-top: 6px; font-size: 7pt; }
  .sign td { border: none; padding-top: 34px; }
  .line { border-top: 1px solid #111827; width: 200px; text-align: center; padding-top: 2px; }
</style>
</head>
<body>
@php($dec = $data['scale']['decimals'])
@php($f = fn ($v) => $v === null ? '—' : number_format((float) $v, $dec, ',', '.'))
<h1>{{ $title }}</h1>
<div class="muted">{{ $institution }} · Grupo {{ $data['group']['code'] }} ({{ $data['group']['level'] }}) · Director de grupo: {{ $data['group']['homeroom_teacher'] ?? 'sin asignar' }}</div>
@if ($data['projection'])<div class="note"><strong>Proyección:</strong> hay cortes abiertos; las notas pueden cambiar.</div>@endif
<table>
  <thead>
    <tr>
      <th>#</th><th style="text-align:left">Estudiante</th>
      @foreach ($data['subjects'] as $s)<th>{{ $s['name'] }}</th>@endforeach
      <th>Prom.</th><th>En Bajo</th>@if ($data['final'])<th>Estado</th>@endif
    </tr>
  </thead>
  <tbody>
    @foreach ($data['students'] as $st)
      <tr>
        <td class="n">{{ $st['rank'] ?? '—' }}</td>
        <td>{{ $st['student'] }}</td>
        @foreach ($data['subjects'] as $s)
          @php($v = $st['scores'][$s['offering_id']] ?? null)
          <td class="n {{ $v !== null && $v < $data['rule']['passing_score'] ? 'low' : '' }}">{{ $f($v) }}</td>
        @endforeach
        <td class="n">{{ $f($st['average']) }}</td>
        <td class="n {{ $st['failing'] > 0 ? 'low' : '' }}">{{ $st['failing'] }}</td>
        @if ($data['final'])<td>{{ $st['status_label'] }}</td>@endif
      </tr>
    @endforeach
  </tbody>
  <tfoot>
    <tr><td></td><td>Promedio del grupo</td>@foreach ($data['by_subject'] as $b)<td class="n">{{ $f($b['average']) }}</td>@endforeach<td colspan="{{ $data['final'] ? 3 : 2 }}"></td></tr>
    <tr><td></td><td>Estudiantes en Bajo</td>@foreach ($data['by_subject'] as $b)<td class="n">{{ $b['failing'] }}</td>@endforeach<td colspan="{{ $data['final'] ? 3 : 2 }}"></td></tr>
  </tfoot>
</table>
<div class="note">
  {{ $data['summary']['students'] }} estudiantes · {{ $data['summary']['with_failing'] }} con al menos una asignatura en Bajo
  @if ($data['final']) · Promovidos: {{ $data['summary']['promoted'] }} · Pendientes de nivelación: {{ $data['summary']['pending'] }} · No promovidos: {{ $data['summary']['not_promoted'] }}
  (regla: no es promovido quien pierde {{ $data['rule']['fail_year_subjects'] }} o más asignaturas)@endif
</div>
<table class="sign"><tr><td><div class="line">Rectoría</div></td><td><div class="line">Coordinación académica</div></td><td><div class="line">Director de grupo</div></td></tr></table>
<div class="note muted">Generado el {{ now()->format('d/m/Y H:i') }}.</div>
</body>
</html>
