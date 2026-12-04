{{-- Ficha da venda: valores, parcelas com "Dar baixa", recebimentos (com "Apagar"), resumo no formato da loja e "Apagar venda". --}}
@php
    $pagas = $situacao ? collect($situacao->parcelas)->where('situacao', 'paga')->count() : 0;
    $parcelasTexto = $venda->parcelas > 1 ? $venda->parcelas.'x de '.number_format((float) $venda->valor / $venda->parcelas, 2, ',', '.') : 'à vista';
    $resumo = implode("\n", array_filter([
        'Cliente : '.$venda->cliente->nome,
        'Venda : '.$venda->codigo.' · '.Dinheiro::data($venda->data_compra->toDateString()),
        'Peças : '.$venda->itens->map(fn ($i) => ($i->quantidade > 1 ? $i->quantidade.'x ' : '').($i->produto?->descricao ?? $i->descricao))->implode(', '),
        'Valor : '.Dinheiro::reais($venda->valor).' · '.\App\Services\Loja\Vendas::FORMAS[$venda->forma],
        'Parcelamento : '.$parcelasTexto,
        $situacao ? 'Pagamentos : '.($situacao->falta <= 0 ? 'quitada' : str_pad((string) $pagas, 2, '0', STR_PAD_LEFT).' '.($pagas === 1 ? 'parcela paga' : 'parcelas pagas').' · falta '.Dinheiro::reais($situacao->falta, true)) : null,
    ]));
@endphp
<x-painel :titulo="'Venda '.$venda->codigo" aba="vendas" :voltar="route('vendas.index')" :tem-titulo="true">
    @if ($venda->cancelada_em)
        <x-aviso>Venda apagada em {{ $venda->cancelada_em->timezone(Dinheiro::FUSO)->format('d/m/Y') }}: {{ $venda->motivo_cancelamento }}</x-aviso>
    @endif

    <section class="flex flex-col gap-1">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-serif text-3xl text-titulo">{{ $venda->cliente->nome }}</h1>
            @if ($situacao) <x-situacao :valor="$situacao->situacao" /> @endif
        </div>
        <p class="text-sm text-suave"><b class="text-titulo">{{ $venda->codigo }}</b> · {{ Dinheiro::data($venda->data_compra->toDateString()) }} · {{ \App\Services\Loja\Vendas::FORMAS[$venda->forma] }}
            @if ($venda->parcelas > 1) em {{ $venda->parcelas }}x @endif
            @if ($venda->campanha) · <span class="text-ok">{{ $venda->campanha->nome }}</span> @endif
            @if ($venda->cliente->whatsapp) · WhatsApp {{ $venda->cliente->whatsapp }} @endif</p>
    </section>

    @if ($situacao)
        <div class="grid grid-cols-3 gap-2">
            <x-numero rotulo="Valor" :valor="Dinheiro::reais($situacao->valor, true)" />
            <x-numero rotulo="Recebido" :valor="Dinheiro::reais($situacao->recebido, true)" tom="ok" />
            <x-numero rotulo="Falta" :valor="Dinheiro::reais($situacao->falta, true)" :tom="$situacao->atraso > 0 ? 'ruim' : 'titulo'" />
        </div>
    @endif

    @if ($venda->observacao)
        <section class="rounded-md border border-linha bg-superficie px-4 py-3 text-sm">
            <h2 class="text-xs uppercase tracking-wider text-suave">Observações</h2>
            <p class="mt-1 whitespace-pre-line">{{ $venda->observacao }}</p>
        </section>
    @endif

    @if ($pecasTroca->isNotEmpty())
        <datalist id="pecas-troca">
            @foreach ($pecasTroca as $p)
                <option value="{{ $p->codigo }}">{{ $p->descricao }} ({{ $p->saldo }} un.)</option>
            @endforeach
        </datalist>
    @endif
    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Peças</h2>
        <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
            @foreach ($venda->itens as $i)
                <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                    @if ($i->produto) <x-foto-peca :url="\App\Services\Loja\Fotos::url($i->produto)" :descricao="$i->produto->descricao" tamanho="h-12 w-12" /> @endif
                    <span class="min-w-0 flex-1">{{ $i->quantidade > 1 ? $i->quantidade.'x ' : '' }}{{ $i->produto?->descricao ?? $i->descricao }}
                        @if ($i->produto) <span class="text-xs text-suave">· {{ $i->produto->codigo }}</span> @endif</span>
                    <span class="whitespace-nowrap tabular-nums">{{ Dinheiro::reais($i->preco_unitario) }}</span>
                </li>
                @if ($i->produto_id && $pecasTroca->isNotEmpty())
                    <li class="px-4 pb-3 text-sm">
                        <details>
                            <summary class="cursor-pointer list-none font-medium text-primaria">Trocar esta peça</summary>
                            <form method="POST" action="{{ route('vendas.trocas.store', $i) }}" class="mt-2 grid gap-2 sm:grid-cols-2">
                                @csrf
                                <p class="text-xs text-suave sm:col-span-2">A peça devolvida volta ao estoque e a nova sai. A nova vale o preço de hoje
                                    ({{ $i->tabela_preco === 'cartao' ? 'cartão' : 'Pix' }}, como nesta venda); a devolvida vale {{ Dinheiro::reais($i->preco_unitario) }}.
                                    A diferença é acertada agora no caixa. A venda não muda.</p>
                                <label class="flex flex-col gap-1 sm:col-span-2">
                                    <span class="font-medium text-titulo">Peça nova (código)</span>
                                    <input name="codigo" required maxlength="30" list="pecas-troca" autocomplete="off" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1">
                                    <span class="font-medium text-titulo">Quantidade</span>
                                    <input type="number" name="quantidade" min="1" max="{{ $i->quantidade }}" value="1" required class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1">
                                    <span class="font-medium text-titulo">Data da troca</span>
                                    <input type="date" name="data" value="{{ $hoje }}" required class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <label class="flex flex-col gap-1">
                                    <span class="font-medium text-titulo">Diferença acertada em</span>
                                    <select name="forma" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                                        <option value="">Sem diferença</option>
                                        @foreach ($formasTroca as $v => $nome)
                                            <option value="{{ $v }}">{{ $nome }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1">
                                    <span class="font-medium text-titulo">Conta</span>
                                    <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                                        <option value="">A da forma (Pix: conta da loja; dinheiro: caixa)</option>
                                        @foreach ($contas as $c)
                                            <option value="{{ $c->id }}">{{ $c->nome }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 sm:col-span-2">
                                    <span class="font-medium text-titulo">Observação (opcional)</span>
                                    <input name="observacao" maxlength="500" placeholder="Ex.: trocou pelo tamanho maior" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                                </label>
                                <button class="self-start rounded-md bg-primaria px-4 py-2 text-sm font-semibold text-white">Lançar troca</button>
                            </form>
                        </details>
                    </li>
                @endif
                @if (! $i->produto_id && $pecasLigar->isNotEmpty())
                    <li class="px-4 pb-3 text-sm">
                        <details>
                            <summary class="cursor-pointer list-none font-medium text-primaria">Ligar peça</summary>
                            <form method="POST" action="{{ route('vendas.ligar-peca', $i) }}" class="mt-2 flex flex-col gap-2 sm:flex-row">
                                @csrf
                                <select name="produto_id" required aria-label="Peça" class="min-w-0 flex-1 rounded-md border border-linha bg-superficie px-2 py-2 text-sm">
                                    <option value="">Escolha a peça desta venda</option>
                                    @foreach ($pecasLigar as $p)
                                        <option value="{{ $p->id }}">{{ $p->rotulo }}</option>
                                    @endforeach
                                </select>
                                <button class="rounded-md bg-primaria px-3 py-2 text-sm font-medium text-white">Ligar</button>
                            </form>
                            <p class="mt-1 text-xs text-suave">O preço da venda não muda; o lucro passa a usar o custo real da peça. Se ela saiu do
                                estoque como “vendida sem registro”, esse ajuste é desfeito (era esta venda).</p>
                        </details>
                    </li>
                @endif
            @endforeach
            @if ((float) $venda->desconto > 0)
                <li class="flex justify-between px-4 py-2.5 text-sm text-suave"><span>Desconto</span><span class="tabular-nums">− {{ Dinheiro::reais($venda->desconto) }}</span></li>
            @endif
        </ul>
    </section>

    @if ($venda->trocas->isNotEmpty())
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Trocas com a cliente</h2>
            <ul class="flex flex-col gap-2">
                @foreach ($venda->trocas as $t)
                    <li @class(['flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 text-sm', 'opacity-60' => $t->estornado_em])>
                        <span>{{ Dinheiro::data($t->data->toDateString()) }}: {{ $t->quantidade }}x {{ $t->devolvido->codigo }} devolvida
                            ({{ Dinheiro::reais($t->preco_devolvido) }}), levou {{ $t->novo->codigo }} · {{ $t->novo->descricao }} ({{ Dinheiro::reais($t->preco_novo) }})</span>
                        <span class="text-suave">
                            @if ((float) $t->diferenca > 0) A cliente pagou {{ Dinheiro::reais($t->diferenca) }} de diferença.
                            @elseif ((float) $t->diferenca < 0) A loja devolveu {{ Dinheiro::reais(ltrim($t->diferenca, '-')) }} de diferença.
                            @else Sem diferença de preço. @endif
                        </span>
                        @if ($t->estornado_em)
                            <span class="text-xs text-suave">Desfeita: {{ $t->motivo_estorno }}</span>
                        @else
                            <x-apagar :acao="route('vendas.trocas.desfazer', $t)" rotulo="Desfazer troca"
                                aviso="A peça nova volta ao estoque, a devolvida sai de novo e a diferença é estornada no caixa." />
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($situacao)
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Parcelas</h2>
            <ul class="flex flex-col gap-2">
                @foreach ($situacao->parcelas as $p)
                    <li class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span><strong class="text-titulo">{{ $p->numero }}ª</strong> · vence {{ Dinheiro::data($p->vencimento) }}
                                @if ($p->pagador === 'maquininha') · <span class="text-suave">paga pela maquininha</span> @endif</span>
                            <span class="flex items-center gap-2"><span class="tabular-nums">{{ Dinheiro::reais($p->valor, true) }}</span>
                                @if ($p->falta > 0) <x-dias :vencimento="$p->vencimento" :hoje="$hoje" :maquininha="$p->pagador === 'maquininha'" /> @else <x-situacao :valor="$p->situacao" /> @endif</span>
                        </div>
                        @if ($p->falta > 0)
                            @include('loja.receber._baixa', ['parcela' => $p, 'contas' => $contas, 'hoje' => $hoje])
                        @endif
                    </li>
                @endforeach
            </ul>

            @php $remarcaveis = collect($situacao->parcelas)->filter(fn ($p) => $p->pagador === 'cliente' && $p->falta > 0); @endphp
            <details class="rounded-md border border-linha bg-superficie px-4 py-3 text-sm" @if ($errors->has('motivo') || $errors->has('data_compra') || $errors->has('vencimento.*')) open @endif>
                <summary class="cursor-pointer list-none font-medium text-primaria">Corrigir datas</summary>
                <form method="POST" action="{{ route('vendas.vencimentos', $venda) }}" class="mt-3 flex flex-col gap-3">
                    @csrf
                    <p class="text-xs text-suave">Data da compra errada ou a cliente combinou pagar em outras datas (ex.: comprou em setembro, pagou a 1ª
                        só em novembro e as próximas ficam para dezembro e janeiro). Os valores não mudam. Parcela já paga não muda: se o pagamento foi
                        lançado com a data errada, apague o pagamento antes, corrija aqui e dê baixa de novo. O motivo fica nas observações da venda.</p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="flex flex-col gap-1">
                            <span class="text-sm font-medium text-titulo">Data da compra</span>
                            <input type="date" name="data_compra" required max="{{ $hoje }}" value="{{ old('data_compra', $venda->data_compra->toDateString()) }}"
                                class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                        </label>
                        @foreach ($remarcaveis as $p)
                            <label class="flex flex-col gap-1">
                                <span class="text-sm font-medium text-titulo">{{ $p->numero }}ª vence · {{ Dinheiro::reais($p->falta, true) }}</span>
                                <input type="date" name="vencimento[{{ $p->id }}]" required value="{{ old('vencimento.'.$p->id, $p->vencimento) }}"
                                    class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
                            </label>
                        @endforeach
                    </div>
                    <x-campo nome="motivo" rotulo="Motivo" maxlength="300" required placeholder="Ex.: comprou em setembro; pagou a 1ª em 20/11; as próximas ficam para dia 20" />
                    <button class="self-start rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white">Salvar datas</button>
                </form>
            </details>
        </section>
    @endif

    @if ($recebimentos->isNotEmpty())
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Pagamentos recebidos</h2>
            <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
                @foreach ($recebimentos as $r)
                    <li @class(['flex flex-col gap-1 px-4 py-2.5 text-sm', 'opacity-60' => $r->estornado_em])>
                        <div class="flex justify-between gap-2">
                            <span>{{ Dinheiro::data($r->data->toDateString()) }} · {{ \App\Services\Loja\Recebimentos::FORMAS[$r->forma] ?? $r->forma }} · {{ $r->conta->nome }}</span>
                            <span @class(['tabular-nums', 'line-through' => $r->estornado_em])>{{ Dinheiro::reais($r->valor) }}</span>
                        </div>
                        @if ($r->estornado_em)
                            <span class="text-xs text-suave">Apagado: {{ $r->motivo_estorno }}</span>
                        @elseif (! $venda->cancelada_em)
                            <x-apagar :acao="route('recebimentos.apagar', $r)" rotulo="Apagar este pagamento" />
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($entregas->isNotEmpty())
        <p class="text-sm text-suave">Entrega e outras despesas desta venda: {{ Dinheiro::reais($entregas->sum('valor')) }}</p>
    @endif

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Resumo para enviar</h2>
        <textarea readonly rows="6" class="w-full rounded-md border border-linha bg-superficie px-3 py-2 font-mono text-sm" aria-label="Resumo da venda no formato da loja">{{ $resumo }}</textarea>
        <p class="text-xs text-suave">Toque e segure para copiar.</p>
    </section>

    @unless ($venda->cancelada_em)
        <section class="flex flex-wrap items-start justify-between gap-3 border-t border-linha pt-4">
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('vendas.create', ['cliente' => $venda->cliente->nome]) }}" class="rounded-md border border-linha px-3 py-2 text-sm">Nova venda para ela</a>
                <a href="{{ route('caixa.create', ['venda' => $venda->id, 'categoria' => 'frete']) }}" class="rounded-md border border-linha px-3 py-2 text-sm">Lançar custo da entrega</a>
            </div>
            <x-apagar :acao="route('vendas.apagar', $venda)" rotulo="Apagar venda" aviso="Os pagamentos recebidos são apagados junto e as peças voltam ao estoque. Venda com troca ativa: desfaça a troca antes." />
        </section>
    @endunless
</x-painel>
