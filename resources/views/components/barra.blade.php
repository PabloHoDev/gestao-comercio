{{-- Barra horizontal em SVG (sem estilo inline: a CSP bloqueia). partes: [[valor, classe-do-fill], ...] · total: 100% da barra. --}}
@props(['partes', 'total' => null, 'altura' => 10])
@php
    $total = $total ?: max(1, collect($partes)->sum(fn ($p) => max(0, $p[0])));
    $x = 0;
@endphp
<svg viewBox="0 0 1000 {{ $altura }}" preserveAspectRatio="none" {{ $attributes->class('block h-2.5 w-full overflow-hidden rounded-full') }} aria-hidden="true">
    <rect width="1000" height="{{ $altura }}" class="fill-superficie-2" />
    @foreach ($partes as [$valor, $classe])
        @php $w = 1000 * min(1, max(0, $valor) / $total); @endphp
        <rect x="{{ $x }}" width="{{ $w }}" height="{{ $altura }}" class="{{ $classe }}" />
        @php $x += $w; @endphp
    @endforeach
</svg>
