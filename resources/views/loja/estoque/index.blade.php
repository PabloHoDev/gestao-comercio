{{-- Estoque: busca, disponíveis / paradas / sem saldo / todas, preços (normal e da campanha) e ajuste por peça. --}}
<x-painel titulo="Estoque" aba="estoque">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('estoque.notas.create') }}" class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Nota fiscal</a>
        <a href="{{ route('estoque.notas') }}" class="rounded-md border border-linha px-3 py-2.5 text-sm">Notas e ajustes</a>
    </div>

    <form method="GET" class="flex flex-wrap gap-2">
        <input name="q" value="{{ $busca }}" placeholder="Código, ref. do site ou nome" class="min-w-0 flex-1 rounded-md border border-linha bg-superficie px-3 py-2 text-base">
        <input type="hidden" name="ver" value="{{ $filtro }}">
        @if ($tipo) <input type="hidden" name="tipo" value="{{ $tipo }}"> @endif
        <button class="rounded-md border border-linha px-3 py-2 text-sm">Buscar</button>
    </form>

    <x-filtros :itens="$filtros" :atual="$filtro" rotulo="Peças" />
    <x-filtros :itens="$tipos" :atual="$tipo" rotulo="Tipo de peça" />

    <p class="text-sm text-suave">{{ $unidades }} unidades disponíveis · mostrando {{ $pecas->count() }} {{ $pecas->count() === 1 ? 'peça' : 'peças' }}
        @if ($campanha) · ✦ = {{ $campanha->nome }} @endif</p>

    @if ($semFoto && $filtro !== 'sem_foto')
        <a href="{{ route('estoque.index', ['ver' => 'sem_foto']) }}" class="rounded-md border border-primaria/30 bg-primaria/5 px-3 py-2 text-sm text-primaria">
            <b>{{ $semFoto }} {{ $semFoto === 1 ? 'peça sem foto' : 'peças sem foto' }}</b> no estoque. Ver a lista para fotografar →</a>
    @elseif ($filtro === 'sem_foto')
        <p class="text-xs text-suave">Peças com unidade disponível e sem foto. Toque em “📷 Adicionar foto” e tire a foto ou escolha da galeria.
            Tocar na foto amplia.</p>
    @endif
    @if ($paradas && $filtro !== 'paradas')
        <a href="{{ route('estoque.index', ['ver' => 'paradas']) }}" class="rounded-md border border-atencao/40 bg-atencao/10 px-3 py-2 text-sm text-atencao">
            <b>{{ $paradas }} {{ $paradas === 1 ? 'peça parada' : 'peças paradas' }}</b> há {{ \App\Services\Loja\Estoque::PARADA_DIAS }} dias ou mais sem vender. Ver quais →</a>
    @elseif ($filtro === 'paradas')
        <p class="text-xs text-suave">Sem venda há {{ \App\Services\Loja\Estoque::PARADA_DIAS }} dias ou mais (desde a última venda da peça ou, sem venda, desde a nota em que entrou).
            Boas candidatas a destaque no Instagram, kit ou campanha.</p>
    @endif

    <ul class="flex flex-col gap-2">
        @forelse ($pecas as $p)
            <li class="flex flex-col gap-2 rounded-md border border-linha bg-superficie px-4 py-3">
                <div class="flex items-start justify-between gap-3">
                    <x-foto-peca :url="$p->foto_url" :descricao="$p->descricao" />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-titulo">@if ($p->preco['campanha_id']) <span class="text-detalhe">✦</span> @endif{{ $p->descricao }}</p>
                        <p class="text-xs text-suave">{{ $p->codigo }} @if ($p->ref_site) · site {{ $p->ref_site }} @endif · {{ \App\Services\Loja\Notas::TIPOS[$p->tipo] ?? $p->tipo }}
                            · custo {{ Dinheiro::reais($p->custo, true) }}
                            @if ($p->parada !== null && $p->parada >= \App\Services\Loja\Estoque::PARADA_DIAS) · <span class="text-atencao">parada há {{ $p->parada }} dias</span> @endif</p>
                    </div>
                    <span @class(['whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        'bg-ok/10 text-ok' => $p->saldo > 0, 'bg-superficie-2 text-suave' => $p->saldo <= 0])>
                        {{ $p->saldo > 0 ? $p->saldo.' un.' : 'Sem unidade' }}</span>
                </div>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm tabular-nums">
                    @if ($p->preco['campanha_id'])
                        <span class="text-ok">Pix {{ Dinheiro::reais($p->preco['pix'], true) }} <span class="text-xs text-suave line-through">{{ Dinheiro::reais($p->preco['de'], true) }}</span></span>
                        <span class="text-ok">Cartão {{ Dinheiro::reais($p->preco['cartao'], true) }} (3x {{ Dinheiro::reais((int) round($p->preco['cartao'] / 3), true) }})</span>
                        <span class="text-xs text-suave">depois: Pix {{ Dinheiro::reais($p->normal['pix'], true) }} · cartão {{ Dinheiro::reais($p->normal['cartao'], true) }}</span>
                    @else
                        <span>Pix {{ Dinheiro::reais($p->preco['pix'], true) }}@if ($p->preco_pix_manual !== null) <span class="text-xs text-suave">(manual)</span> @endif</span>
                        <span>Cartão {{ Dinheiro::reais($p->preco['cartao'], true) }}</span>
                    @endif
                </div>
                <div class="flex flex-wrap items-start gap-x-5 gap-y-2">
                <x-enviar-foto :produto="$p" :tem="(bool) $p->foto_url" />
                <details class="text-sm" @if (old('_peca') === $p->id) open @endif>
                    <summary class="cursor-pointer list-none text-primaria underline-offset-4 hover:underline">✎ Editar peça</summary>
                    <form method="POST" action="{{ route('estoque.pecas.update', $p->id) }}" class="mt-2 grid gap-2 rounded-md border border-linha bg-fundo p-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_peca" value="{{ $p->id }}">
                        <label class="flex flex-col gap-1 sm:col-span-2"><span class="text-xs font-medium text-titulo">Descrição</span>
                            <input name="descricao" required maxlength="200" value="{{ old('_peca') === $p->id ? old('descricao') : $p->descricao }}" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base"></label>
                        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-titulo">Tipo</span>
                            <select name="tipo" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                                @foreach (\App\Services\Loja\Notas::TIPOS as $v => $n)
                                    <option value="{{ $v }}" @selected($p->tipo === $v)>{{ $n }}</option>
                                @endforeach
                            </select></label>
                        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-titulo">Referência do site</span>
                            <input name="ref_site" maxlength="10" placeholder="{{ config('loja.prefixo_ref') }}-000" value="{{ $p->ref_site }}" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base uppercase"></label>
                        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-titulo">Preço no Pix (R$)</span>
                            <input name="preco_pix" inputmode="decimal" placeholder="sugerido: {{ number_format($p->normal['pix'] / 100, 2, ',', '.') }}"
                                value="{{ $p->preco_pix_manual !== null ? number_format((float) $p->preco_pix_manual, 2, ',', '') : '' }}" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base"></label>
                        <label class="flex flex-col gap-1"><span class="text-xs font-medium text-titulo">Observação</span>
                            <input name="observacao" maxlength="500" value="{{ $p->observacao }}" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base"></label>
                        <p class="text-xs text-suave sm:col-span-2">Preço vazio = o sugerido pelo custo. O cartão é calculado sozinho (+{{ number_format(\App\Services\Loja\Precos::premissa('acrescimo_cartao') * 100, 0) }}%).
                            Vale para as vendas novas; as já feitas guardam o preço da época. O código {{ $p->codigo }} não muda.</p>
                        <button class="self-start rounded-md bg-primaria px-3 py-2 text-sm font-semibold text-white">Salvar peça</button>
                    </form>
                </details>
                </div>
                @if ($p->saldo > 0)
                    <details>
                        <summary class="cursor-pointer list-none text-sm text-primaria underline-offset-4 hover:underline">Saiu sem venda? (ajuste)</summary>
                        <form method="POST" action="{{ route('estoque.ajustes.store') }}" class="mt-2 grid gap-2 sm:grid-cols-4">
                            @csrf
                            <input type="hidden" name="produto_id" value="{{ $p->id }}">
                            <select name="motivo" class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm sm:col-span-2" aria-label="Motivo">
                                @foreach (\App\Services\Loja\Notas::MOTIVOS_AJUSTE as $v => $n)
                                    <option value="{{ $v }}">{{ $n }}</option>
                                @endforeach
                            </select>
                            <input type="number" name="quantidade" value="1" min="1" max="{{ $p->saldo }}" class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm" aria-label="Quantidade">
                            <input type="date" name="data" value="{{ $hoje }}" class="rounded-md border border-linha bg-superficie px-2 py-2 text-sm" aria-label="Data">
                            <input name="observacao" maxlength="500" placeholder="Observação (opcional)" class="rounded-md border border-linha bg-superficie px-3 py-2 text-sm sm:col-span-3">
                            <button class="rounded-md bg-primaria px-3 py-2 text-sm font-medium text-white">Lançar ajuste</button>
                        </form>
                    </details>
                @endif
            </li>
        @empty
            <li class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhuma peça encontrada.</li>
        @endforelse
    </ul>
</x-painel>
