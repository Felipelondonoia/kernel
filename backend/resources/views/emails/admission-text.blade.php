{{ $title }}

{{ $greeting }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($actionUrl)
{{ $actionLabel }}: {{ $actionUrl }}

@endif
Este enlace es personal; no lo reenvíe.
{{ $institution }}
