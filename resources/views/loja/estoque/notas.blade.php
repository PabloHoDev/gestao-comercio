{{-- Notas fiscais e peças avulsas (com "Apagar" e troca com o fornecedor) e os últimos ajustes de estoque (com "Apagar"). --}}
<x-painel titulo="Notas e ajustes" aba="estoque" :voltar="route('estoque.index')">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('estoque.notas.create') }}" class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Nota fiscal</a>
        <a href="{{ route('estoque.notas.importar') }}" class="rounded-md border border-primaria px-4 py-2.5 text-sm font-semibold text-primaria hover:opacity-90">+ Importar XML da NF-e</a>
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
                    @foreach ($n->trocas as $t)
                        <div @class(['flex flex-col gap-1 rounded-md border border-linha px-3 py-2 text-sm', 'opacity-60' => $t->estornado_em])>
                            <span>Troca com o fornecedor em {{ Dinheiro::data($t->data->toDateString()) }}: {{ $t->quantidade }}x
                                {{ $t->saiu->codigo }} voltou, {{ $t->entrou->codigo }} · {{ $t->entrou->descricao }} entrou
                                (custo {{ Dinheiro::reais($t->custo_unitario) }})</span>
                            @if ($t->estornado_em)
                                <span class="text-xs text-suave">Desfeita: {{ $t->motivo_estorno }}</span>
                            @else
                                <x-apagar :acao="route('estoque.trocas.desfazer', $t)" rotulo="Desfazer troca"
                                    aviso="A peça devolvida volta ao estoque e a nova sai (só se ela ainda não tiver sido vendida)." />
                            @endif
                        </div>
                    @endforeach
                    @unless ($n->cancelada_em)
                        <details>
                            <summary class="cursor-pointer list-none text-sm text-primaria">Trocar peça com o fornecedor</summary>
                            <form method="POST" action="{{ route('estoque.trocas.store', $n) }}" class="mt-2 grid gap-2 rounded-md border border-linha p-3 sm:grid-cols-2">
                                @csrf
                                <p class="text-xs text-suave sm:col-span-2">A peça desta nota volta ao fornecedor e outra entra no lugar, com o mesmo custo. Não mexe no caixa.</p>
                                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                                    <span class="font-medium text-titulo">Peça que volta</span>
                                    <select name="produto_saiu_id" required class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                                        @foreach ($n->itens as $i)
                                            <option value="{{ $i->produto_id }}">{{ $i->produto->codigo }} · {{ $i->produto->descricao }} ({{ $i->quantidade }} na nota)</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium text-titulo">Quantidade</span>
                                    <input type="number" name="quantidade" min="1" value="1" required class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium text-titulo">Data da troca</span>
                                    <input type="date" name="data" value="{{ $hoje }}" required class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium text-titulo">Código da peça que entra</span>
                                    <input name="codigo" required maxlength="30" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium text-titulo">Tipo (só peça nova)</span>
                                    <select name="tipo" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                                        <option value="">Escolha</option>
                                        @foreach ($tipos as $v => $nome)
                                            <option value="{{ $v }}">{{ $nome }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                                    <span class="font-medium text-titulo">Descrição (só peça nova)</span>
                                    <input name="descricao" maxlength="200" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                                    <span class="font-medium text-titulo">Observação (opcional)</span>
                                    <input name="observacao" maxlength="500" placeholder="Ex.: veio com defeito no fecho" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <button type="submit" class="self-start rounded-md bg-primaria px-4 py-2 text-sm font-semibold text-white hover:opacity-90">Lançar troca</button>
                            </form>
                        </details>
                    @endunless
                    @if ($n->cancelada_em)
                        <span class="text-xs text-suave">Apagada: {{ $n->motivo_cancelamento }}</span>
                    @else
                        <x-apagar :acao="route('estoque.notas.apagar', $n)" :rotulo="$n->avulsa ? 'Apagar peça avulsa' : 'Apagar nota'" aviso="As peças desta nota saem do estoque (só se nenhuma já tiver sido vendida e sem troca ativa)." />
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
