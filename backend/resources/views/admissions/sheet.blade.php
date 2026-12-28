<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 1.5cm 1.6cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #111827; line-height: 1.35; }
  h1 { font-size: 14pt; margin: 0; }
  h2 { font-size: 10pt; margin: 14px 0 4px; padding: 4px 6px; background: #eef2f7; border-left: 3px solid #1e40af; }
  .muted { color: #6b7280; }
  table { border-collapse: collapse; width: 100%; }
  th, td { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; vertical-align: top; }
  th { background: #f3f4f6; font-size: 8pt; width: 24%; }
  .sign td { border: none; padding-top: 44px; width: 33%; }
  .line { border-top: 1px solid #111827; text-align: center; padding-top: 2px; font-size: 8pt; }
</style>
</head>
<body>
@php($s = $e->student)
@php($p = $s->person)
@php($g = $e->group)
@php($fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->translatedFormat('j \d\e F \d\e Y') : '—')
<h1>Hoja de matrícula</h1>
<div class="muted">{{ $institution->name }} · {{ $e->period->name }} · Matrícula del {{ $fmt($e->enrolled_at) }}</div>

<h2>Estudiante</h2>
<table>
  <tr><th>Nombre</th><td>{{ $p->full_name }}</td><th>Documento</th><td>{{ $p->document_type?->value }} {{ $p->document_number }}</td></tr>
  <tr><th>Fecha de nacimiento</th><td>{{ $fmt($p->birth_date) }}</td><th>Código</th><td>{{ $s->student_code }}</td></tr>
  <tr><th>Grado y grupo</th><td>{{ $g?->level?->name }} · {{ $g?->code }}</td><th>Sede y jornada</th><td>{{ $g?->campus?->name }} · {{ $g?->shift?->name }}</td></tr>
  <tr><th>Director de grupo</th><td>{{ $g?->homeroomTeacher?->person?->full_name ?? 'Por asignar' }}</td><th>EPS</th><td>{{ $s->profile?->health_insurer ?? '—' }}</td></tr>
  <tr><th>Dirección</th><td colspan="3">{{ $p->address ?? '—' }}</td></tr>
  <tr><th>Colegio anterior</th><td colspan="3">{{ $s->previous_school ?? '—' }}</td></tr>
</table>

<h2>Acudientes</h2>
<table>
  <tr><th style="width:auto">Nombre</th><th style="width:auto">Parentesco</th><th style="width:auto">Documento</th><th style="width:auto">Contacto</th></tr>
  @foreach ($s->guardians as $gd)
    <tr><td>{{ $gd->person->full_name }}@if($gd->pivot->is_primary) (principal)@endif</td><td>{{ $relationships[$gd->pivot->relationship] ?? $gd->pivot->relationship }}</td>
      <td>{{ $gd->person->document_type?->value }} {{ $gd->person->document_number }}</td><td>{{ $gd->person->mobile ?? $gd->person->phone ?? '—' }} @if($gd->person->email)· {{ $gd->person->email }}@endif</td></tr>
  @endforeach
</table>

<h2>Compromisos</h2>
<p>La familia y el estudiante conocen y aceptan el Manual de Convivencia y el Sistema Institucional de Evaluación de Estudiantes (SIEE), y se comprometen a acompañar el proceso formativo, asistir a las reuniones y citaciones, y mantener actualizados sus datos de contacto.</p>
<p>Los datos personales se tratan según la Ley 1581 de 2012, con la autorización otorgada por el acudiente, para fines académicos y administrativos de la institución.</p>

<table class="sign">
  <tr>
    <td><div class="line">Acudiente</div></td>
    <td><div class="line">Estudiante</div></td>
    <td><div class="line">Secretaría académica</div></td>
  </tr>
</table>
<p class="muted" style="margin-top:16px">Documento generado por la plataforma. Matrícula registrada el {{ $fmt($e->enrolled_at) }}.</p>
</body>
</html>
