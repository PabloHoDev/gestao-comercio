{{-- Configurações (só admin): premissas em blocos (preço, markup, lucro desejado, lucro e metas, maquininha) e taxas da
     maquininha por faixa, com data de vigência. No celular, um campo por linha com o rótulo ao lado; as taxas viram
     um cartão por faixa (sem tabela larga). O banco audita cada mudança. --}}
@php
    use App\Services\Loja\Configuracoes;
    $mostra = function (object $p) {
        $u = Configuracoes::UNIDADES[$p->chave] ?? 'pct';
        $v = (float) $p->valor * ($u === 'pct' ? 100 : 1);

        return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
    };
    $sufixo = ['pct' => '%', 'reais' => 'R$', 'dias' => 'dias'];
    $pct = fn (?float $v) => $v === null ? '' : rtrim(rtrim(number_format($v * 100, 2, ',', ''), '0'), ',');
    $grupos = [
        'Preço de venda' => ['acrescimo_cartao', 'arredondamento', 'desconto_promocao'],
        'Despesas no preço (markup)' => ['folga_cartao', 'impostos', 'operacao', 'garantia_trocas'],
        'Lucro desejado por custo da peça' => ['lucro_ate_60', 'lucro_ate_100', 'lucro_acima_100'],
        'Lucro, metas e alertas' => ['despesas_sem_cartao', 'reinvestir', 'meta_crescimento', 'margem_alerta'],
        'Maquininha' => ['repasse_dias_uteis'],
    ];
    $porChave = $premissas->keyBy('chave');
    $soltas = $porChave->keys()->diff(collect($grupos)->flatten());
    if ($soltas->isNotEmpty()) {
        $grupos['Outras'] = $soltas->all();
    }
    $taxas = ['debito' => 'Débito', 'c1' => 'Crédito 1x', 'c2' => 'Crédito 2x', 'c3' => 'Crédito 3x'];
    $campo = 'w-full rounded-md border border-linha bg-superficie py-2 pl-3 pr-8 text-right text-base tabular-nums';
@endphp
<x-painel titulo="Configurações" :tem-titulo="true">
    <section>
        <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Configurações</p>
        <h1 class="font-serif text-3xl text-titulo">Premissas e taxas</h1>
        <p class="text-sm text-suave">Só quem administra o sistema vê esta tela. Toda mudança fica na auditoria. Preço, lucro e meta mudam na hora em todas as telas.</p>
        <a href="{{ route('configuracoes.conferencia') }}" class="mt-2 inline-block text-sm font-semibold text-primaria underline underline-offset-4">Conferência dos registros →</a>
    </section>

    <form method="POST" action="{{ route('configuracoes.premissas') }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')
        <h2 class="font-serif text-2xl text-titulo">Premissas</h2>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($grupos as $grupo => $chaves)
                <fieldset class="rounded-md border border-linha bg-superficie">
                    <legend class="sr-only">{{ $grupo }}</legend>
                    <p class="border-b border-linha px-4 py-2.5 text-xs font-semibold uppercase tracking-wider text-ouro-texto" aria-hidden="true">{{ $grupo }}</p>
                    <div class="divide-y divide-linha">
                        @foreach ($chaves as $chave)
                            @php $p = $porChave[$chave] ?? null; @endphp
                            @continue(! $p)
                            @php $u = Configuracoes::UNIDADES[$chave] ?? 'pct'; @endphp
                            <div class="grid grid-cols-[1fr_7.5rem] items-center gap-3 px-4 py-2.5">
                                <label for="p-{{ $chave }}" class="text-sm leading-snug">{{ $p->descricao }}</label>
                                <div class="relative">
                                    <input id="p-{{ $chave }}" name="p[{{ $chave }}]" inputmode="decimal" required maxlength="12"
                                        value="{{ old('p.'.$chave, $mostra($p)) }}" class="{{ $campo }}">
                                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs text-suave">{{ $sufixo[$u] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <button class="w-full rounded-md bg-primaria px-4 py-3 text-sm font-semibold text-white sm:w-auto sm:self-start">Salvar premissas</button>
    </form>

    <form method="POST" action="{{ route('configuracoes.taxas') }}" class="flex flex-col gap-4">
        @csrf
        <div>
            <h2 class="font-serif text-2xl text-titulo">Taxas da maquininha</h2>
            <p class="text-sm text-suave">{{ $faixas->first()->maquininha }} · tabela vigente desde {{ Dinheiro::data($faixas->first()->vigente_desde) }}.</p>
            <p class="mt-1 text-xs text-suave">Para uma taxa nova, escolha a data em que ela passa a valer: as vendas de antes continuam com a tabela da época.
                Na mesma data, corrige a tabela daquele dia. Crédito 2x vazio = “confirmar” (o app usa a do 3x).</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($faixas as $i => $f)
                <fieldset class="rounded-md border border-linha bg-superficie px-4 py-3">
                    <legend class="sr-only">Faixa {{ $f->nome }}</legend>
                    <p class="text-sm font-semibold text-titulo" aria-hidden="true">{{ $f->nome }}</p>
                    <p class="mb-2 text-xs text-suave">no cartão no mês anterior</p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($taxas as $k => $nome)
                            <label class="flex flex-col gap-1 text-xs text-suave">{{ $nome }}
                                <span class="relative">
                                    <input name="f[{{ $i }}][{{ $k }}]" inputmode="decimal" maxlength="8" @if ($k !== 'c2') required @endif
                                        placeholder="{{ $k === 'c2' ? 'confirmar' : '' }}" value="{{ old('f.'.$i.'.'.$k, $pct($f->{$k})) }}" class="{{ $campo }} placeholder:text-xs">
                                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs">%</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <div class="grid gap-3 rounded-md border border-linha bg-superficie px-4 py-3 sm:flex sm:items-end">
            <label class="flex flex-col gap-1 text-sm font-medium text-titulo">Vale a partir de
                <input type="date" name="desde" required value="{{ old('desde', $hoje) }}" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base font-normal">
            </label>
            <button class="w-full rounded-md bg-primaria px-4 py-3 text-sm font-semibold text-white sm:w-auto">Salvar taxas</button>
        </div>
    </form>
</x-painel>
