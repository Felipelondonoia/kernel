@php
  $tz = $d['institution']['timezone'] ?? 'America/Bogota';
  $date = \Carbon\Carbon::parse($d['issued_at'])->timezone($tz)->locale('es')->translatedFormat('j \d\e F \d\e Y');
  $cut = \Carbon\Carbon::parse($d['cut_off'])->locale('es')->translatedFormat('j \d\e F \d\e Y');
@endphp
@include('documents.partials.header', ['title' => 'Paz y salvo'])
<p style="text-align: center; margin: 26px 0 18px; font-size: 12pt"><strong>{{ mb_strtoupper($d['institution']['name']) }}</strong><br><span class="muted">TESORERÍA · HACE CONSTAR</span></p>
<p class="letter">
  Que <strong>{{ $d['student']['name'] }}</strong>, identificado(a) con {{ $d['student']['document_type'] }} N.º {{ $d['student']['document_number'] }},
  código estudiantil {{ $d['student']['code'] }}@if($d['group']), del grado {{ $d['group']['level'] }} (grupo {{ $d['group']['code'] }})@endif,
  se encuentra <strong>a paz y salvo</strong> con la institución por todo concepto de matrícula, pensiones y servicios causados hasta el {{ $cut }}.
</p>
@if(! empty($d['upcoming']))
<p class="letter muted" style="font-size: 9pt">Este documento no incluye las cuotas que vencen después de esa fecha.</p>
@endif
<p class="letter">Se expide a solicitud del interesado en {{ $d['institution']['city'] }}, el {{ $date }}.</p>
<table class="footer" style="margin-top: 70px"><tr><td><div class="sign">Tesorería</div></td><td><div class="sign">Rectoría</div></td></tr></table>
@include('documents.partials.verify')
