{{-- Busca geral: um campo, resultados agrupados; tocar num resultado leva à tela já filtrada. Protótipo: busca da lateral. --}}
<x-painel titulo="Buscar">
    <form method="GET" action="{{ route('busca') }}" class="flex gap-2" role="search">
        <input name="q" value="{{ $q }}" type="search" autofocus autocomplete="off" aria-label="Buscar"
            placeholder="Cliente, nº da venda, peça, fornecedor, despesa…"
            class="min-w-0 flex-1 rounded-md border border-linha bg-superficie px-3 py-2.5 text-base" data-busca-geral>
        <button class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white">Buscar</button>
    </form>

    @if (mb_strlen($q) < 2)
        <p class="text-sm text-suave">Digite pelo menos 2 letras. Vale parte do nome, sem acento: “maria”, “V008”, “012345”, “brinco”, “cartão”.
            No computador, aperte <kbd class="rounded border border-linha px-1">/</kbd> ou <kbd class="rounded border border-linha px-1">Ctrl</kbd>+<kbd class="rounded border border-linha px-1">K</kbd> em qualquer tela.</p>
    @elseif ($grupos === [])
        <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nada encontrado para “{{ $q }}”. Tente só uma parte do nome.</p>
    @else
        @foreach ($grupos as $grupo => $itens)
            <section class="flex flex-col gap-2">
                <h2 class="font-serif text-xl text-titulo">{{ $grupo }} <span class="text-sm text-suave">({{ count($itens) }}{{ count($itens) >= \App\Services\Loja\Busca::LIMITE ? '+' : '' }})</span></h2>
                <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
                    @foreach ($itens as $i)
                        <li><a href="{{ $i->url }}" class="flex flex-col px-4 py-2.5 hover:bg-fundo">
                            <span class="font-medium text-titulo">{{ $i->titulo }}</span>
                            <span class="text-xs text-suave">{{ $i->detalhe }}</span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</x-painel>
