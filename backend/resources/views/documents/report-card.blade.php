@php
  $title = $d['is_final'] ? 'Boletín final' : 'Boletín de periodo';
  $fmt = fn ($v) => $v === null ? '—' : number_format($v, $d['scale']['decimals'], ',', '');
  $low = fn ($v) => $v !== null && $v < $d['scale']['passing'];
  $levels = collect($d['scale']['levels'])->map(fn ($l) => $l['name'].' '.$fmt($l['min']).'–'.$fmt($l['max']))->implode(' · ');
  $groupLine = trim(($d['group']['level'] ?? '').' · '.$d['group']['code'].($d['group']['shift'] ? ' · Jornada '.mb_strtolower($d['group']['shift']) : ''), ' ·');
@endphp
@include('documents.partials.header', ['title' => $title])
<table class="info">
  <tr>
    <td class="k">Estudiante</td><td><strong>{{ $d['student']['sort_name'] }}</strong></td>
    <td class="k">Documento</td><td>{{ $d['student']['document_type'] }} {{ $d['student']['document_number'] }}</td>
  </tr>
  <tr>
    <td class="k">Grado / grupo</td><td>{{ $groupLine }}</td>
    <td class="k">Código</td><td>{{ $d['student']['code'] }}</td>
  </tr>
  <tr>
    <td class="k">Periodo</td><td>{{ $d['period']['name'] }} <span class="small muted">{{ \Carbon\Carbon::parse($d['period']['starts_on'])->format('d/m') }}–{{ \Carbon\Carbon::parse($d['period']['ends_on'])->format('d/m/Y') }}</span></td>
    <td class="k">Año</td><td>{{ $d['year'] }}</td>
  </tr>
  <tr><td class="k">Director(a) de grupo</td><td colspan="3">{{ $d['director'] ?? '—' }}</td></tr>
</table>

<h2>Valoraciones</h2>
<table class="grid">
  <thead>
    <tr>
      <th>Área / asignatura</th>
      <th class="n">IH</th>
      @foreach ($d['periods'] as $p)<th class="n" style="white-space: nowrap">{{ $p['short'] }}<br><span style="font-weight: normal">{{ rtrim(rtrim(number_format($p['weight'], 1, ',', ''), '0'), ',') }}%</span></th>@endforeach
      <th>Desempeño</th>
      <th class="n">Fallas</th>
      @if ($d['is_final'])<th class="n">Def.</th><th>Desempeño final</th>@endif
    </tr>
  </thead>
  <tbody>
    @foreach ($d['subjects'] as $s)
      <tr>
        <td><strong>{{ $s['name'] }}</strong><div class="small muted">{{ $s['teacher'] }}</div></td>
        <td class="n">{{ $s['hours'] !== null ? rtrim(rtrim(number_format((float) $s['hours'], 1, ',', ''), '0'), ',') : '' }}</td>
        @foreach ($s['scores'] as $i => $v)
          <td class="n {{ $low($v) ? 'low' : '' }}" @if ($i === count($s['scores']) - 1) style="font-weight: bold" @endif>{{ $fmt($v) }}</td>
        @endforeach
        <td>{{ $s['level'] ?? '—' }}</td>
        <td class="n">{{ $s['absences'] + $s['excused'] }}@if ($s['excused']) <span class="small muted">({{ $s['excused'] }} J)</span>@endif</td>
        @if ($d['is_final'])
          <td class="n {{ $low($s['final']['score']) ? 'low' : '' }}"><strong>{{ $fmt($s['final']['score']) }}</strong></td>
          <td>{{ $s['final']['level'] ?? '—' }}@if ($s['final']['passes'] === false) <span class="low">· No aprobada</span>@endif</td>
        @endif
      </tr>
    @endforeach
  </tbody>
</table>
<table style="margin-top: 6px" class="small">
  <tr>
    <td>Promedio del periodo: <strong>{{ $fmt($d['average']) }}</strong>{{ $d['average_level'] ? ' ('.$d['average_level'].')' : '' }}
      @if ($d['failed']) · <span class="low">{{ $d['failed'] }} {{ $d['failed'] === 1 ? 'asignatura' : 'asignaturas' }} con desempeño bajo</span>@endif</td>
    <td style="text-align: right" class="muted">Fallas: inasistencias del periodo; (J) justificadas.</td>
  </tr>
</table>

<h2>Observaciones del director de grupo</h2>
<div class="box">{!! nl2br(e($d['comment'] ?? 'Sin observaciones.')) !!}</div>

<p class="small muted" style="margin-top: 8px">
  Escala de valoración ({{ $fmt($d['scale']['min']) }} a {{ $fmt($d['scale']['max']) }}; aprueba con {{ $fmt($d['scale']['passing']) }}):
  {{ $levels }} — Decreto 1290 de 2009.
</p>

<table class="footer" style="margin-top: 12px">
  <tr>
    <td style="width: 30%"><div class="sign" style="width: 190px">{{ $d['director'] ?? 'Director(a) de grupo' }}<br><span class="muted">Director(a) de grupo</span></div></td>
    <td style="width: 26%"><div class="sign" style="width: 160px">Rectoría</div></td>
    <td>
      @if ($code)
      <table><tr>
        <td style="width: 66px"><img src="{{ $qr }}" style="width: 62px; height: 62px" alt="QR"></td>
        <td class="small" style="font-size: 7pt">
          <strong>Verifique este boletín</strong><br>{{ $url }}<br>
          Código <strong>{{ $code }}</strong><br>
          Emitido {{ \Carbon\Carbon::parse($d['issued_at'])->timezone($d['institution']['timezone'] ?? 'America/Bogota')->format('d/m/Y h:i a') }}
        </td>
      </tr></table>
      @endif
    </td>
  </tr>
</table>
