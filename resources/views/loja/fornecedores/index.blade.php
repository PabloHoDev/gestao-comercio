{{-- Fornecedores: quem fornece para a loja, quanto foi comprado e pago a cada um e o que falta preencher no cadastro. --}}
@php
    use App\Services\Loja\Fornecedores;
    $incompletos = $lista->filter(fn ($x) => $x->faltando !== []);
@endphp
<x-painel titulo="Fornecedores" :tem-titulo="true">
    <section class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Fornecedores</p>
            <h1 class="font-serif text-3xl text-titulo">Quem fornece para a loja</h1>
            <p class="text-sm text-suave">Peças, embalagens, serviços e maquininha: contato, CNPJ e tudo o que a loja já comprou de cada um.</p>
        </div>
        <a href="{{ route('fornecedores.create') }}" class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">+ Fornecedor</a>
    </section>

    @if ($incompletos->isNotEmpty())
        <div class="flex flex-col gap-2 rounded-md border border-atencao/30 bg-atencao/10 px-4 py-3 text-sm" role="status">
            <span><strong class="text-atencao">{{ $incompletos->count() }} {{ $incompletos->count() === 1 ? 'fornecedor está' : 'fornecedores estão' }} com dados faltando.</strong>
                Toque no nome para completar.</span>
            <span class="flex flex-wrap gap-1.5">
                @foreach ($incompletos as $x)
                    <a href="{{ route('fornecedores.show', $x->fornecedor) }}" class="rounded-full border border-atencao/40 bg-superficie px-2.5 py-0.5 text-xs font-semibold text-atencao hover:border-atencao">{{ $x->fornecedor->nome }} · falta {{ count($x->faltando) }}</a>
                @endforeach
            </span>
        </div>
    @endif

    @if ($lista->isEmpty())
        <p class="rounded-md border border-dashed border-linha p-6 text-center text-sm text-suave">Nenhum fornecedor ainda. Eles entram ao lançar uma nota ou despesa, ou em “+ Fornecedor”.</p>
    @else
        <ul class="flex flex-col gap-2">
            @foreach ($lista as $x)
                @php $f = $x->fornecedor; @endphp
                <li>
                    <a href="{{ route('fornecedores.show', $f) }}" class="flex flex-col gap-1 rounded-md border border-linha bg-superficie px-4 py-3 hover:border-primaria">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0 truncate font-semibold text-titulo">{{ $f->nome }}</span>
                            <span class="shrink-0 rounded-full bg-superficie-2 px-2.5 py-0.5 text-xs font-semibold text-suave">{{ Fornecedores::TIPOS[$f->tipo] ?? $f->tipo }}</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-3 text-sm text-suave">
                            <span>
                                @if ($x->notas) {{ $x->notas }} {{ $x->notas === 1 ? 'nota' : 'notas' }} · {{ Dinheiro::reais($x->comprado, true) }} @endif
                                @if ($x->notas && $x->lancamentos) · @endif
                                @if ($x->lancamentos) pago no caixa {{ Dinheiro::reais($x->pago_caixa, true) }} @endif
                                @if (! $x->notas && ! $x->lancamentos) Nada lançado ainda @endif
                                @if ($x->ultima) · último em {{ Dinheiro::data($x->ultima) }} @endif
                            </span>
                            <span class="text-xs">{{ $f->cidade ?: '' }}{{ $f->cidade && $f->whatsapp ? ' · ' : '' }}{{ $f->whatsapp ?: '' }}</span>
                        </div>
                        @if ($x->faltando)
                            <p class="text-xs text-atencao">Falta: {{ implode(', ', $x->faltando) }}</p>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-painel>
