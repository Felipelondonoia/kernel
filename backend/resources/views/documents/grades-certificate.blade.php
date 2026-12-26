@php
  $title = $d['complete'] ? 'Certificado de notas' : 'Certificado parcial de notas';
  $fmt = fn ($v) => $v === null ? '—' : number_format($v, $d['scale']['decimals'], ',', '');
  $dest = $d['purpose'] ? 'con destino a: '.$d['purpose'].', ' : '';
  $date = \Carbon\Carbon::parse($d['issued_at'])->timezone($d['institution']['timezone'] ?? 'America/Bogota')->locale('es')->translatedFormat('j \d\e F \d\e Y');
  $levels = collect($d['scale']['levels'])->map(fn ($l) => $l['name'].' '.$fmt($l['min']).'–'.$fmt($l['max']))->implode(' · ');
@endphp
@include('documents.partials.header', ['title' => $title])
<p style="text-align: center; margin: 14px 0 10px"><strong>{{ mb_strtoupper($d['institution']['name']) }}</strong><br><span class="muted">CERTIFICA</span></p>
<p class="letter" style="font-size: 10pt">
  Que <strong>{{ $d['student']['name'] }}</strong>, identificado(a) con {{ $d['student']['document_type'] }} N.º {{ $d['student']['document_number'] }},
  cursó en esta institución el grado <strong>{{ $d['group']['level'] }}</strong> (grupo {{ $d['group']['code'] }}) durante el {{ mb_strtolower($d['year']) }},
  con las siguientes valoraciones{{ $d['complete'] ? '' : ' correspondientes a los periodos cerrados a la fecha' }}:
</p>
<table class="grid">
  <thead>
    <tr>
      <th>Área / asignatura</th><th class="n">IH</th>
      @foreach ($d['periods'] as $p)<th class="n">{{ $p['short'] }}</th>@endforeach
      @if ($d['complete'])<th class="n">Definitiva</th><th>Desempeño</th>@endif
    </tr>
  </thead>
  <tbody>
    @foreach ($d['subjects'] as $s)
      <tr>
        <td>{{ $s['name'] }}<div class="small muted">{{ $s['area'] }}</div></td>
        <td class="n">{{ $s['hours'] !== null ? rtrim(rtrim(number_format((float) $s['hours'], 1, ',', ''), '0'), ',') : '' }}</td>
        @foreach ($s['scores'] as $v)<td class="n">{{ $fmt($v) }}</td>@endforeach
        @if ($d['complete'])<td class="n"><strong>{{ $fmt($s['final']['score']) }}</strong></td><td>{{ $s['final']['level'] ?? '—' }}</td>@endif
      </tr>
    @endforeach
  </tbody>
</table>
<p class="small muted" style="margin-top: 6px">
  Escala: {{ $levels }}. Aprueba con {{ $fmt($d['scale']['passing']) }}.
  @unless ($d['complete'])<br><strong>Certificado parcial:</strong> el año lectivo no ha terminado; no incluye notas definitivas.@endunless
</p>
<p class="letter" style="font-size: 10pt">Se expide {{ $dest }}en {{ $d['institution']['city'] }}, el {{ $date }}.</p>
<table class="footer" style="margin-top: 50px"><tr><td><div class="sign">Secretaría académica</div></td><td><div class="sign">Rectoría</div></td></tr></table>
@include('documents.partials.verify')
