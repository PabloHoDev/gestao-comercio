{{-- Vendas: busca por cliente, filtro de mês, cada venda com valor, forma e situação. --}}
<x-painel titulo="Vendas" aba="vendas">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('vendas.create') }}" class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Nova venda</a>
        <form method="GET" class="flex flex-1 flex-wrap gap-2">
            @if ($ver) <input type="hidden" name="ver" value="{{ $ver }}"> @endif
            @if ($forma) <input type="hidden" name="forma" value="{{ $forma }}"> @endif
            <input name="q" value="{{ $busca }}" placeholder="Buscar cliente" class="min-w-0 flex-1 rounded-md border border-linha bg-superficie px-3 py-2 text-base">
            <select name="mes" data-ao-mudar class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm">
                <option value="">Todos os meses</option>
                @foreach ($meses as $m)
                    <option value="{{ $m }}" @selected($m === $mes)>{{ ucfirst(\Carbon\Carbon::parse($m.'-01')->locale('pt_BR')->translatedFormat('F/Y')) }}</option>
                @endforeach
            </select>
            <button class="rounded-md border border-linha px-3 py-2 text-sm">Filtrar</button>
        </form>
    </div>

    @if ($forma)
        <p class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-atencao/30 bg-atencao/10 px-4 py-2 text-sm text-atencao" role="status">
            <span>Mostrando só as vendas no {{ mb_strtolower(\App\Services\Loja\Vendas::FORMAS[$forma]) }}{{ $mes ? ' · '.ucfirst(\Carbon\Carbon::parse($mes.'-01')->locale('pt_BR')->translatedFormat('F/Y')) : '' }}.</span>
            <a href="{{ route('vendas.index') }}" class="font-semibold underline underline-offset-4">Ver todas</a>
        </p>
    @endif

    <x-filtros :itens="$filtros" :atual="$ver" rotulo="Situação das vendas" />

    @php
        $total = $vendas->sum(fn ($v) => (int) round($v->valor * 100));
        $falta = $vendas->sum(fn ($v) => $situacoes[$v->id]->falta ?? 0);
    @endphp
    <p class="text-sm text-suave">{{ $vendas->count() }} {{ $vendas->count() === 1 ? 'venda' : 'vendas' }} · {{ Dinheiro::reais($total, true) }} ·
        falta receber {{ Dinheiro::reais($falta, true) }}</p>

    @if ($vendas->isEmpty())
        <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhuma venda aqui ainda. Toque em “+ Nova venda”.</p>
    @else
        <ul class="flex flex-col gap-2">
            @foreach ($vendas as $v)
                @php $s = $situacoes[$v->id] ?? null; @endphp
                <li>
                    <a href="{{ route('vendas.show', $v) }}" class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 hover:border-primaria">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-titulo">{{ $v->codigo }} · {{ $v->cliente->nome }}</span>
                            @if ($s) <x-situacao :valor="$s->situacao" /> @endif
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm text-suave">
                            <span>{{ Dinheiro::data($v->data_compra->toDateString()) }} · {{ \App\Services\Loja\Vendas::FORMAS[$v->forma] }}@if ($v->parcelas > 1) {{ $v->parcelas }}x @endif
                                @if ($v->campanha) · <span class="text-ok">{{ $v->campanha->nome }}</span> @endif</span>
                            <span class="tabular-nums text-texto">{{ Dinheiro::reais($v->valor) }}@if ($s && $s->falta > 0 && $s->recebido > 0) · falta {{ Dinheiro::reais($s->falta, true) }} @endif</span>
                        </div>
                        @if ($s && $s->proxima)
                            <div class="flex flex-wrap items-center gap-2 text-xs text-suave">
                                <x-dias :vencimento="$s->proxima->vencimento" :hoje="$hoje" :maquininha="$s->proxima->pagador === 'maquininha'" />
                                <span>{{ $s->proxima->pagador === 'maquininha' ? 'repasse da maquininha' : 'parcela '.$s->proxima->numero.'/'.$v->parcelas }}
                                    de {{ Dinheiro::reais($s->proxima->falta, true) }} · {{ Dinheiro::data($s->proxima->vencimento) }}</span>
                            </div>
                        @endif
                        <p class="truncate text-xs text-suave">{{ $v->itens->map(fn ($i) => $i->produto?->descricao ?? $i->descricao)->implode(' · ') }}</p>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-painel>
