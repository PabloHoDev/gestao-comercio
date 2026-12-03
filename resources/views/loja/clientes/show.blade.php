{{-- Ficha da cliente: números, próxima parcela, "Cobrar/Chamar no WhatsApp" com mensagem pronta, Dar baixa, Nova venda,
     ficha editável (WhatsApp, cliente desde, preferências, observações) e histórico de compras. Protótipo: abrirCliente. --}}
@php
    use App\Services\Loja\Clientes;
    $cl = $c->cliente;
    $selo = ['atrasada' => 'bg-ruim/10 text-ruim', 'aberto' => 'bg-primaria/10 text-primaria', 'pago' => 'bg-ok/10 text-ok', 'sem_compra' => 'bg-superficie-2 text-suave'];
    $seloRel = ['nova' => 'bg-primaria/10 text-primaria', 'recorrente' => 'bg-ok/10 text-ok', 'sumida' => 'bg-superficie-2 text-suave', 'sem_compra' => 'bg-superficie-2 text-suave'];
    $areaCls = 'w-full rounded-md border border-linha bg-superficie px-3 py-2.5 text-base text-texto outline-none focus:border-primaria';
@endphp
<x-painel :titulo="$cl->nome" aba="clientes" :voltar="route('clientes.index')" :tem-titulo="true">
    <section class="flex flex-col gap-1">
        <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Cliente</p>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="font-serif text-3xl text-titulo">{{ $cl->nome }}</h1>
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $selo[$c->situacao] }}">{{ Clientes::SITUACOES[$c->situacao] }}</span>
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $seloRel[$c->relacao] }}">{{ Clientes::RELACOES[$c->relacao] }}</span>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <x-numero rotulo="Comprado" :valor="Dinheiro::reais($c->comprado, true)" tom="titulo" />
        <x-numero rotulo="Em aberto" :valor="Dinheiro::reais($c->em_aberto, true)" :tom="$c->atrasado > 0 ? 'ruim' : 'primaria'"
            :nota="$c->atrasado > 0 ? Dinheiro::reais($c->atrasado, true).' atrasado' : null" />
        <x-numero rotulo="Compras" :valor="(string) $c->compras" tom="titulo" />
        <x-numero rotulo="Ticket médio" :valor="Dinheiro::reais($c->ticket, true)" tom="titulo" />
    </section>

    <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie text-sm">
        <li class="flex justify-between gap-3 px-4 py-2"><span class="text-suave">Última compra</span>
            <b>{{ $c->ultima ? Dinheiro::data($c->ultima).' · '.($c->dias === 0 ? 'hoje' : 'há '.$c->dias.' '.($c->dias === 1 ? 'dia' : 'dias')) : '—' }}</b></li>
        <li class="flex justify-between gap-3 px-4 py-2"><span class="text-suave">Tipo favorito</span><b>{{ $c->favorito ?? '— (vendas sem peça)' }}</b></li>
        @if ($c->proxima)
            <li class="flex justify-between gap-3 px-4 py-2"><span class="text-suave">Próxima parcela</span>
                <b @class(['text-ruim' => $c->proxima->parcela->situacao === 'atrasada'])>{{ Dinheiro::reais($c->proxima->parcela->falta, true) }} ·
                    {{ $c->proxima->parcela->situacao === 'atrasada' ? 'venceu' : 'vence' }} {{ Dinheiro::data($c->proxima->parcela->vencimento) }}
                    ({{ $c->proxima->venda->codigo }})</b></li>
        @endif
    </ul>

    <section class="flex flex-wrap gap-2">
        @if ($c->whatsLink)
            <a href="{{ $c->whatsLink }}" target="_blank" rel="noopener noreferrer"
                class="rounded-md bg-ok px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">{{ $c->proxima ? 'Cobrar no WhatsApp' : 'Chamar no WhatsApp' }}</a>
        @else
            <span class="rounded-md border border-dashed border-linha px-4 py-2.5 text-sm text-suave">Cadastre o WhatsApp abaixo para {{ $c->proxima ? 'cobrar' : 'chamar' }}</span>
        @endif
        @if ($c->proxima)
            <a href="{{ route('vendas.show', $c->proxima->venda) }}" class="rounded-md border border-primaria px-4 py-2.5 text-sm font-semibold text-primaria hover:bg-superficie">Dar baixa</a>
        @endif
        <a href="{{ route('vendas.create', ['cliente' => $cl->nome]) }}" class="rounded-md border border-linha bg-superficie px-4 py-2.5 text-sm font-semibold text-titulo hover:border-primaria">+ Nova venda</a>
    </section>
    @if ($c->whatsLink)
        <details class="text-sm">
            <summary class="cursor-pointer list-none text-suave underline underline-offset-4">Ver a mensagem</summary>
            <p class="mt-2 whitespace-pre-line rounded-md border border-linha bg-superficie px-4 py-3">{{ $c->mensagem }}</p>
        </details>
    @endif

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Ficha</h2>
        <form method="POST" action="{{ route('clientes.update', $cl) }}" class="grid gap-3 rounded-md border border-linha bg-superficie px-4 py-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <div class="sm:col-span-2"><x-campo nome="nome" rotulo="Nome (como aparece no Pix)" required maxlength="150" :valor="$cl->nome" /></div>
            <x-campo nome="whatsapp" rotulo="WhatsApp" tipo="tel" inputmode="tel" autocomplete="off" placeholder="(11) 9 0000-0000" :valor="$cl->whatsapp" />
            <x-campo nome="cliente_desde" rotulo="Cliente desde" tipo="date" :max="$hoje" :valor="$cl->cliente_desde?->toDateString() ?? $c->primeira" />
            <div class="sm:col-span-2"><x-campo nome="preferencias" rotulo="Preferências" autocomplete="off" maxlength="500"
                placeholder="Ex.: brincos pequenos, dourado, presente para a filha" :valor="$cl->preferencias" /></div>
            <label class="flex flex-col gap-1 sm:col-span-2">
                <span class="text-sm font-medium text-titulo">Observações</span>
                <textarea name="observacoes" rows="2" maxlength="1000" placeholder="Ex.: prefere pagar dia 10" class="{{ $areaCls }}">{{ old('observacoes', $cl->observacoes) }}</textarea>
                @error('observacoes') <span class="text-sm text-ruim">{{ $message }}</span> @enderror
            </label>
            <div class="sm:col-span-2"><button class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">Salvar ficha</button></div>
        </form>
    </section>

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Histórico de compras</h2>
        @if ($c->vendas->isEmpty())
            <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhuma venda registrada.</p>
        @else
            <ul class="flex flex-col gap-2">
                @foreach ($c->vendas as $v)
                    @php $s = $c->situacoes[$v->id] ?? null; @endphp
                    <li>
                        <a href="{{ route('vendas.show', $v) }}" class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 hover:border-primaria">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-titulo">{{ $v->codigo }} · {{ Dinheiro::data($v->data_compra->toDateString()) }}</span>
                                @if ($s) <x-situacao :valor="$s->situacao" /> @endif
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm text-suave">
                                <span class="min-w-0 truncate">{{ $v->itens->map(fn ($i) => $i->produto?->descricao ?? $i->descricao)->implode(' · ') ?: 'Sem peça' }}
                                    · {{ \App\Services\Loja\Vendas::FORMAS[$v->forma] }}@if ($v->parcelas > 1) {{ $v->parcelas }}x @endif</span>
                                <span class="tabular-nums text-texto">{{ Dinheiro::reais($v->valor) }}</span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-painel>
