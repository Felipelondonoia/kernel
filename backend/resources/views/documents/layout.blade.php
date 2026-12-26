<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 1.2cm 1.5cm 1.2cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #111827; }
  .page { position: relative; }
  .page + .page { page-break-before: always; }
  h1 { font-size: 13pt; margin: 0; }
  h2 { font-size: 10.5pt; margin: 10px 0 5px; }
  .muted { color: #6b7280; }
  .small { font-size: 8pt; }
  .header { border-bottom: 2px solid #1D4ED8; padding-bottom: 8px; margin-bottom: 10px; }
  .header td { vertical-align: top; }
  table { border-collapse: collapse; width: 100%; }
  .grid th, .grid td { border: 1px solid #d1d5db; padding: 2px 5px; }
  .grid th { background: #f3f4f6; font-size: 8pt; text-transform: uppercase; text-align: left; }
  .grid td.n, .grid th.n { text-align: center; }
  .info td { padding: 2px 6px 2px 0; }
  .info .k { color: #6b7280; font-size: 8pt; text-transform: uppercase; width: 1%; white-space: nowrap; }
  .low { color: #b91c1c; font-weight: bold; }
  .box { border: 1px solid #d1d5db; padding: 8px; min-height: 40px; }
  .footer { margin-top: 14px; }
  .footer td { vertical-align: bottom; }
  .sign { border-top: 1px solid #111827; width: 220px; padding-top: 3px; text-align: center; font-size: 8.5pt; }
  .watermark { position: fixed; top: 38%; left: 0; width: 100%; text-align: center; font-size: 46pt; color: #f5d0d0; transform: rotate(-30deg); }
  .letter { font-size: 11pt; line-height: 1.6; text-align: justify; }
</style>
</head>
<body>
@foreach ($pages as $p)
  <div class="page">@include($p['view'], $p['data'])</div>
@endforeach
</body>
</html>
