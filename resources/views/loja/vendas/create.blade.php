{{-- Nova venda: cliente, peças (preço preenchido pela forma de pagamento; editável), forma, parcelas e se já pagou.
     Componente novaVenda (resources/js/app.js). Quem decide preço, estoque e parcelas é o servidor. --}}
@php
    $dadosVenda = [
        'pecas' => $pecas,
        'itens' => old('itens', [['produto_id' => '', 'descricao' => '', 'quantidade' => 1, 'preco' => '']]),
        'forma' => old('forma', 'pix'),
        'desconto' => old('desconto', ''),
        'pagoAgora' => old('_enviado') ? (bool) old('pago_agora') : true,
        'cliente' => old('cliente', $cliente),
        'clientes' => $clientes->values(),
    ];
    $rotulo = fn (array $p) => $p['codigo'].($p['ref'] ? ' ('.$p['ref'].')' : '').' · '.$p['descricao'];
@endphp
<x-painel titulo="Nova venda" aba="vendas" :voltar="route('vendas.index')">
    <script type="application/json" id="dados-venda">@json($dadosVenda)</script>

    @if ($campanha)
        <p class="rounded-md bg-ok/10 px-3 py-2 text-sm text-ok">{{ $campanha->nome }} no ar: as peças da campanha já vêm com o preço dela
            (Pix com desconto e cartão até {{ $campanha->parcelas_max }}x).</p>
    @endif

    <form method="POST" action="{{ route('vendas.store') }}" class="flex flex-col gap-5" x-data="novaVenda" novalidate>
        @csrf
        <input type="hidden" name="_enviado" value="1">

        <fieldset class="grid gap-3 sm:grid-cols-2">
            <legend class="mb-2 font-serif text-xl text-titulo">Cliente</legend>
            <div class="flex flex-col gap-1">
                <x-campo nome="cliente" rotulo="Nome (como aparece no Pix)" list="clientes" autocomplete="off" required :valor="$cliente" x-model="cliente" />
                <p class="text-sm text-atencao" x-show="temParecida" x-text="avisoParecida" role="status"></p>
            </div>
            <datalist id="clientes">
                @foreach ($clientes as $nome)
                    <option value="{{ $nome }}"></option>
                @endforeach
            </datalist>
            <x-campo nome="whatsapp" rotulo="WhatsApp (opcional)" inputmode="tel" placeholder="(11) 9…" />
            <x-campo nome="data" rotulo="Data da venda" tipo="date" :valor="$hoje" required />
        </fieldset>

        <fieldset class="flex flex-col gap-3">
            <legend class="mb-2 font-serif text-xl text-titulo">Peças</legend>
            <template x-for="(item, i) in itens" :key="item.chave">
                <div class="flex flex-col gap-2 rounded-md border border-linha bg-superficie p-3">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium text-titulo">Peça</span>
                        <select class="w-full rounded-md border border-linha bg-superficie px-2 py-2.5 text-base"
                            x-bind:name="nome(i, 'produto_id')" x-model="item.produto_id" x-on:change="escolher(i)">
                            <option value="">Peça sem código (digitar)</option>
                            @foreach ($pecas as $p)
                                <option value="{{ $p['id'] }}">{{ $rotulo($p) }}@if ($p['campanha']) ✦ @endif @if ($p['saldo'] > 1) ({{ $p['saldo'] }} un.) @endif</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1" x-show="semCodigo(i)">
                        <span class="text-sm font-medium text-titulo">Descrição da peça</span>
                        <input class="rounded-md border border-linha bg-superficie px-3 py-2 text-base" x-bind:name="nome(i, 'descricao')" x-model="item.descricao" maxlength="200">
                    </label>
                    <div class="flex items-end gap-2">
                        <label class="flex w-20 flex-col gap-1">
                            <span class="text-sm font-medium text-titulo">Qtd.</span>
                            <input type="number" min="1" max="99" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base"
                                x-bind:name="nome(i, 'quantidade')" x-model="item.quantidade">
                        </label>
                        <label class="flex flex-1 flex-col gap-1">
                            <span class="text-sm font-medium text-titulo">Preço (R$)</span>
                            <input inputmode="decimal" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base tabular-nums"
                                x-bind:name="nome(i, 'preco')" x-model="item.preco" placeholder="0,00">
                        </label>
                        <button type="button" class="rounded-md border border-linha px-3 py-2 text-sm text-ruim" x-on:click="remover(i)" x-show="podeRemover">Tirar</button>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" class="h-12 w-12 shrink-0 overflow-hidden rounded-md border border-linha bg-fundo" x-show="temFoto(i)"
                            x-bind:data-ampliar="fotoDe(i)" aria-label="Ampliar a foto da peça"><img x-bind:src="fotoDe(i)" alt="" class="h-full w-full object-cover"></button>
                        <p class="text-xs text-suave" x-text="dica(i)"></p>
                    </div>
                </div>
            </template>
            <button type="button" class="self-start rounded-md border border-primaria px-4 py-2 text-sm font-medium text-primaria" x-on:click="adicionar">+ Outra peça</button>
            <p class="text-xs text-suave">✦ = peça da campanha. Só aparecem as peças com unidade disponível.</p>
        </fieldset>

        <fieldset class="grid gap-3 sm:grid-cols-2">
            <legend class="mb-2 font-serif text-xl text-titulo">Pagamento</legend>
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium text-titulo">Forma de pagamento</span>
                <select name="forma" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base" x-model="forma" x-on:change="mudouForma">
                    @foreach (\App\Services\Loja\Vendas::FORMAS as $valor => $nome)
                        <option value="{{ $valor }}">{{ $nome }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1" x-show="temParcelas">
                <span class="text-sm font-medium text-titulo">Parcelas</span>
                <select name="parcelas" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                    @foreach ([2, 3, 4, 5, 6] as $n)
                        <option value="{{ $n }}" @selected((int) old('parcelas', 3) === $n)>{{ $n }}x</option>
                    @endforeach
                </select>
                <span class="text-xs text-suave">No cartão: 2x ou 3x.</span>
            </label>
            <div x-show="ehCrediario">
                <x-campo nome="primeiro_vencimento" rotulo="1º vencimento" tipo="date" :valor="$hoje" />
            </div>
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium text-titulo">Desconto (R$, opcional)</span>
                <input name="desconto" inputmode="decimal" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base" x-model="desconto" placeholder="0,00">
            </label>
            <label class="flex items-center gap-2 text-sm text-texto sm:col-span-2" x-show="podePagarAgora">
                <input type="checkbox" name="pago_agora" value="1" class="h-5 w-5 accent-primaria" x-model="pagoAgora">
                <span x-text="textoPagoAgora">A cliente já pagou</span>
            </label>
            <p class="text-sm text-suave sm:col-span-2" x-show="naMaquininha">A maquininha paga a loja no próximo dia útil. Quando o dinheiro cair, dê baixa em “Receber” com o valor que caiu (a taxa vai sozinha para o caixa).</p>
            <label class="flex flex-col gap-1 sm:col-span-2" x-show="podePagarAgora">
                <span class="text-sm font-medium text-titulo">Conta que recebeu (opcional)</span>
                <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                    <option value="">Automática (Pix na Conta da loja, dinheiro no Dinheiro em caixa)</option>
                    @foreach ($contas as $c)
                        <option value="{{ $c->id }}" @selected(old('conta_id') === $c->id)>{{ $c->nome }}</option>
                    @endforeach
                </select>
            </label>
        </fieldset>

        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium text-titulo">Observação (opcional)</span>
            <textarea name="observacao" rows="2" maxlength="1000" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">{{ old('observacao') }}</textarea>
        </label>

        <div class="sticky bottom-20 flex items-center justify-between gap-3 rounded-md border border-linha bg-superficie px-4 py-3 shadow-sm md:bottom-4">
            <div>
                <p class="text-xs uppercase tracking-wider text-suave">Total</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-primaria" x-text="totalTexto">R$ 0,00</p>
            </div>
            <button type="submit" class="rounded-md bg-primaria px-5 py-3 text-base font-semibold text-white hover:opacity-90">Registrar venda</button>
        </div>
    </form>
</x-painel>
