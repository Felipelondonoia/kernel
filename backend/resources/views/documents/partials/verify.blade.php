@if ($code)
<table style="margin-top: 14px">
  <tr>
    <td style="width: 90px"><img src="{{ $qr }}" style="width: 82px; height: 82px" alt="QR"></td>
    <td class="small">
      <strong>Verificación del documento</strong><br>
      Escanee el código QR o ingrese a <span style="color: #1d4ed8">{{ $url }}</span><br>
      Código de verificación: <strong>{{ $code }}</strong> · Emitido el {{ \Carbon\Carbon::parse($d['issued_at'])->timezone($d['institution']['timezone'] ?? 'America/Bogota')->format('d/m/Y h:i a') }}<br>
      <span class="muted">Documento generado electrónicamente. Su autenticidad se confirma en la dirección anterior.</span>
    </td>
  </tr>
</table>
@endif
