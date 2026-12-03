{{-- Maquininhas: faixa do mês, vendas no cartão (taxa estimada e repasse), mês a mês (estimadas × reais), taxas por faixa,
     como a loja cobra e "Quanto entra numa venda". Protótipo: telaMaquininhas. --}}
@php
    use App\Services\Loja\Painel;
    $nomeMes = Painel::nomeMes($mes);
    $curto = Painel::nomeMes($mes, true);
    $pct = fn (?float $v) => $v === null ? 'confirmar' : number_format($v * 100, 2, ',', '.').'%';
    $maq = $m->faixa->maquininha;
    $acrescimo = \App\Services\Loja\Precos::premissa('acrescimo_cartao');
    $formaCurta = ['debito' => 'Débito', 'credito_vista' => 'Crédito à vista', 'credito_parcelado' => 'Crédito'];
@endphp
<x-painel titulo="Maquininhas" aba="maquininhas" :tem-titulo="true">
    <section class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Maquininhas</p>
            <h1 class="font-serif text-3xl text-titulo">{{ $maq }}</h1>
            <p class="text-sm text-suave">Taxas por faixa de faturamento do mês. A maquininha paga a loja em 1 dia útil.</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label class="flex flex-col gap-1 text-xs text-suave">Mês
                <select name="mes" data-ao-mudar class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm text-texto">
                    @foreach ($meses->reverse() as $x)
                        <option value="{{ $x }}" @selected($x === $mes)>{{ Painel::nomeMes($x) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-md border border-linha px-3 py-2 text-sm" data-so-sem-js>Ver</button>
        </form>
    </section>

    <section class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <x-numero :rotulo="'Faixa em '.$curto" :valor="$m->faixa->nome" tom="titulo"
            :nota="'Pelo cartão de '.Painel::nomeMes($m->anterior, true).': '.Dinheiro::reais($m->total_anterior, true)" />
        <x-numero :rotulo="'No cartão em '.$curto" :valor="Dinheiro::reais($m->total, true)" :nota="$m->vendas->count().' '.($m->vendas->count() === 1 ? 'venda' : 'vendas')" />
        <x-numero rotulo="Taxas do mês" :valor="Dinheiro::reais($m->taxas, true)" tom="ruim"
            :nota="$m->total ? number_format($m->taxas / $m->total * 100, 1, ',', '.').'% do vendido no cartão' : 'Nenhuma venda no cartão'" />
        <x-numero rotulo="Para baixar a taxa" :valor="$m->proxima ? Dinheiro::reais($m->para_proxima, true) : '—'" tom="ok"
            :nota="$m->proxima ? 'a mais no cartão em '.$curto.' leva para “'.$m->proxima->nome.'” no mês seguinte' : 'Já na menor taxa'" />
    </section>

    @if ($mes >= '2026-12' || $m->crediario->n)
        <p @class(['rounded-md border px-3 py-2 text-sm', 'border-atencao/40 bg-atencao/10 text-atencao' => $m->crediario->n,
            'border-linha bg-superficie text-suave' => ! $m->crediario->n])>
            <b>Meta a partir de dezembro: parcelado só na maquininha.</b>
            @if ($m->crediario->n)
                {{ $m->crediario->n }} {{ $m->crediario->n == 1 ? 'venda' : 'vendas' }} no crediário em {{ $curto }} ({{ Dinheiro::reais($m->crediario->v) }}).
                No cartão, a loja recebe tudo em 1 dia útil e não corre risco de atraso.
                <a href="{{ route('vendas.index', ['forma' => 'crediario', 'mes' => $mes]) }}" class="font-semibold underline underline-offset-4">Ver quais →</a>
            @else
                Nenhuma venda no crediário em {{ $curto }}.
            @endif
        </p>
    @endif

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Vendas no cartão em {{ mb_strtolower($nomeMes) }}</h2>
        <p class="text-xs text-suave">Taxa estimada pela faixa do mês. Quando o repasse cair, dê baixa informando quanto caiu: a diferença vira a taxa real no caixa.</p>
        @if ($m->vendas->isEmpty())
            <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhuma venda no cartão neste mês.</p>
        @else
            <ul class="flex flex-col gap-2">
                @foreach ($m->vendas as $x)
                    <li>
                        <a href="{{ route('vendas.show', $x->venda) }}" class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 hover:border-primaria">
                            <div class="flex items-center justify-between gap-2">
                                <span class="min-w-0 truncate font-semibold text-titulo">{{ $x->venda->codigo }} · {{ $x->venda->cliente->nome }}</span>
                                @if ($x->falta > 0)
                                    <span @class(['whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-ruim/10 text-ruim' => $x->atrasado,
                                        'bg-atencao/15 text-atencao' => ! $x->atrasado])>{{ $x->atrasado ? 'Falta lançar o repasse' : 'Cai em '.Dinheiro::data($x->cai_em) }}</span>
                                @else
                                    <span class="whitespace-nowrap rounded-full bg-ok/10 px-2.5 py-0.5 text-xs font-semibold text-ok">Repasse lançado</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm text-suave">
                                <span>{{ Dinheiro::data($x->venda->data_compra->toDateString()) }} · {{ $formaCurta[$x->venda->forma] }}@if ($x->venda->parcelas > 1) {{ $x->venda->parcelas }}x @endif</span>
                                <span class="tabular-nums text-texto">{{ Dinheiro::reais($x->valor, true) }} · taxa ≈ {{ Dinheiro::reais($x->estimada, true) }} ({{ $pct($x->taxa) }})</span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="grid gap-4 md:grid-cols-2">
        <div class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Como a loja cobra</h2>
            <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie text-sm">
                <li class="flex justify-between gap-3 px-4 py-2"><span>Pix, dinheiro e débito</span><b>preço do Pix</b></li>
                <li class="flex justify-between gap-3 px-4 py-2"><span>Crédito à vista ou até 3x</span><b>Pix + {{ number_format($acrescimo * 100, 0) }}%, final ,90</b></li>
            </ul>
            <p class="text-xs text-suave">Os {{ number_format($acrescimo * 100, 0) }}% valem para qualquer crédito: é um preço só para a cliente e cobre a taxa do 3x
                mesmo na faixa mais cara ({{ $pct($m->faixas->first()->c3) }}). No débito vale o preço do Pix: a taxa (até {{ $pct($m->faixas->first()->debito) }})
                cabe na folga que o preço já tem.</p>
        </div>

        <div class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Quanto entra numa venda</h2>
            <form method="GET" class="flex items-end gap-2">
                <input type="hidden" name="mes" value="{{ $mes }}">
                <label class="flex flex-1 flex-col gap-1 text-sm font-medium text-titulo">Preço no Pix (R$)
                    <input name="valor" inputmode="decimal" value="{{ number_format($valor / 100, 2, ',', '') }}"
                        class="rounded-md border border-linha bg-superficie px-3 py-2 text-base font-normal text-texto">
                </label>
                <button class="rounded-md border border-linha px-3 py-2 text-sm">Calcular</button>
            </form>
            <div class="overflow-x-auto rounded-md border border-linha bg-superficie">
                <table class="w-full min-w-[420px] text-sm">
                    <thead class="text-left text-xs uppercase tracking-wider text-suave">
                        <tr><th class="px-3 py-2">Forma</th><th class="px-2 py-2 text-right">Cobra</th><th class="px-2 py-2 text-right">Taxa</th>
                            <th class="px-2 py-2 text-right">Entra</th><th class="px-3 py-2 text-right">Vs. Pix</th></tr>
                    </thead>
                    <tbody class="divide-y divide-linha">
                        @foreach ($simulacao as $s)
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $s->forma }}</td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ Dinheiro::reais($s->cobra, true) }}</td>
                                <td class="px-2 py-2 text-right tabular-nums">{{ $s->taxa ? $pct($s->taxa) : '0%' }}</td>
                                <td class="px-2 py-2 text-right tabular-nums font-semibold">{{ Dinheiro::reais($s->entra, true) }}</td>
                                <td @class(['px-3 py-2 text-right tabular-nums', 'text-ok' => $s->vs_pix >= 0, 'text-ruim' => $s->vs_pix < 0])>
                                    {{ $s->vs_pix >= 0 ? '+' : '−' }} {{ Dinheiro::reais(abs($s->vs_pix), true) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-suave">Na faixa de {{ $curto }}, depois da taxa da maquininha. “Vs. Pix” é a diferença para o que entraria no Pix; não é prejuízo,
                porque o lucro da peça já está no preço.</p>
        </div>
    </section>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Mês a mês</h2>
        <div class="overflow-x-auto rounded-md border border-linha bg-superficie">
            <table class="w-full min-w-[520px] text-sm">
                <thead class="text-left text-xs uppercase tracking-wider text-suave">
                    <tr><th class="px-4 py-2">Mês</th><th class="px-2 py-2 text-right">No cartão</th><th class="px-2 py-2">Faixa aplicada</th>
                        <th class="px-2 py-2 text-right">Taxas estimadas</th><th class="px-4 py-2 text-right">Taxas reais</th></tr>
                </thead>
                <tbody class="divide-y divide-linha">
                    @foreach ($historico as $h)
                        <tr @class(['bg-superficie-2' => $h->mes === $mes])>
                            <td class="px-4 py-2"><a href="{{ route('maquininhas', ['mes' => $h->mes]) }}" class="text-primaria">{{ Painel::nomeMes($h->mes) }}</a></td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ Dinheiro::reais($h->total, true) }}</td>
                            <td class="px-2 py-2">{{ $h->faixa }}</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $h->total ? Dinheiro::reais($h->estimadas, true) : '—' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $h->reais ? Dinheiro::reais($h->reais, true) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-xs text-suave">Faixa aplicada pelo cartão do mês anterior. Taxas reais = “💳 Taxas da maquininha” lançadas no caixa.</p>
    </section>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Taxas por faixa de faturamento</h2>
        <div class="overflow-x-auto rounded-md border border-linha bg-superficie">
            <table class="w-full min-w-[520px] text-sm">
                <thead class="text-left text-xs uppercase tracking-wider text-suave">
                    <tr><th class="px-4 py-2">Faturamento no cartão do mês anterior</th><th class="px-2 py-2 text-right">Débito</th>
                        <th class="px-2 py-2 text-right">Crédito à vista</th><th class="px-2 py-2 text-right">Crédito 2x</th><th class="px-4 py-2 text-right">Crédito 3x</th></tr>
                </thead>
                <tbody class="divide-y divide-linha">
                    @foreach ($m->faixas as $f)
                        <tr @class(['bg-superficie-2' => $f === $m->faixa])>
                            <td class="px-4 py-2 font-medium">{{ $f->nome }}
                                @if ($f === $m->faixa) <span class="ml-1 rounded-full bg-primaria/10 px-2 py-0.5 text-xs font-semibold text-primaria">faixa de {{ $curto }}</span> @endif</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $pct($f->debito) }}</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $pct($f->c1) }}</td>
                            <td @class(['px-2 py-2 text-right tabular-nums', 'text-suave' => $f->c2 === null])>{{ $pct($f->c2) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $pct($f->c3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-xs text-suave">Tabela vigente desde {{ Dinheiro::data($m->faixa->vigente_desde) }}. Algumas bandeiras costumam ser mais caras.
            Onde está “confirmar”: confira no app da maquininha a taxa do crédito em 2x e cadastre em Configurações. Até lá, o app estima o 2x com a taxa do 3x.</p>
    </section>
</x-painel>
