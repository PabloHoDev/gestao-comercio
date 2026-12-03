{{-- Receber: parcelas em aberto (atrasadas primeiro) com "Dar baixa"; últimos pagamentos com "Apagar". --}}
@php
    $grupos = [
        'Atrasadas' => $aberto->filter(fn ($x) => $x->parcela->situacao === 'atrasada'),
        'Vencem hoje' => $aberto->filter(fn ($x) => $x->parcela->situacao === 'vence_hoje'),
        'Próximas' => $aberto->filter(fn ($x) => $x->parcela->situacao === 'aberta'),
    ];
@endphp
<x-painel titulo="Receber" aba="receber">
    @if ($mes)
        <p class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-primaria/30 bg-primaria/5 px-4 py-2 text-sm text-primaria" role="status">
            <span>Mostrando só as parcelas que vencem em {{ mb_strtolower(\App\Services\Loja\Painel::nomeMes($mes)) }}.</span>
            <a href="{{ route('receber.index') }}" class="font-semibold underline underline-offset-4">Ver tudo</a>
        </p>
    @endif
    <div class="grid grid-cols-2 gap-2">
        <x-numero rotulo="Atrasado" :valor="Dinheiro::reais($grupos['Atrasadas']->sum(fn ($x) => $x->parcela->falta), true)"
            :tom="$grupos['Atrasadas']->isNotEmpty() ? 'ruim' : 'ok'" :nota="$grupos['Atrasadas']->count().' parcela(s)'" />
        <x-numero :rotulo="$mes ? 'A receber no mês' : 'Falta receber'" :valor="Dinheiro::reais($aberto->sum(fn ($x) => $x->parcela->falta), true)" tom="titulo" :nota="$aberto->count().' parcela(s)'" />
    </div>

    <x-filtros :itens="$filtros" :atual="$ver" rotulo="Prazo das parcelas" />

    @if ($aberto->isEmpty())
        <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nada a receber. Tudo em dia ✓</p>
    @endif

    @foreach ($grupos as $titulo => $lista)
        @continue($lista->isEmpty())
        <section class="flex flex-col gap-2">
            <h2 @class(['font-serif text-xl', 'text-ruim' => $titulo === 'Atrasadas', 'text-titulo' => $titulo !== 'Atrasadas'])>{{ $titulo }}</h2>
            <ul class="flex flex-col gap-2">
                @foreach ($lista as $x)
                    @php $v = $vendas[$x->venda_id]; $p = $x->parcela; @endphp
                    <li class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <a href="{{ route('vendas.show', $v) }}" class="font-semibold text-titulo underline-offset-4 hover:underline">
                                {{ $p->pagador === 'maquininha' ? 'Maquininha' : $v->cliente->nome }}</a>
                            <span class="font-semibold tabular-nums">{{ Dinheiro::reais($p->falta, true) }}</span>
                        </div>
                        <x-dias :vencimento="$p->vencimento" :hoje="$hoje" :maquininha="$p->pagador === 'maquininha'" class="self-start" />
                        <p class="text-sm text-suave">{{ $v->codigo }} · parcela {{ $p->numero }}/{{ $v->parcelas }} · vence {{ Dinheiro::data($p->vencimento) }}
                            @if ($p->pagador === 'maquininha') · venda de {{ $v->cliente->nome }} @endif
                            @if ($p->falta < $p->valor) · já pagou {{ Dinheiro::reais($p->valor - $p->falta, true) }} @endif</p>
                        @include('loja.receber._baixa', ['parcela' => $p])
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($recentes->isNotEmpty())
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Últimos pagamentos</h2>
            <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie">
                @foreach ($recentes as $r)
                    <li class="flex flex-col gap-1 px-4 py-2.5 text-sm">
                        <div class="flex justify-between gap-2">
                            <span class="min-w-0 truncate">{{ Dinheiro::data($r->data->toDateString()) }} · {{ $r->venda?->codigo }} {{ $r->venda?->cliente?->nome }}</span>
                            <span class="whitespace-nowrap tabular-nums">{{ Dinheiro::reais($r->valor) }}</span>
                        </div>
                        <span class="text-xs text-suave">{{ \App\Services\Loja\Recebimentos::FORMAS[$r->forma] ?? $r->forma }} · {{ $r->conta->nome }}</span>
                        <x-apagar :acao="route('recebimentos.apagar', $r)" rotulo="Apagar" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-painel>
