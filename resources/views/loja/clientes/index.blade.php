{{-- Clientes: números no topo, busca, filtros por situação e relacionamento, lista (atrasadas primeiro). Protótipo: telaClientes. --}}
@php
    use App\Services\Loja\Clientes;
    $aberto = $todas->sum('em_aberto');
    $devendo = $todas->where('em_aberto', '>', 0)->count();
    $atrasadas = $todas->where('atrasado', '>', 0);
    $compras = $todas->sum('compras');
    $selo = [
        'atrasada' => 'bg-ruim/10 text-ruim', 'aberto' => 'bg-primaria/10 text-primaria', 'pago' => 'bg-ok/10 text-ok', 'sem_compra' => 'bg-superficie-2 text-suave',
    ];
    $seloRel = ['nova' => 'bg-primaria/10 text-primaria', 'recorrente' => 'bg-ok/10 text-ok', 'sumida' => 'bg-superficie-2 text-suave', 'sem_compra' => 'bg-superficie-2 text-suave'];
    $filtro = fn (array $muda) => route('clientes.index', array_filter(array_merge(['q' => $busca, 'situacao' => $situacao, 'tipo' => $relacao], $muda)));
    $chip = 'rounded-full border px-3 py-1 text-sm';
@endphp
<x-painel titulo="Clientes" aba="clientes" :tem-titulo="true">
    <section>
        <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Clientes</p>
        <h1 class="font-serif text-3xl text-titulo">Quem compra e como está pagando</h1>
        <p class="text-sm text-suave">Toque numa cliente para ver a ficha, editar o WhatsApp e cobrar.</p>
    </section>

    <section class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <x-numero rotulo="Clientes" :valor="(string) $todas->count()" tom="titulo"
            :nota="$todas->where('relacao', 'nova')->count().' novas · '.$todas->where('relacao', 'recorrente')->count().' recorrentes'" />
        <x-numero rotulo="Em aberto" :valor="Dinheiro::reais($aberto, true)" :nota="$devendo.' '.($devendo === 1 ? 'cliente devendo' : 'clientes devendo')" />
        <x-numero rotulo="Atrasado" :valor="Dinheiro::reais($atrasadas->sum('atrasado'), true)" :tom="$atrasadas->isEmpty() ? 'ok' : 'ruim'"
            :nota="$atrasadas->isEmpty() ? 'Ninguém atrasado' : $atrasadas->count().' '.($atrasadas->count() === 1 ? 'cliente' : 'clientes').' · cobrar'" />
        <x-numero rotulo="Ticket médio" :valor="Dinheiro::reais($compras ? intdiv($todas->sum('comprado'), $compras) : 0, true)" tom="titulo" nota="por compra" />
    </section>

    <form method="GET" class="flex gap-2">
        <input type="hidden" name="situacao" value="{{ $situacao }}">
        <input type="hidden" name="tipo" value="{{ $relacao }}">
        <input name="q" value="{{ $busca }}" type="search" placeholder="Nome ou WhatsApp" aria-label="Buscar cliente"
            class="min-w-0 flex-1 rounded-md border border-linha bg-superficie px-3 py-2 text-base">
        <button class="rounded-md border border-linha px-3 py-2 text-sm">Buscar</button>
    </form>

    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Situação">
            @foreach (['' => 'Todas', 'atrasada' => 'Atrasadas', 'aberto' => 'Em aberto', 'pago' => 'Pagas'] as $chave => $nome)
                @php $n = $achadas->filter(fn ($c) => (! $chave || $c->situacao === $chave) && (! $relacao || $c->relacao === $relacao))->count(); @endphp
                <a href="{{ $filtro(['situacao' => $chave]) }}" @class([$chip, 'border-primaria bg-primaria text-white' => $situacao === $chave,
                    'border-linha bg-superficie text-titulo' => $situacao !== $chave]) @if ($situacao === $chave) aria-current="true" @endif>{{ $nome }} ({{ $n }})</a>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Relacionamento">
            @foreach (['' => 'Todos os tipos', 'nova' => 'Novas', 'recorrente' => 'Recorrentes', 'sumida' => 'Sumidas (+90 dias)'] as $chave => $nome)
                @php $n = $achadas->filter(fn ($c) => (! $situacao || $c->situacao === $situacao) && (! $chave || $c->relacao === $chave))->count(); @endphp
                <a href="{{ $filtro(['tipo' => $chave]) }}" @class([$chip, 'border-detalhe bg-detalhe/15 font-semibold text-titulo' => $relacao === $chave,
                    'border-linha bg-superficie text-titulo' => $relacao !== $chave]) @if ($relacao === $chave) aria-current="true" @endif>{{ $nome }} ({{ $n }})</a>
            @endforeach
        </div>
    </div>

    @if ($lista->isEmpty())
        <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">
            {{ $todas->isEmpty() ? 'Nenhuma cliente ainda. Elas aparecem quando a primeira venda é registrada.' : 'Nenhuma cliente aqui. Troque os filtros ou a busca.' }}</p>
    @else
        <ul class="flex flex-col gap-2">
            @foreach ($lista as $c)
                <li>
                    <a href="{{ route('clientes.show', $c->cliente) }}" class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 hover:border-primaria">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0 truncate font-semibold text-titulo">{{ $c->nome }}</span>
                            <span class="flex shrink-0 gap-1">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $seloRel[$c->relacao] }}">{{ Clientes::RELACOES[$c->relacao] }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $selo[$c->situacao] }}">{{ Clientes::SITUACOES[$c->situacao] }}</span>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm text-suave">
                            <span>{{ $c->compras }} {{ $c->compras === 1 ? 'compra' : 'compras' }} · {{ Dinheiro::reais($c->comprado, true) }}
                                @if ($c->ultima) · última {{ Dinheiro::data($c->ultima) }} ({{ $c->dias === 0 ? 'hoje' : 'há '.$c->dias.' '.($c->dias === 1 ? 'dia' : 'dias') }}) @endif</span>
                            @if ($c->em_aberto > 0)
                                <span class="tabular-nums text-texto">em aberto {{ Dinheiro::reais($c->em_aberto, true) }}
                                    @if ($c->atrasado > 0) · <span class="text-ruim">{{ Dinheiro::reais($c->atrasado, true) }} atrasado</span> @endif</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-painel>
