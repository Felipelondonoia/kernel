@php
  $title = 'Constancia de estudio';
  $tz = $d['institution']['timezone'] ?? 'America/Bogota';
  $where = collect([
      $d['group']['shift'] ? 'jornada '.mb_strtolower($d['group']['shift']) : null,
      $d['group']['campus'] ? (str_starts_with(mb_strtolower($d['group']['campus']), 'sede') ? mb_strtolower(mb_substr($d['group']['campus'], 0, 1)).mb_substr($d['group']['campus'], 1) : 'sede '.$d['group']['campus']) : null,
  ])->filter()->implode(', ');
  $since = $d['enrolled_at'] ? ', con matrícula desde el '.\Carbon\Carbon::parse($d['enrolled_at'])->locale('es')->translatedFormat('j \d\e F \d\e Y') : '';
  $dest = $d['purpose'] ? 'con destino a: '.$d['purpose'].',' : 'a solicitud del interesado,';
  $date = \Carbon\Carbon::parse($d['issued_at'])->timezone($tz)->locale('es')->translatedFormat('j \d\e F \d\e Y');
@endphp
@include('documents.partials.header', ['title' => $title])
<p style="text-align: center; margin: 26px 0 18px; font-size: 12pt"><strong>{{ mb_strtoupper($d['institution']['name']) }}</strong><br><span class="muted">HACE CONSTAR</span></p>
<p class="letter">
  Que <strong>{{ $d['student']['name'] }}</strong>, identificado(a) con {{ $d['student']['document_type'] }} N.º {{ $d['student']['document_number'] }},
  código estudiantil {{ $d['student']['code'] }}, se encuentra matriculado(a) en esta institución y cursa el grado
  <strong>{{ $d['group']['level'] }}</strong> (grupo {{ $d['group']['code'] }}){{ $where ? ', '.$where : '' }},
  durante el {{ mb_strtolower($d['year']) }}{{ $since }}.
</p>
<p class="letter">La presente constancia se expide {{ $dest }} en {{ $d['institution']['city'] }}, el {{ $date }}.</p>
<table class="footer" style="margin-top: 70px"><tr><td><div class="sign">Secretaría académica</div></td><td><div class="sign">Rectoría</div></td></tr></table>
@include('documents.partials.verify')
