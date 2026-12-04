{{-- Lançar nota fiscal (fornecedor, número, valor) ou peça avulsa (sem nota: o sistema numera AV-001… e o valor é a soma
     das peças), com quem pagou e as peças (código novo = peça nova). Componente novaNota. --}}
@php
    $dadosNota = [
        'produtos' => $produtos,
        'itens' => old('itens', [['codigo' => '', 'descricao' => '', 'tipo' => '', 'quantidade' => 1, 'custo' => '', 'desconto' => '']]),
        'pagaPor' => old('paga_por', 'dono'),
    ];
@endphp
<x-painel :titulo="$avulsa ? 'Peça avulsa' : 'Nota fiscal'" aba="estoque" :voltar="route('estoque.notas')">
    <script type="application/json" id="dados-nota">@json($dadosNota)</script>

    <form method="POST" action="{{ $avulsa ? route('estoque.avulsa.store') : route('estoque.notas.store') }}" class="flex flex-col gap-5" x-data="novaNota" novalidate>
        @csrf
        @if (! $avulsa && old('cnpj'))
            <input type="hidden" name="cnpj" value="{{ old('cnpj') }}">
        @endif
        @if (! $avulsa && session('importacao') !== null)
            <div class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 text-sm text-texto" role="status">
                <p><strong>Nota lida do XML.</strong> Confira os códigos (vieram do fornecedor), escolha o tipo das peças novas e lance.</p>
                @if (session('importacao'))
                    <ul class="list-disc pl-5 text-suave">
                        @foreach (session('importacao') as $aviso)
                            <li>{{ $aviso }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
        @if ($avulsa)
            <p class="rounded-md border border-linha bg-superficie px-4 py-3 text-sm text-texto">
                Para peça comprada sem nota fiscal. Ela entra no estoque como uma nota interna, com o número
                <strong class="tabular-nums">{{ $proximoAvulso }}</strong> (dado pelo sistema ao lançar), e o valor é a soma das peças.
            </p>
        @endif
        <fieldset class="grid gap-3 sm:grid-cols-2">
            <legend class="mb-2 font-serif text-xl text-titulo">{{ $avulsa ? 'Compra' : 'Nota' }}</legend>
            @if ($avulsa)
                <x-campo nome="fornecedor" rotulo="Comprada de (opcional)" list="fornecedores" autocomplete="off" placeholder="Vazio = Compra avulsa" />
            @else
                <x-campo nome="fornecedor" rotulo="Fornecedor" list="fornecedores" autocomplete="off" required />
            @endif
            <datalist id="fornecedores">
                @foreach ($fornecedores as $f)
                    <option value="{{ $f }}"></option>
                @endforeach
            </datalist>
            @unless ($avulsa)
                <x-campo nome="numero" rotulo="Número da nota / pedido" required />
            @endunless
            <x-campo nome="emissao" :rotulo="$avulsa ? 'Data da compra' : 'Emissão'" tipo="date" :valor="$hoje" required />
            @unless ($avulsa)
                <x-campo nome="valor" rotulo="Valor total da nota (R$)" inputmode="decimal" required placeholder="0,00" />
            @endunless
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium text-titulo">Quem pagou</span>
                <select name="paga_por" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base" x-model="pagaPor">
                    <option value="dono">O dono (investimento dele, não sai do caixa)</option>
                    <option value="loja">A loja (sai do caixa)</option>
                </select>
            </label>
            <label class="flex flex-col gap-1" x-show="daLoja">
                <span class="text-sm font-medium text-titulo">Saiu de qual conta</span>
                <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                    @foreach ($contas as $c)
                        <option value="{{ $c->id }}" @selected(old('conta_id') === $c->id)>{{ $c->nome }}</option>
                    @endforeach
                </select>
            </label>
            <x-campo nome="forma_pagamento" rotulo="Forma de pagamento (opcional)" placeholder="Ex.: crédito 3x" />
        </fieldset>

        <fieldset class="flex flex-col gap-3">
            <legend class="mb-2 font-serif text-xl text-titulo">{{ $avulsa ? 'Peças' : 'Peças da nota' }}</legend>
            <template x-for="(item, i) in itens" :key="item.chave">
                <div class="grid gap-2 rounded-md border border-linha bg-superficie p-3 sm:grid-cols-6">
                    <label class="flex flex-col gap-1 sm:col-span-2">
                        <span class="text-sm font-medium text-titulo">Código</span>
                        <input class="rounded-md border border-linha bg-superficie px-3 py-2 text-base" x-bind:name="nome(i, 'codigo')" x-model="item.codigo" maxlength="30">
                    </label>
                    <label class="flex flex-col gap-1 sm:col-span-4" x-show="nova(i)">
                        <span class="text-sm font-medium text-titulo">Descrição</span>
                        <input class="rounded-md border border-linha bg-superficie px-3 py-2 text-base" x-bind:name="nome(i, 'descricao')" x-model="item.descricao" maxlength="200">
                    </label>
                    <label class="flex flex-col gap-1 sm:col-span-2" x-show="nova(i)">
                        <span class="text-sm font-medium text-titulo">Tipo</span>
                        <select class="rounded-md border border-linha bg-superficie px-2 py-2 text-base" x-bind:name="nome(i, 'tipo')" x-model="item.tipo">
                            <option value="">Escolha</option>
                            @foreach (\App\Services\Loja\Notas::TIPOS as $v => $n)
                                <option value="{{ $v }}">{{ $n }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium text-titulo">Qtd.</span>
                        <input type="number" min="1" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base" x-bind:name="nome(i, 'quantidade')" x-model="item.quantidade">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium text-titulo">Custo unit. (R$)</span>
                        <input inputmode="decimal" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base" x-bind:name="nome(i, 'custo')" x-model="item.custo">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium text-titulo">Desconto (R$)</span>
                        <input inputmode="decimal" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base" x-bind:name="nome(i, 'desconto')" x-model="item.desconto" placeholder="0,00">
                    </label>
                    <div class="flex items-end justify-between gap-2 sm:col-span-6">
                        <p class="text-xs text-suave" x-text="dica(i)"></p>
                        <button type="button" class="rounded-md border border-linha px-3 py-1.5 text-sm text-ruim" x-on:click="remover(i)" x-show="podeRemover">Tirar</button>
                    </div>
                </div>
            </template>
            <button type="button" class="self-start rounded-md border border-primaria px-4 py-2 text-sm font-medium text-primaria" x-on:click="adicionar">+ Outra peça</button>
            <p class="text-xs text-suave">O preço de venda é calculado pela regra da loja (custo × markup, terminando em ,90; cartão + 13%).</p>
        </fieldset>

        <div class="sticky bottom-20 flex items-center justify-between gap-3 rounded-md border border-linha bg-superficie px-4 py-3 shadow-sm md:bottom-4">
            <div>
                <p class="text-xs uppercase tracking-wider text-suave">{{ $avulsa ? 'Valor (soma das peças)' : 'Soma das peças' }}</p>
                <p class="font-serif text-2xl font-semibold tabular-nums text-primaria" x-text="totalTexto">R$ 0,00</p>
            </div>
            <button type="submit" class="rounded-md bg-primaria px-5 py-3 text-base font-semibold text-white hover:opacity-90">{{ $avulsa ? 'Lançar peça avulsa' : 'Lançar nota' }}</button>
        </div>
    </form>
</x-painel>
