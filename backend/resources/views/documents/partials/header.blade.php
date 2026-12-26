@php($i = $d['institution'])
<table class="header" style="border-bottom-color: {{ $i['color'] }}">
  <tr>
    <td>
      <h1 style="color: {{ $i['color'] }}">{{ $i['name'] }}</h1>
      <div class="small muted">
        @if ($i['legal_id'])NIT {{ $i['legal_id'] }} · @endif{{ $i['city'] }}@if ($i['address']) · {{ $i['address'] }}@endif
        @if ($i['phone']) · Tel. {{ $i['phone'] }}@endif @if ($i['email']) · {{ $i['email'] }}@endif
      </div>
    </td>
    <td style="text-align: right; width: 34%">
      <strong>{{ $title }}</strong><br>
      @if ($number)<span class="small">N.º {{ $number }}</span>@else<span class="small low">VISTA PREVIA</span>@endif
    </td>
  </tr>
</table>
@if ($preview)<div class="watermark">VISTA PREVIA<br>SIN VALIDEZ</div>@endif
@if ($revoked)<div class="watermark">ANULADO</div>@endif
