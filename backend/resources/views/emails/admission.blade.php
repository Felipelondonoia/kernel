<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px">
    <tr><td style="padding:20px 28px;background:#1f3a68;color:#ffffff;border-radius:8px 8px 0 0;font-size:15px;font-weight:bold">{{ $institution }}</td></tr>
    <tr><td style="padding:28px">
      <h1 style="margin:0 0 16px;font-size:20px;color:#1f3a68">{{ $title }}</h1>
      <p style="margin:0 0 12px;font-size:15px;line-height:1.5">{{ $greeting }}</p>
      @foreach ($lines as $line)
        <p style="margin:0 0 12px;font-size:15px;line-height:1.5">{{ $line }}</p>
      @endforeach
      @if ($actionUrl)
        <p style="margin:24px 0"><a href="{{ $actionUrl }}" style="background:#1f3a68;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-size:15px;display:inline-block">{{ $actionLabel }}</a></p>
        <p style="margin:0 0 12px;font-size:12px;color:#6b7280;line-height:1.5">Si el botón no abre, copie este enlace en el navegador:<br><span style="word-break:break-all">{{ $actionUrl }}</span></p>
      @endif
      <p style="margin:24px 0 0;font-size:12px;color:#6b7280;line-height:1.5">Este enlace es personal; no lo reenvíe. Si no esperaba este correo, ignórelo o comuníquese con la secretaría del colegio.</p>
    </td></tr>
  </table>
</body>
</html>
