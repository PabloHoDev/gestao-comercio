{{-- Metas e lucro: meta do mês (automática ou definida, também para os próximos meses), lucro, margem, reinvestimento,
     tabela mês a mês e premissas. Mesmo conteúdo do protótipo (telaMetas). --}}
@php
    use App\Services\Loja\Painel;
    $nomeMes = Painel::nomeMes($mes);
    $pct = fn (float $v) => number_format($v * 100, 1, ',', '.').'%';
@endphp
<x-painel titulo="Metas e lucro" aba="metas" :tem-titulo="true">
    <section class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Metas e lucro</p>
            <h1 class="font-serif text-3xl text-titulo">{{ $nomeMes }}</h1>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label class="flex flex-col gap-1 text-xs text-suave">Mês
                <select name="mes" data-ao-mudar class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm text-texto">
                    @foreach ($opcoes->reverse() as $m)
                        <option value="{{ $m }}" @selected($m === $mes)>{{ Painel::nomeMes($m) }}{{ $m > substr($hoje, 0, 7) ? ' (planejar)' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-md border border-linha px-3 py-2 text-sm" data-so-sem-js>Ver</button>
        </form>
    </section>

    <section class="flex flex-col gap-3 rounded-md border border-linha bg-superficie px-4 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-serif text-xl text-titulo">Meta do mês</h2>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                'bg-ok/10 text-ok' => $meta->tom === 'ok', 'bg-atencao/15 text-atencao' => $meta->tom === 'atencao',
                'bg-ruim/10 text-ruim' => $meta->tom === 'ruim', 'bg-superficie-2 text-suave' => $meta->tom === 'neutro'])>{{ $meta->situacao }}</span>
        </div>
        @if ($meta->meta)
            <p class="text-sm"><b class="font-serif text-3xl text-primaria tabular-nums">{{ Dinheiro::reais($meta->meta, true) }}</b>
                <span class="ml-1 rounded-full bg-superficie-2 px-2 py-0.5 text-xs text-suave">{{ $meta->definida ? 'Definida por você' : 'Automática' }}</span></p>
            @if ($meta->definida?->motivo)
                <p class="text-xs text-suave">Motivo: {{ $meta->definida->motivo }}</p>
            @endif
            <x-barra :partes="[[$meta->vendido, $meta->progresso >= 1 ? 'fill-ok' : 'fill-primaria']]" :total="$meta->meta" />
            <p class="text-sm text-suave">Vendido {{ Dinheiro::reais($meta->vendido, true) }} ({{ number_format($meta->progresso * 100, 0, ',', '.') }}%)
                @if ($meta->atual && $meta->falta > 0) · faltam {{ Dinheiro::reais($meta->falta, true) }} em {{ $meta->dias }} {{ $meta->dias === 1 ? 'dia' : 'dias' }}
                    (≈ {{ Dinheiro::reais(intdiv($meta->falta, max(1, $meta->dias)), true) }} por dia) @endif</p>
            @if ($meta->definida && $meta->automatica)
                <p class="text-xs text-suave">A automática seria {{ Dinheiro::reais($meta->automatica, true) }}.</p>
            @endif
        @else
            <p class="text-sm text-suave">Sem meses anteriores com venda para calcular a meta automática. Defina a meta abaixo.</p>
        @endif

        @if ($mes >= substr($hoje, 0, 7))
            <details @if ($errors->has('valor')) open @endif>
                <summary class="cursor-pointer list-none text-sm font-medium text-primaria">{{ $meta->definida ? 'Mudar a meta' : 'Ajustar a meta do mês' }}</summary>
                <form method="POST" action="{{ route('metas.definir') }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                    @csrf
                    <input type="hidden" name="mes" value="{{ $mes }}">
                    <x-campo nome="valor" rotulo="Meta (R$)" inputmode="decimal" required :valor="$meta->meta ? number_format($meta->meta / 100, 2, ',', '') : ''" />
                    <div class="sm:col-span-2"><x-campo nome="motivo" rotulo="Motivo (opcional)" placeholder="Ex.: Natal, campanha de inverno" /></div>
                    <button class="self-start rounded-md bg-primaria px-4 py-2 text-sm font-semibold text-white">Salvar meta</button>
                </form>
            </details>
            @if ($meta->definida)
                <form method="POST" action="{{ route('metas.automatica') }}">
                    @csrf
                    <input type="hidden" name="mes" value="{{ $mes }}">
                    <button class="text-sm text-suave underline underline-offset-4">Voltar ao automático</button>
                </form>
            @endif
        @endif
    </section>

    <section class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <x-numero :rotulo="$meta->aproximado ? 'Lucro (aproximado)' : 'Lucro'" :valor="Dinheiro::reais($meta->lucro, true)" tom="ok" nota="depois do custo e das despesas" />
        <x-numero rotulo="Margem" :valor="$pct($meta->margem)" tom="titulo" :nota="'do estoque: '.$pct($margemEstoque)" />
        <x-numero rotulo="Para reinvestir" :valor="Dinheiro::reais($meta->reinvestir, true)" tom="primaria" :nota="$pct($premissas['Parte do lucro reinvestida']).' do lucro em peças'" />
        <x-numero rotulo="Ticket médio" :valor="Dinheiro::reais($meta->ticket, true)" tom="titulo" :nota="$meta->vendas.' '.($meta->vendas === 1 ? 'venda' : 'vendas')" />
    </section>
    @if ($meta->aproximado)
        <p class="text-xs text-suave">O lucro é aproximado porque há venda sem a peça informada: nela, o app usa a margem média do estoque.
            <a href="{{ route('vendas.index', ['sem_peca' => 1]) }}" class="font-semibold text-primaria underline underline-offset-4">Ver as vendas sem peça →</a></p>
    @endif

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Meta e vendido, mês a mês</h2>
        <div class="overflow-x-auto rounded-md border border-linha bg-superficie">
            <table class="w-full min-w-[520px] text-sm">
                <thead class="text-left text-xs uppercase tracking-wider text-suave">
                    <tr><th class="px-4 py-2">Mês</th><th class="px-2 py-2 text-right">Vendido</th><th class="px-2 py-2 text-right">Meta</th>
                        <th class="px-2 py-2 text-right">%</th><th class="px-2 py-2 text-right">Lucro</th><th class="px-4 py-2">Situação</th></tr>
                </thead>
                <tbody class="divide-y divide-linha">
                    @foreach ($serie as $s)
                        <tr @class(['bg-superficie-2' => $s->mes === $mes])>
                            <td class="px-4 py-2"><a href="{{ route('metas.index', ['mes' => $s->mes]) }}" class="text-primaria">{{ Painel::nomeMes($s->mes) }}</a></td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ Dinheiro::reais($s->vendido, true) }}</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $s->meta ? Dinheiro::reais($s->meta, true) : '—' }}</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ $s->meta ? number_format($s->progresso * 100, 0, ',', '.').'%' : '—' }}</td>
                            <td class="px-2 py-2 text-right tabular-nums">{{ Dinheiro::reais($s->lucro, true) }}{{ $s->aproximado ? '*' : '' }}</td>
                            <td class="px-4 py-2 text-xs">{{ $s->situacao }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-xs text-suave">* lucro aproximado (venda sem peça informada).</p>
    </section>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Premissas</h2>
        <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie text-sm">
            @foreach ($premissas as $nome => $valor)
                <li class="flex justify-between px-4 py-2"><span>{{ $nome }}</span><b class="tabular-nums">{{ $pct($valor) }}</b></li>
            @endforeach
        </ul>
        <p class="text-xs text-suave">Meta automática = média dos até 3 meses anteriores com venda + {{ $pct($premissas['Crescimento da meta ao mês']) }}, arredondada para cima em R$ 50.
            As premissas são alteradas em Configurações, por quem administra o sistema.</p>
    </section>
</x-painel>
