{{-- Modo demonstração (LOJA_DEMO=true): aviso no topo de todas as telas. --}}
@if (\App\Support\Demo::ligada())
    <p role="note" class="border-b border-detalhe/40 bg-detalhe/15 px-4 py-1.5 text-center text-xs text-titulo sm:text-sm">
        <strong class="font-semibold">Demonstração</strong> com dados fictícios {{ config('loja.marca.de') }}. Fique à vontade:
        tudo volta ao original toda madrugada.
    </p>
@endif
