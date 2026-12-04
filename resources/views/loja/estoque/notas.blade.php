{{-- Notas fiscais e peças avulsas (com "Apagar") e os últimos ajustes de estoque (com "Apagar"). --}}
<x-painel titulo="Notas e ajustes" aba="estoque" :voltar="route('estoque.index')">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('estoque.notas.create') }}" class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Nota fiscal</a>
        <a href="{{ route('estoque.avulsa.create') }}" class="rounded-md border border-primaria px-4 py-2.5 text-sm font-semibold text-primaria hover:opacity-90">+ Peça avulsa (sem nota)</a>
    </div>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Notas fiscais e peças avulsas</h2>
        <ul class="flex flex-col gap-2">
            @forelse ($notas as $n)
                <li @class(['flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3', 'opacity-60' => $n->cancelada_em])>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold text-titulo">{{ $n->rotulo() }} · {{ $n->fornecedor->nome }}</span>
                        <span @class(['tabular-nums', 'line-through' => $n->cancelada_em])>{{ Dinheiro::reais($n->valor) }}</span>
                    </div>
                    <p class="text-sm text-suave">{{ Dinheiro::data($n->emissao->toDateString()) }} · {{ $n->itens->sum('quantidade') }} peça(s) ·
                        {{ $n->paga_por === 'dono' ? 'paga pelo dono (investimento)' : 'paga pela loja (saiu do caixa)' }}</p>
                    <details>
                        <summary class="cursor-pointer list-none text-sm text-primaria">Ver as peças</summary>
                        <ul class="mt-1 text-sm text-texto">
                            @foreach ($n->itens as $i)
                                <li>{{ $i->quantidade }}x {{ $i->produto->codigo }} · {{ $i->produto->descricao }} · {{ Dinheiro::reais($i->custo_unitario) }}</li>
                            @endforeach
                        </ul>
                    </details>
                    @if ($n->cancelada_em)
                        <span class="text-xs text-suave">Apagada: {{ $n->motivo_cancelamento }}</span>
                    @else
                        <x-apagar :acao="route('estoque.notas.apagar', $n)" :rotulo="$n->avulsa ? 'Apagar peça avulsa' : 'Apagar nota'" aviso="As peças desta nota saem do estoque (só se nenhuma já tiver sido vendida)." />
                    @endif
                </li>
            @empty
                <li class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhuma nota lançada.</li>
            @endforelse
        </ul>
    </section>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Ajustes de estoque</h2>
        <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
            @forelse ($ajustes as $a)
                <li class="flex flex-col gap-1 px-4 py-2.5 text-sm">
                    <span>{{ Dinheiro::data($a->data->toDateString()) }} · {{ $a->quantidade }}x {{ $a->produto->descricao }} ·
                        {{ \App\Services\Loja\Notas::MOTIVOS_AJUSTE[$a->motivo] ?? $a->motivo }}</span>
                    <x-apagar :acao="route('estoque.ajustes.apagar', $a)" rotulo="Apagar" aviso="A peça volta ao estoque." />
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-suave">Nenhum ajuste.</li>
            @endforelse
        </ul>
    </section>
</x-painel>
