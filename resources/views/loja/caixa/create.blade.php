{{-- + Lançamento: despesa, aporte do dono, retirada, outras entradas ou transferência entre contas. Componente lancamento. --}}
@php
    $todas = $categorias->flatten();
    $escolhida = old('categoria_id', $categoria === 'frete' ? $todas->first(fn ($c) => str_contains($c->nome, 'Frete'))?->id : $categoria);
    $dadosLancamento = [
        'categoria' => $escolhida,
        'situacao' => old('situacao', 'pago'),
        'transferencias' => ($categorias['transferencia'] ?? collect())->pluck('id'),
    ];
    $grupos = ['saida' => 'Saídas (despesas, retirada)', 'entrada' => 'Entradas (aporte, outras)', 'transferencia' => 'Entre contas'];
@endphp
<x-painel titulo="Novo lançamento" aba="caixa" :voltar="route('caixa.index')">
    <script type="application/json" id="dados-lancamento">@json($dadosLancamento)</script>

    <form method="POST" action="{{ route('caixa.store') }}" class="grid gap-3 sm:grid-cols-2" x-data="lancamento" novalidate>
        @csrf
        <label class="flex flex-col gap-1 sm:col-span-2">
            <span class="text-sm font-medium text-titulo">O que é</span>
            <select name="categoria_id" required class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base" x-model="categoria">
                <option value="">Escolha</option>
                @foreach ($grupos as $tipo => $nome)
                    @isset($categorias[$tipo])
                        <optgroup label="{{ $nome }}">
                            @foreach ($categorias[$tipo] as $c)
                                <option value="{{ $c->id }}" @selected($escolhida === $c->id)>{{ $c->nome }}</option>
                            @endforeach
                        </optgroup>
                    @endisset
                @endforeach
            </select>
        </label>
        <div class="sm:col-span-2"><x-campo nome="descricao" rotulo="Descrição" required placeholder="Ex.: Sacolas de Natal" /></div>
        <x-campo nome="valor" rotulo="Valor (R$)" inputmode="decimal" required placeholder="0,00" />
        <x-campo nome="data" rotulo="Data (pagamento ou vencimento)" tipo="date" :valor="$hoje" required />

        <label class="flex flex-col gap-1" x-show="naoTransferencia">
            <span class="text-sm font-medium text-titulo">Situação</span>
            <select name="situacao" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base" x-model="situacao">
                <option value="pago">Pago</option>
                <option value="a_pagar">A pagar (conta com vencimento)</option>
            </select>
        </label>
        <label class="flex flex-col gap-1" x-show="pago">
            <span class="text-sm font-medium text-titulo" x-text="rotuloConta">Conta</span>
            <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                @foreach ($contas as $c)
                    <option value="{{ $c->id }}" @selected(old('conta_id') === $c->id)>{{ $c->nome }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1" x-show="transferencia">
            <span class="text-sm font-medium text-titulo">Entrou na conta</span>
            <select name="conta_destino_id" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                <option value="">Escolha</option>
                @foreach ($contas as $c)
                    <option value="{{ $c->id }}" @selected(old('conta_destino_id') === $c->id)>{{ $c->nome }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium text-titulo">Forma (opcional)</span>
            <select name="forma" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                <option value="">—</option>
                @foreach (\App\Http\Controllers\Loja\CaixaController::FORMAS as $v => $n)
                    <option value="{{ $v }}" @selected(old('forma') === $v)>{{ $n }}</option>
                @endforeach
            </select>
        </label>
        <x-campo nome="fornecedor" rotulo="Fornecedor (opcional)" list="fornecedores" autocomplete="off" />
        <datalist id="fornecedores">
            @foreach ($fornecedores as $f)
                <option value="{{ $f }}"></option>
            @endforeach
        </datalist>
        <label class="flex flex-col gap-1 sm:col-span-2">
            <span class="text-sm font-medium text-titulo">Venda ligada (opcional, ex.: custo da entrega)</span>
            <select name="venda_id" class="rounded-md border border-linha bg-superficie px-2 py-2.5 text-base">
                <option value="">Nenhuma</option>
                @foreach ($vendas as $v)
                    <option value="{{ $v->id }}" @selected(old('venda_id', $venda) === $v->id)>{{ $v->codigo }} · {{ $v->cliente->nome }} · {{ Dinheiro::reais($v->valor) }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 sm:col-span-2">
            <span class="text-sm font-medium text-titulo">Observação (opcional)</span>
            <textarea name="observacao" rows="2" maxlength="500" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">{{ old('observacao') }}</textarea>
        </label>
        <button type="submit" class="rounded-md bg-primaria px-5 py-3 text-base font-semibold text-white hover:opacity-90 sm:col-span-2">Registrar lançamento</button>
    </form>
</x-painel>
