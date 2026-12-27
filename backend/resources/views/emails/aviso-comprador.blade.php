<x-mail::message>
# {{ $titulo }}

{{ $texto }}

<x-mail::button :url="$url">
{{ $boton }}
</x-mail::button>

{{ $despedida }}<br>
CaféTrace Bolivia
</x-mail::message>
