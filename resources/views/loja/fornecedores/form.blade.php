{{-- Ficha do fornecedor (ou "+ Fornecedor"): dados editáveis, o que falta preencher, contatos rápidos e o histórico
     (notas fiscais e pagamentos no caixa). --}}
@php
    use App\Services\Loja\Fornecedores;
    $novo = ! $f->exists;
    $falta = $novo ? [] : Fornecedores::faltando($f);
    $zap = $f->whatsapp ? \App\Services\Loja\Clientes::linkWhats($f->whatsapp, 'Olá! Aqui é '.config('loja.marca.de').'.') : null;
    $site = $f->site ? (str_starts_with($f->site, '@') ? 'https://instagram.com/'.ltrim($f->site, '@') : (preg_match('#^https?://#i', $f->site) ? $f->site : 'https://'.$f->site)) : null;
@endphp
<x-painel :titulo="$novo ? 'Novo fornecedor' : $f->nome" :voltar="route('fornecedores.index')" :tem-titulo="true">
    <section class="flex flex-col gap-1">
        <p class="text-xs uppercase tracking-[0.2em] text-ouro-texto">Fornecedor</p>
        <h1 class="font-serif text-3xl text-titulo">{{ $novo ? 'Novo fornecedor' : $f->nome }}</h1>
        @if (! $novo)
            <p class="text-sm text-suave">{{ Fornecedores::TIPOS[$f->tipo] ?? $f->tipo }}@if ($f->cnpj) · CNPJ {{ $f->cnpj }} @endif @if ($f->cidade) · {{ $f->cidade }} @endif</p>
        @endif
    </section>

    @if ($falta)
        <p class="rounded-md border border-atencao/30 bg-atencao/10 px-4 py-2 text-sm text-atencao" role="status">
            <b>Falta preencher:</b> {{ implode(', ', $falta) }}. Complete abaixo e toque em “Salvar”.</p>
    @endif

    @if ($zap || $site || $f->email)
        <section class="flex flex-wrap gap-2">
            @if ($zap) <a href="{{ $zap }}" target="_blank" rel="noopener noreferrer" class="rounded-md bg-ok px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">WhatsApp</a> @endif
            @if ($f->email) <a href="mailto:{{ $f->email }}" class="rounded-md border border-linha bg-superficie px-4 py-2.5 text-sm font-semibold text-titulo hover:border-primaria">E-mail</a> @endif
            @if ($site) <a href="{{ $site }}" target="_blank" rel="noopener noreferrer" class="rounded-md border border-linha bg-superficie px-4 py-2.5 text-sm font-semibold text-titulo hover:border-primaria">{{ str_starts_with($f->site, '@') ? 'Instagram' : 'Site' }}</a> @endif
        </section>
    @endif

    @if ($linha)
        <section class="grid grid-cols-2 gap-2 md:grid-cols-4">
            <x-numero rotulo="Notas fiscais" :valor="(string) $linha->notas" tom="titulo" />
            <x-numero rotulo="Comprado" :valor="Dinheiro::reais($linha->comprado, true)" tom="titulo" nota="nas notas" />
            <x-numero rotulo="Pago no caixa" :valor="Dinheiro::reais($linha->pago_caixa, true)" tom="titulo" nota="fora das notas" />
            <x-numero rotulo="Último" :valor="$linha->ultima ? Dinheiro::data($linha->ultima) : '—'" tom="titulo" />
        </section>
    @endif

    <section class="flex flex-col gap-2">
        <h2 class="font-serif text-xl text-titulo">Dados</h2>
        <form method="POST" action="{{ $novo ? route('fornecedores.store') : route('fornecedores.update', $f) }}"
            class="grid gap-3 rounded-md border border-linha bg-superficie px-4 py-4 sm:grid-cols-2">
            @csrf
            @unless ($novo) @method('PUT') @endunless
            <x-campo nome="nome" rotulo="Nome" required maxlength="150" :valor="$f->nome" />
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium text-titulo">Tipo</span>
                <select name="tipo" class="rounded-md border border-linha bg-superficie px-3 py-2.5 text-base">
                    @foreach (Fornecedores::TIPOS as $v => $n)
                        <option value="{{ $v }}" @selected(old('tipo', $f->tipo) === $v)>{{ $n }}</option>
                    @endforeach
                </select>
            </label>
            <x-campo nome="cnpj" rotulo="CNPJ" inputmode="numeric" placeholder="00.000.000/0000-00" :valor="$f->cnpj" />
            <x-campo nome="whatsapp" rotulo="WhatsApp" tipo="tel" inputmode="tel" placeholder="(11) 9 0000-0000" :valor="$f->whatsapp" />
            <x-campo nome="email" rotulo="E-mail" tipo="email" placeholder="contato@fornecedor.com.br" :valor="$f->email" />
            <x-campo nome="site" rotulo="Site ou Instagram" placeholder="fornecedor.com.br ou @fornecedor" :valor="$f->site" />
            <x-campo nome="cidade" rotulo="Cidade" placeholder="Ex.: São Paulo/SP" :valor="$f->cidade" />
            <x-campo nome="contato" rotulo="Pessoa de contato" placeholder="Ex.: Ana (vendas)" :valor="$f->contato" />
            <label class="flex flex-col gap-1 sm:col-span-2">
                <span class="text-sm font-medium text-titulo">Observações</span>
                <textarea name="observacao" rows="2" maxlength="500" placeholder="Ex.: pedido mínimo, prazo de entrega, forma de pagamento"
                    class="w-full rounded-md border border-linha bg-superficie px-3 py-2.5 text-base">{{ old('observacao', $f->observacao) }}</textarea>
            </label>
            <div class="sm:col-span-2"><button class="rounded-md bg-primaria px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90">{{ $novo ? 'Cadastrar fornecedor' : 'Salvar' }}</button></div>
        </form>
    </section>

    @if ($historico)
        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Notas fiscais</h2>
            @forelse ($historico->notas as $n)
                @if ($loop->first) <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie text-sm"> @endif
                <li @class(['flex justify-between gap-3 px-4 py-2.5', 'opacity-60' => $n->cancelada_em])>
                    <span>{{ $n->avulsa ? 'Avulsa' : 'NF' }} {{ $n->numero }} · {{ Dinheiro::data($n->emissao) }} · paga {{ $n->paga_por === 'dono' ? 'pelo dono' : 'pela loja' }}{{ $n->cancelada_em ? ' · apagada' : '' }}</span>
                    <span class="tabular-nums">{{ Dinheiro::reais($n->valor) }}</span>
                </li>
                @if ($loop->last) </ul> @endif
            @empty
                <p class="text-sm text-suave">Nenhuma nota deste fornecedor.</p>
            @endforelse
            <a href="{{ route('estoque.notas') }}" class="text-sm text-primaria underline underline-offset-4">Ver todas as notas e ajustes →</a>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="font-serif text-xl text-titulo">Pagamentos no caixa</h2>
            @forelse ($historico->lancamentos as $l)
                @if ($loop->first) <ul class="divide-y divide-linha rounded-md border border-linha bg-superficie text-sm"> @endif
                <li @class(['flex justify-between gap-3 px-4 py-2.5', 'opacity-60' => $l->estornado_em])>
                    <span class="min-w-0">{{ Dinheiro::data($l->data) }} · {{ $l->descricao }} <span class="text-xs text-suave">· {{ $l->categoria }}{{ $l->situacao === 'a_pagar' ? ' · a pagar' : '' }}{{ $l->estornado_em ? ' · apagado' : '' }}</span></span>
                    <span class="whitespace-nowrap tabular-nums">{{ Dinheiro::reais($l->valor) }}</span>
                </li>
                @if ($loop->last) </ul> @endif
            @empty
                <p class="text-sm text-suave">Nenhum pagamento no caixa ligado a este fornecedor.</p>
            @endforelse
        </section>
    @endif
</x-painel>
