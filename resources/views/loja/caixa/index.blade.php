{{-- Caixa: saldo das contas, resumo e lançamentos do mês, contas a pagar ("Marcar como paga") e "Apagar". --}}
@php
    $anterior = $inicio->subMonth()->format('Y-m');
    $seguinte = $inicio->addMonth()->format('Y-m');
    $nomeMes = ucfirst($inicio->locale('pt_BR')->translatedFormat('F/Y'));
@endphp
<x-painel titulo="Caixa" aba="caixa">
    <a href="{{ route('caixa.create') }}" class="self-start rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Lançamento</a>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Saldo das contas hoje</h2>
        <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
            @foreach ($contas as $c)
                <x-numero :rotulo="$c->nome.($c->mistura_pf ? ' 🚩' : '')" :valor="Dinheiro::reais($c->saldo, true)" :tom="$c->saldo < 0 ? 'ruim' : 'titulo'" />
            @endforeach
        </div>
    </section>

    <div class="grid gap-4 md:grid-cols-3">
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4 md:col-span-2">
            <h2 class="font-serif text-xl text-titulo">Entrou e saiu, mês a mês</h2>
            <x-grafico-barras :linhas="$meses" :series="[['entrou', 'fill-ok', 'Entrou'], ['saiu', 'fill-ruim', 'Saiu']]"
                :selecionado="$mes" :link="fn ($m) => route('caixa.index', ['mes' => $m])" titulo="Dinheiro que entrou e saiu nos últimos 12 meses" />
            <p class="text-xs text-suave">Entrou = vendas recebidas + aportes e outras entradas. Transferência entre contas não conta.</p>
        </section>
        <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
            <h2 class="font-serif text-xl text-titulo">Investimento do dono</h2>
            <p class="font-serif text-2xl font-semibold tabular-nums text-primaria">{{ Dinheiro::reais($investimento['investido'], true) }}</p>
            <p class="text-xs text-suave">Notas pagas pelo dono: não saíram do caixa da loja.</p>
            <x-barra :partes="[[$investimento['devolvido'] * 1000, 'fill-ok']]" :total="1000" />
            <p class="text-sm">O lucro já devolveu <b>{{ number_format($investimento['devolvido'] * 100, 0, ',', '.') }}%</b>
                <span class="text-suave">({{ Dinheiro::reais($investimento['lucro'], true) }})</span></p>
        </section>
    </div>

    <x-filtros :itens="$filtros" :atual="$ver" rotulo="Lançamentos do caixa" />

    @if ($aPagar->isNotEmpty() && in_array($ver, ['', 'a_pagar'], true))
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Contas a pagar</h2>
            <ul class="flex flex-col gap-2">
                @foreach ($aPagar as $l)
                    <li class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-3 text-sm">
                        <div class="flex justify-between gap-2">
                            <span class="min-w-0">{{ $l->descricao }} <span class="text-xs text-suave">· {{ $l->categoria->nome }}</span></span>
                            <span class="whitespace-nowrap tabular-nums">{{ Dinheiro::reais($l->valor) }}</span>
                        </div>
                        <span class="flex flex-wrap items-center gap-2 text-xs text-suave"><x-dias :vencimento="$l->data->toDateString()" :hoje="$hoje" :pagar="true" />
                            vence {{ Dinheiro::data($l->data->toDateString()) }}</span>
                        <details>
                            <summary class="cursor-pointer list-none text-sm text-primaria">Marcar como paga</summary>
                            <form method="POST" action="{{ route('caixa.pagar', $l) }}" class="mt-2 flex flex-wrap gap-2">
                                @csrf
                                <input type="date" name="data" value="{{ $hoje }}" class="rounded-md border border-linha bg-superficie px-2 py-2" aria-label="Data do pagamento">
                                <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2" aria-label="Conta">
                                    @foreach ($listaContas as $c)
                                        <option value="{{ $c->id }}">{{ $c->nome }}</option>
                                    @endforeach
                                </select>
                                <button class="rounded-md bg-primaria px-3 py-2 text-white">Paga</button>
                            </form>
                        </details>
                        <x-apagar :acao="route('caixa.apagar', $l)" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($ver !== 'a_pagar')
    <section class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('caixa.index', array_filter(['mes' => $anterior, 'ver' => $ver])) }}" class="rounded px-2 py-1 text-primaria" aria-label="Mês anterior">‹</a>
            <h2 class="font-serif text-xl text-titulo">{{ $nomeMes }}</h2>
            <a href="{{ route('caixa.index', array_filter(['mes' => $seguinte, 'ver' => $ver])) }}" class="rounded px-2 py-1 text-primaria" aria-label="Mês seguinte">›</a>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <x-numero rotulo="Vendas recebidas" :valor="Dinheiro::reais($recebido, true)" tom="ok" />
            <x-numero rotulo="Outras entradas" :valor="Dinheiro::reais($entradas, true)" tom="ok" nota="aportes e outras" />
            <x-numero rotulo="Saídas" :valor="Dinheiro::reais($saidas, true)" tom="ruim" />
        </div>

        <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
            @forelse ($lancamentos as $l)
                @php $tipo = $l->categoria->tipo; @endphp
                <li class="flex flex-col gap-1 px-4 py-2.5 text-sm">
                    <div class="flex justify-between gap-2">
                        <span class="min-w-0">{{ $l->descricao }}</span>
                        <span @class(['whitespace-nowrap tabular-nums font-medium', 'text-ok' => $tipo === 'entrada', 'text-ruim' => $tipo === 'saida', 'text-suave' => $tipo === 'transferencia'])>
                            {{ $tipo === 'saida' ? '−' : ($tipo === 'entrada' ? '+' : '↔') }} {{ Dinheiro::reais($l->valor) }}</span>
                    </div>
                    <span class="text-xs text-suave">{{ Dinheiro::data($l->data->toDateString()) }} · {{ $l->categoria->nome }} ·
                        {{ $l->conta?->nome }}@if ($l->contaDestino) → {{ $l->contaDestino->nome }} @endif
                        @if ($l->fornecedor) · {{ $l->fornecedor->nome }} @endif</span>
                    @if (! $l->recebimento_id && ! $l->nota_fiscal_id)
                        <x-apagar :acao="route('caixa.apagar', $l)" />
                    @endif
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-suave">Nenhum lançamento neste mês.</li>
            @endforelse
        </ul>
        <p class="text-xs text-suave">As vendas recebidas não entram nesta lista (estão em Receber). A taxa da maquininha e a nota paga pela loja saem junto com o recebimento e a nota.</p>
    </section>
    @endif
</x-painel>
