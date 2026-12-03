{{-- Miniatura da foto da peça. Tocar amplia (janela #foto-ampliada no layout, resources/js/app.js). Sem foto: quadrado vazio. --}}
@props(['url' => null, 'descricao' => '', 'tamanho' => 'h-16 w-16'])
@if ($url)
    <button type="button" data-ampliar="{{ $url }}" data-legenda="{{ $descricao }}" aria-label="Ampliar a foto: {{ $descricao }}"
        {{ $attributes->class([$tamanho, 'shrink-0 overflow-hidden rounded-md border border-linha bg-fundo focus-visible:outline-2']) }}>
        <img src="{{ $url }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
    </button>
@else
    <span {{ $attributes->class([$tamanho, 'flex shrink-0 items-center justify-center rounded-md border border-dashed border-linha bg-fundo text-xs text-suave']) }}
        title="Sem foto" aria-hidden="true">sem foto</span>
@endif
