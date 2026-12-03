{{-- Número em destaque (cartão do início e dos resumos). --}}
@props(['rotulo', 'valor', 'nota' => null, 'tom' => 'primaria'])
<div {{ $attributes->class('flex min-w-0 flex-col gap-0.5 rounded-md border border-linha bg-superficie px-4 py-3') }}>
    <span class="text-xs uppercase tracking-wider text-suave">{{ $rotulo }}</span>
    <span @class(['font-serif text-2xl font-semibold tabular-nums', 'text-primaria' => $tom === 'primaria', 'text-ruim' => $tom === 'ruim',
        'text-ok' => $tom === 'ok', 'text-titulo' => $tom === 'titulo'])>{{ $valor }}</span>
    @if ($nota)
        <span class="text-xs text-suave">{{ $nota }}</span>
    @endif
</div>
