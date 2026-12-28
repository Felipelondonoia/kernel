<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 1.5cm 1.6cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #111827; line-height: 1.35; }
  h1 { font-size: 14pt; margin: 0; }
  .muted { color: #6b7280; }
  table { border-collapse: collapse; width: 100%; }
  th, td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
  th { background: #f3f4f6; font-size: 8pt; }
  .num { text-align: right; white-space: nowrap; }
  .head td { border: none; padding: 0; }
  .total td { font-weight: bold; background: #f9fafb; }
  .void { color: #b91c1c; border: 2px solid #b91c1c; padding: 6px 10px; font-size: 12pt; font-weight: bold; text-align: center; margin: 10px 0; }
  .sign td { border: none; padding-top: 44px; width: 50%; }
  .line { border-top: 1px solid #111827; text-align: center; padding-top: 2px; font-size: 8pt; }
</style>
</head>
<body>
@php($money = fn ($v) => '$ '.number_format($v, 0, ',', '.'))
@php($fmt = fn ($d) => \Illuminate\Support\Carbon::parse($d)->locale('es')->translatedFormat('j \d\e F \d\e Y'))
<table class="head"><tr>
  <td><h1>{{ $institution->name }}</h1><div class="muted">NIT {{ $institution->legal_id ?? '—' }} · {{ $institution->address }} · {{ $institution->city }}</div></td>
  <td style="text-align:right"><div style="font-size:12pt; font-weight:bold">Recibo de caja</div><div style="font-size:12pt">{{ $p->number }}</div></td>
</tr></table>
@if($p->status === 'void')
  <div class="void">ANULADO — {{ $p->void_reason }}</div>
@endif
<table style="margin-top:14px">
  <tr><th style="width:22%">Recibimos de</th><td>Acudiente de {{ $s->person->full_name }}</td><th style="width:16%">Fecha de pago</th><td>{{ $fmt($p->paid_on) }}</td></tr>
  <tr><th>Estudiante</th><td>{{ $s->person->full_name }} · código {{ $s->student_code }}</td><th>Medio de pago</th><td>{{ $methods[$p->method] ?? $p->method }}@if($p->bank_reference) · ref. {{ $p->bank_reference }}@endif</td></tr>
</table>
<table style="margin-top:12px">
  <tr><th>Concepto</th><th class="num" style="width:22%">Valor aplicado</th></tr>
  @foreach($p->allocations as $a)
    <tr><td>{{ $a->charge?->description }}</td><td class="num">{{ $money($a->amount) }}</td></tr>
  @endforeach
  <tr class="total"><td>Total recibido</td><td class="num">{{ $money($p->amount) }}</td></tr>
</table>
<p class="muted" style="margin-top:10px">Saldo pendiente del estudiante a la fecha de expedición de esta copia: {{ $money($balance) }}.</p>
<table class="sign"><tr><td><div class="line">Recibió: {{ $p->receiver?->name ?? 'Tesorería' }}</div></td><td><div class="line">Tesorería</div></td></tr></table>
<p class="muted" style="font-size:7.5pt; margin-top:20px">Documento soporte de pago; no es factura electrónica. Generado por la plataforma el {{ now()->timezone($institution->timezone ?: 'America/Bogota')->format('d/m/Y H:i') }}.</p>
</body>
</html>
