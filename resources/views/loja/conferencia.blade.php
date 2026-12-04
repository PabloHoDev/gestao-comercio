{{-- Conferência dos registros (só admin): as mesmas verificações do comando loja:conferir, que roda toda madrugada.
     Só lê; cada item leva à tela onde se corrige (apagar com motivo, ajuste, lançamento). Sem nome de cliente. --}}
<x-painel titulo="Conferência" :voltar="route('configuracoes')" :tem-titulo="true">
    <section>
        <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Configurações</p>
        <h1 class="font-serif text-3xl text-titulo">Conferência dos registros</h1>
        <p class="text-sm text-suave">Confere se vendas, parcelas, pagamentos, estoque, caixa e auditoria fecham entre si. Roda sozinha toda
            madrugada; aqui o resultado é de agora.</p>
    </section>

    @if ($resumo->erros)
        <x-aviso>{{ $resumo->erros }} {{ $resumo->erros === 1 ? 'verificação encontrou' : 'verificações encontraram' }} dado que não fecha.
            Abra os itens abaixo para corrigir.</x-aviso>
    @elseif ($resumo->atencoes)
        <x-aviso tipo="ok">Nenhum erro. {{ $resumo->atencoes }} {{ $resumo->atencoes === 1 ? 'ponto' : 'pontos' }} para olhar.</x-aviso>
    @else
        <x-aviso tipo="ok">Tudo confere.</x-aviso>
    @endif

    <ul class="flex flex-col gap-2">
        @foreach ($verificacoes as $v)
            @php $falhou = $v->total > 0; @endphp
            <li @class(['rounded-md border bg-superficie px-4 py-3', 'border-ruim/40' => $falhou && $v->gravidade === 'erro',
                'border-atencao/40' => $falhou && $v->gravidade !== 'erro', 'border-linha' => ! $falhou])>
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-titulo">{{ $v->titulo }}</p>
                        <p class="text-xs text-suave">{{ $v->explicacao }}</p>
                    </div>
                    <span @class(['shrink-0 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        'bg-ok/10 text-ok' => ! $falhou,
                        'bg-ruim/10 text-ruim' => $falhou && $v->gravidade === 'erro',
                        'bg-atencao/15 text-atencao' => $falhou && $v->gravidade !== 'erro'])>
                        {{ $falhou ? $v->total.' '.($v->gravidade === 'erro' ? 'com erro' : 'para olhar') : 'Confere' }}</span>
                </div>
                @if ($falhou)
                    <ul class="mt-2 flex flex-col gap-1 text-sm">
                        @foreach ($v->itens as $item)
                            <li>
                                @if ($item->url)
                                    <a href="{{ $item->url }}" class="text-primaria underline-offset-4 hover:underline">{{ $item->texto }}</a>
                                @else
                                    {{ $item->texto }}
                                @endif
                            </li>
                        @endforeach
                        @if ($v->total > count($v->itens))
                            <li class="text-xs text-suave">e mais {{ $v->total - count($v->itens) }}.</li>
                        @endif
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>
</x-painel>
