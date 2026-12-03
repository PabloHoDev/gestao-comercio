{{-- Filtros em chips com borda e contagem (como no protótipo): "Atrasadas (5)". Cada chip é um link (funciona sem
     JavaScript) e mantém os outros filtros na URL. itens: [[chave, nome, quantidade, url], ...] · atual: chave ativa. --}}
@props(['itens', 'atual' => '', 'rotulo' => 'Filtrar'])
<nav {{ $attributes->class('-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 sm:flex-wrap sm:overflow-visible') }} aria-label="{{ $rotulo }}">
    @foreach ($itens as [$chave, $nome, $qtd, $url])
        <a href="{{ $url }}" @class(['shrink-0 whitespace-nowrap rounded-full border px-3.5 py-1.5 text-sm',
            'border-primaria bg-primaria font-semibold text-white' => $atual === $chave,
            'border-linha bg-superficie text-titulo hover:border-primaria' => $atual !== $chave,
            'opacity-60' => $atual !== $chave && ! $qtd]) @if ($atual === $chave) aria-current="true" @endif>{{ $nome }}
            <span class="tabular-nums">({{ $qtd }})</span></a>
    @endforeach
</nav>
