{{-- Visão geral: hoje (não muda com o mês), o mês escolhido, meta, esta semana, gráfico mês a mês, patrimônio,
     formas de pagamento e o que mais vende. --}}
@php
    use App\Services\Loja\Painel;
    [$dv, $tv] = Painel::variacao($linha->vendido, $anterior?->vendido, $nomeAnterior);
    [$dr, $tr] = Painel::variacao($linha->recebido, $anterior?->recebido, $nomeAnterior);
    $nomeMes = Painel::nomeMes($mes);
    $somaEntra = $semana['entra']->sum(fn ($x) => $x->parcela->falta);
    $somaSai = $semana['sai']->sum(fn ($x) => (int) round($x->valor * 100));
    $totalFormas = max(1, $formas->sum('valor'));
    $maxTipos = max(1, $tipos->max('vendidas'));
    $cores = ['fill-primaria', 'fill-detalhe', 'fill-[#C98272]', 'fill-ok', 'fill-ouro', 'fill-suave'];
@endphp
<x-painel titulo="Visão geral" aba="inicio" :tem-titulo="true">
    <section class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Visão geral</p>
            <h1 class="font-serif text-3xl text-titulo">Como está a loja</h1>
            <p class="text-sm text-suave">Olá, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}. Hoje é {{ Dinheiro::data($hoje) }}.</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label class="flex flex-col gap-1 text-xs text-suave">Mês
                <select name="mes" data-ao-mudar class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm text-texto">
                    @foreach ($futuros->reverse() as $m)
                        <option value="{{ $m }}" @selected($m === $mes)>{{ Painel::nomeMes($m) }} (previsão)</option>
                    @endforeach
                    @foreach ($meses->reverse() as $m)
                        <option value="{{ $m->mes }}" @selected($m->mes === $mes)>{{ Painel::nomeMes($m->mes) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-md border border-linha px-3 py-2 text-sm" data-so-sem-js>Ver</button>
        </form>
    </section>

    <section class="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Atalhos">
        <a href="{{ route('vendas.create') }}" class="rounded-md bg-primaria px-3 py-3 text-center text-sm font-semibold text-white hover:opacity-90">+ Nova venda</a>
        <a href="{{ route('receber.index') }}" class="rounded-md border border-primaria px-3 py-3 text-center text-sm font-semibold text-primaria hover:bg-superficie">Dar baixa</a>
        <a href="{{ route('caixa.create') }}" class="rounded-md border border-linha bg-superficie px-3 py-3 text-center text-sm font-semibold text-titulo hover:border-primaria">+ Despesa ou aporte</a>
        <a href="{{ route('estoque.notas.create') }}" class="rounded-md border border-linha bg-superficie px-3 py-3 text-center text-sm font-semibold text-titulo hover:border-primaria">+ Nota fiscal</a>
    </section>

    @if ($campanha)
        <section class="flex flex-col gap-1 rounded-md bg-ok px-4 py-4 text-[#F3ECDD]">
            <p class="text-xs uppercase tracking-[0.2em] text-[#D9B27A]">Campanha no ar</p>
            <p class="font-serif text-2xl">{{ $campanha->nome }}</p>
            <p class="text-sm">Até {{ Dinheiro::data($campanha->fim->toDateString()) }} · {{ (int) round($campanha->desconto_pix * 100) }}% off no Pix ·
                até {{ $campanha->parcelas_max }}x sem juros @if ($campanha->leve2_entrega_gratis) · leve 2, a entrega é grátis @endif</p>
            <p class="mt-1 text-sm text-[#D9B27A]">{{ $campanhaQtd }} {{ $campanhaQtd === 1 ? 'venda' : 'vendas' }} na campanha · {{ Dinheiro::reais($campanhaTotal, true) }}</p>
        </section>
    @endif

    @if ($vendasSemPeca->isNotEmpty())
        <div class="flex flex-col gap-2 rounded-md border border-atencao/30 bg-atencao/10 px-4 py-3 text-sm" role="status">
            <span><strong class="text-atencao">{{ $vendasSemPeca->count() }} {{ $vendasSemPeca->count() === 1 ? 'venda está' : 'vendas estão' }} sem a peça informada.</strong>
                O lucro dessas vendas é aproximado (usa a margem média). Abra a venda e toque em “Ligar peça”.</span>
            <span class="flex flex-wrap gap-1.5">
                @foreach ($vendasSemPeca as $v)
                    <a href="{{ route('vendas.show', $v) }}" class="rounded-full border border-atencao/40 bg-superficie px-2.5 py-0.5 text-xs font-semibold text-atencao hover:border-atencao">{{ $v->codigo }} · {{ \Illuminate\Support\Str::before($v->cliente->nome, ' ') }}</a>
                @endforeach
                <a href="{{ route('vendas.index', ['sem_peca' => 1]) }}" class="px-1 py-0.5 text-xs font-semibold text-atencao underline underline-offset-4">ver todas →</a>
            </span>
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <section class="flex flex-col gap-2">
            <p class="text-xs uppercase tracking-wider text-suave">Hoje · <b class="text-titulo">{{ Dinheiro::data($hoje) }}</b> · não muda com o mês</p>
            <div class="grid grid-cols-2 gap-2">
                <div class="col-span-2 flex flex-col gap-0.5 rounded-md bg-primaria px-4 py-3 text-white sm:col-span-1">
                    <span class="text-xs uppercase tracking-wider text-[#D9B27A]">Patrimônio estimado</span>
                    <span class="font-serif text-2xl font-semibold tabular-nums">{{ Dinheiro::reais($patrimonio['total'], true) }}</span>
                    <span class="text-xs text-white/80">Estoque pelo custo + a receber + dinheiro nas contas</span>
                </div>
                <x-numero class="col-span-2 sm:col-span-1" rotulo="A receber" :valor="Dinheiro::reais($patrimonio['receber'], true)" tom="titulo"
                    :nota="$patrimonio['atraso'] > 0 ? Dinheiro::reais($patrimonio['atraso'], true).' em atraso' : 'Nada em atraso'" />
            </div>
        </section>
        <section class="flex flex-col gap-2">
            <p class="text-xs uppercase tracking-wider text-suave">Mês · <b class="text-titulo">{{ $nomeMes }}</b> · {{ $futuro ? 'previsão' : 'muda com o filtro' }}</p>
            @if ($futuro)
                <div class="grid grid-cols-2 gap-2">
                    <x-numero rotulo="Previsto para entrar" :valor="Dinheiro::reais($previstoMes?->valor ?? 0, true)" tom="ok"
                        :nota="($previstoMes?->n ?? 0).' parcela(s) já vendidas'" />
                    <x-numero rotulo="Vendido" valor="—" tom="titulo" nota="o mês ainda não começou" />
                </div>
            @else
                <div class="grid grid-cols-2 gap-2">
                    <x-numero rotulo="Vendido" :valor="Dinheiro::reais($linha->vendido, true)" :nota="$dv" :tom="$tv === 'desce' ? 'ruim' : 'primaria'" />
                    <x-numero rotulo="Recebido" :valor="Dinheiro::reais($linha->recebido, true)" :nota="$dr" tom="ok" />
                </div>
            @endif
        </section>
    </div>

    <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-serif text-xl text-titulo">Meta de {{ $nomeMes }}</h2>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                'bg-ok/10 text-ok' => $meta->tom === 'ok', 'bg-atencao/15 text-atencao' => $meta->tom === 'atencao',
                'bg-ruim/10 text-ruim' => $meta->tom === 'ruim', 'bg-superficie-2 text-suave' => $meta->tom === 'neutro'])>{{ $meta->situacao }}</span>
        </div>
        @if ($meta->meta)
            <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                <span><b class="font-serif text-2xl text-primaria tabular-nums">{{ Dinheiro::reais($meta->vendido, true) }}</b>
                    <span class="text-suave">de {{ Dinheiro::reais($meta->meta, true) }} ({{ number_format($meta->progresso * 100, 0, ',', '.') }}%)</span></span>
                <span class="text-xs text-suave">{{ $meta->definida ? 'Definida por você' : 'Automática' }}@if ($meta->atual && $meta->falta > 0) · faltam {{ $meta->dias }} {{ $meta->dias === 1 ? 'dia' : 'dias' }} @endif</span>
            </div>
            <x-barra :partes="[[$meta->vendido, $meta->progresso >= 1 ? 'fill-ok' : 'fill-primaria']]" :total="$meta->meta" />
        @else
            <p class="text-sm text-suave">Ainda não há meses anteriores com venda para calcular a meta automática. Você pode definir uma.</p>
        @endif
        <p class="text-sm text-suave">Lucro {{ $meta->aproximado ? 'aproximado' : '' }} do mês: <b class="text-texto">{{ Dinheiro::reais($meta->lucro, true) }}</b>
            · para reinvestir: <b class="text-texto">{{ Dinheiro::reais($meta->reinvestir, true) }}</b>
            · <a href="{{ route('metas.index', ['mes' => $mes]) }}" class="text-primaria underline underline-offset-4">Metas e lucro ›</a></p>
    </section>

    <div class="grid gap-4 md:grid-cols-2">
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4">
            <div class="flex items-baseline justify-between"><h2 class="font-serif text-xl text-titulo">Entra nesta semana</h2>
                <a href="{{ route('receber.index') }}" class="text-sm text-primaria">Ver tudo ›</a></div>
            <p class="text-xs text-suave">{{ $semana['entra']->isEmpty() ? 'Nada vence nos próximos 7 dias.' : Dinheiro::reais($somaEntra, true).' · '.$semana['entra']->count().' parcela(s), atrasadas primeiro' }}</p>
            <ul class="divide-y divide-linha">
                @foreach ($semana['entra']->take(5) as $x)
                    @php $v = $vendasSemana[$x->venda_id]; @endphp
                    <li class="flex items-center justify-between gap-2 py-2 text-sm">
                        <a href="{{ route('vendas.show', $v) }}" class="min-w-0 truncate"><b class="text-titulo">{{ $x->parcela->pagador === 'maquininha' ? 'Maquininha' : $v->cliente->nome }}</b>
                            <span class="text-xs text-suave">· {{ $v->codigo }} · {{ Dinheiro::data($x->parcela->vencimento) }}</span></a>
                        <span class="flex items-center gap-2 whitespace-nowrap"><span class="tabular-nums">{{ Dinheiro::reais($x->parcela->falta, true) }}</span><x-dias :vencimento="$x->parcela->vencimento" :hoje="$hoje" :maquininha="$x->parcela->pagador === 'maquininha'" /></span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4">
            <div class="flex items-baseline justify-between"><h2 class="font-serif text-xl text-titulo">Sai nesta semana</h2>
                <a href="{{ route('caixa.index') }}" class="text-sm text-primaria">Ver caixa ›</a></div>
            <p class="text-xs text-suave">{{ $semana['sai']->isEmpty() ? 'Nenhuma conta vence nesta semana.' : Dinheiro::reais($somaSai, true).' em contas a pagar' }}</p>
            <ul class="divide-y divide-linha">
                @foreach ($semana['sai']->take(5) as $c)
                    <li class="flex items-center justify-between gap-2 py-2 text-sm">
                        <span class="min-w-0 truncate">{{ $c->descricao }} <span class="text-xs text-suave">· {{ Dinheiro::data($c->data) }}</span></span>
                        <span @class(['whitespace-nowrap tabular-nums', 'text-ruim' => $c->data < $hoje])>{{ Dinheiro::reais($c->valor) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    @if ($futuro && $previstoMes)
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4">
            <div class="flex items-baseline justify-between"><h2 class="font-serif text-xl text-titulo">O que deve entrar em {{ mb_strtolower($nomeMes) }}</h2>
                <a href="{{ route('receber.index', ['mes' => $mes]) }}" class="text-sm text-primaria">Ver em Receber ›</a></div>
            <ul class="divide-y divide-linha">
                @foreach ($previstoMes->itens as $x)
                    @php $v = $vendasPrevisao[$x->venda_id]; @endphp
                    <li class="flex items-center justify-between gap-2 py-2 text-sm">
                        <a href="{{ route('vendas.show', $v) }}" class="min-w-0 truncate"><b class="text-titulo">{{ $x->parcela->pagador === 'maquininha' ? 'Maquininha' : $v->cliente->nome }}</b>
                            <span class="text-xs text-suave">· {{ $v->codigo }} · parcela {{ $x->parcela->numero }}/{{ $v->parcelas }} · {{ Dinheiro::data($x->parcela->vencimento) }}</span></a>
                        <span class="whitespace-nowrap tabular-nums">{{ Dinheiro::reais($x->parcela->falta, true) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($previsao->meses->isNotEmpty() || $previsao->atraso->n)
        @php $maxPrev = max(1, $previsao->meses->max('valor') ?? 0, $previsao->atraso->valor); @endphp
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4">
            <div class="flex items-baseline justify-between gap-2"><h2 class="font-serif text-xl text-titulo">A receber nos próximos meses</h2>
                <a href="{{ route('receber.index') }}" class="text-sm text-primaria">Ver tudo ›</a></div>
            <p class="text-xs text-suave">Parcelas já vendidas, pelo mês em que vencem (crediário e repasse da maquininha). Não conta vendas que ainda vão acontecer.</p>
            <ul class="flex flex-col gap-2.5">
                @if ($previsao->atraso->n)
                    <li><a href="{{ route('receber.index', ['ver' => 'atrasadas']) }}" class="flex flex-col gap-1 rounded hover:bg-fundo">
                        <span class="flex items-baseline justify-between gap-2 text-sm"><b class="text-ruim">Em atraso</b>
                            <span class="tabular-nums text-ruim">{{ Dinheiro::reais($previsao->atraso->valor, true) }} <span class="text-xs">· {{ $previsao->atraso->n }} parcela(s)</span></span></span>
                        <x-barra :partes="[[$previsao->atraso->valor, 'fill-ruim']]" :total="$maxPrev" />
                    </a></li>
                @endif
                @foreach ($previsao->meses as $p)
                    <li><a href="{{ route('receber.index', ['mes' => $p->mes]) }}" class="flex flex-col gap-1 rounded hover:bg-fundo">
                        <span class="flex items-baseline justify-between gap-2 text-sm"><b class="text-titulo">{{ Painel::nomeMes($p->mes) }}</b>
                            <span class="tabular-nums">{{ Dinheiro::reais($p->valor, true) }} <span class="text-xs text-suave">· {{ $p->n }} parcela(s)@if ($p->maquininha) · {{ Dinheiro::reais($p->maquininha, true) }} da maquininha @endif</span></span></span>
                        <x-barra :partes="[[$p->valor, 'fill-ok']]" :total="$maxPrev" />
                    </a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-4 md:grid-cols-3">
        <section class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-4 md:col-span-2">
            <h2 class="font-serif text-xl text-titulo">Vendido e recebido, mês a mês</h2>
            <x-grafico-barras :linhas="$meses" :series="[['vendido', 'fill-primaria', 'Vendido'], ['recebido', 'fill-detalhe', 'Recebido']]"
                :selecionado="$mes" :link="fn ($m) => route('inicio', ['mes' => $m])" titulo="Vendido e recebido nos últimos 12 meses" />
        </section>
        <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
            <h2 class="font-serif text-xl text-titulo">Do que é feito o patrimônio</h2>
            <p class="text-xs text-suave">{{ $patrimonio['pecas'] }} peças em estoque, valendo {{ Dinheiro::reais($patrimonio['estoque_venda'], true) }} pelo preço do Pix.</p>
            <x-barra :partes="[[$patrimonio['estoque'], 'fill-primaria'], [$patrimonio['receber'], 'fill-[#C98272]'], [max(0, $patrimonio['caixa']), 'fill-detalhe']]" />
            <ul class="flex flex-col gap-1.5 text-sm">
                @foreach ([['Estoque pelo custo', $patrimonio['estoque'], 'fill-primaria'], ['A receber', $patrimonio['receber'], 'fill-[#C98272]'], ['Dinheiro nas contas', $patrimonio['caixa'], 'fill-detalhe']] as [$nome, $valor, $cor])
                    <li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><svg viewBox="0 0 10 10" class="h-2.5 w-2.5" aria-hidden="true"><rect width="10" height="10" rx="2" class="{{ $cor }}" /></svg>{{ $nome }}</span>
                        <b class="tabular-nums">{{ Dinheiro::reais($valor, true) }}</b></li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-serif text-xl text-titulo">Formas de pagamento</h2>
                <div class="flex gap-1 text-xs" role="group" aria-label="Ver formas de pagamento por">
                    @foreach (['vendido' => 'Vendido', 'recebido' => 'Recebido'] as $v => $n)
                        <a href="{{ route('inicio', ['mes' => $mes, 'formas' => $v]) }}" @class(['rounded-full border px-3 py-1', 'border-primaria bg-primaria text-white' => $visaoFormas === $v,
                            'border-linha text-suave' => $visaoFormas !== $v]) @if ($visaoFormas === $v) aria-current="true" @endif>{{ $n }}</a>
                    @endforeach
                </div>
            </div>
            <p class="text-xs text-suave">{{ $visaoFormas === 'vendido' ? 'Como as clientes pagaram as compras de '.mb_strtolower($nomeMes).'.' : 'O que entrou em '.mb_strtolower($nomeMes).'.' }}</p>
            @forelse ($formas as $k => $f)
                <div class="flex flex-col gap-1">
                    <div class="flex justify-between gap-2 text-sm"><span>{{ $f->nome }}</span>
                        <b class="tabular-nums">{{ Dinheiro::reais($f->valor, true) }} · {{ number_format($f->valor / $totalFormas * 100, 0, ',', '.') }}%</b></div>
                    <x-barra :partes="[[$f->valor, $cores[$k % count($cores)]]]" :total="$totalFormas" />
                </div>
            @empty
                <p class="text-sm text-suave">{{ $visaoFormas === 'vendido' ? 'Nenhuma venda' : 'Nenhum recebimento' }} em {{ mb_strtolower($nomeMes) }}.</p>
            @endforelse
        </section>
        <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
            <h2 class="font-serif text-xl text-titulo">O que mais vende</h2>
            <p class="text-xs text-suave">Peças vendidas por tipo (desde o início) e quantas ainda estão disponíveis.</p>
            @foreach ($tipos as $k => $t)
                <div class="flex flex-col gap-1">
                    <div class="flex justify-between gap-2 text-sm"><span>{{ $t->tipo }}</span>
                        <b class="tabular-nums">{{ $t->vendidas }} {{ $t->vendidas === 1 ? 'vendida' : 'vendidas' }} · {{ $t->disponiveis }} disp.</b></div>
                    <x-barra :partes="[[$t->vendidas, $cores[$k % count($cores)]]]" :total="$maxTipos" />
                </div>
            @endforeach
        </section>
    </div>

    <section class="flex flex-col gap-2">
        <div class="flex items-baseline justify-between">
            <h2 class="font-serif text-xl text-titulo">Saldo das contas</h2>
            <a href="{{ route('caixa.index') }}" class="text-sm text-primaria underline underline-offset-4">Caixa</a>
        </div>
        <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
            @foreach ($contas as $c)
                <x-numero :rotulo="$c->nome.($c->mistura_pf ? ' 🚩' : '')" :valor="Dinheiro::reais($c->saldo, true)" :tom="$c->saldo < 0 ? 'ruim' : 'titulo'" />
            @endforeach
        </div>
    </section>
</x-painel>
