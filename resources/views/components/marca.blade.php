{{-- Marca da loja (nome e descritor em config/loja.php). Inteira nas telas de acesso; compacta = menor, para espaços
     pequenos. --}}
@props(['compacta' => false])
<div {{ $attributes->class('text-center') }}>
    <x-monograma :titulo="'Monograma '.config('loja.marca.de')" :class="$compacta ? 'mx-auto w-12 text-titulo' : 'mx-auto w-20 text-titulo'" />
    <p @class(['font-serif tracking-[0.06em] text-titulo', 'mt-3 text-xl' => $compacta, 'mt-4 text-3xl' => ! $compacta])>{{ config('loja.nome') }}</p>
    <p class="mt-1 text-[11px] uppercase tracking-[0.32em] text-suave">{{ config('loja.descritor') }}</p>
</div>
