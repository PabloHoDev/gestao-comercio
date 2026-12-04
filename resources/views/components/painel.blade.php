{{-- Layout do painel da loja: cabeçalho, abas (embaixo no celular, em cima no computador), avisos e conteúdo.
     Celular: título (e "‹" para voltar) no topo. Computador: o topo é só das 8 abas; o título e o "‹ Voltar" ficam no
     começo da página (temTitulo = a página já tem o próprio <h1>, então só o "‹ Voltar" aparece). --}}
@props(['titulo', 'aba' => null, 'voltar' => null, 'temTitulo' => false])
@php
    $abas = [
        'inicio' => ['Início', route('inicio')],
        'vendas' => ['Vendas', route('vendas.index')],
        'receber' => ['Receber', route('receber.index')],
        'estoque' => ['Estoque', route('estoque.index')],
        'caixa' => ['Caixa', route('caixa.index')],
    ];
    // No computador cabem mais abas; no celular, as extras ficam no menu ☰.
    $abasComputador = $abas + ['clientes' => ['Clientes', route('clientes.index')], 'metas' => ['Metas', route('metas.index')],
        'maquininhas' => ['Maquininhas', route('maquininhas')]];
@endphp
<x-base :titulo="$titulo.' · '.config('loja.nome')">
    <header class="sticky top-0 z-20 border-b border-linha bg-lateral/95 backdrop-blur">
        <div class="mx-auto flex max-w-4xl items-center gap-3 px-4 py-2.5">
            @if ($voltar)
                <a href="{{ $voltar }}" class="-ml-1 rounded px-1.5 py-1 text-xl leading-none text-titulo hover:bg-superficie md:hidden" aria-label="Voltar">‹</a>
            @endif
            <a href="{{ route('inicio') }}" @class(['shrink-0', 'hidden md:block' => $voltar]) aria-label="Início">
                <x-monograma class="h-8 w-8 text-titulo" /></a>
            <p class="min-w-0 flex-1 truncate font-serif text-xl text-titulo md:hidden">{{ $titulo }}</p>

            <nav class="hidden gap-1 md:ml-auto md:flex" aria-label="Principal">
                @foreach ($abasComputador as $chave => [$nome, $url])
                    <a href="{{ $url }}" @class(['whitespace-nowrap rounded px-2 py-1.5 text-sm lg:px-3', 'bg-primaria text-white' => $aba === $chave,
                        'text-titulo hover:bg-superficie' => $aba !== $chave]) @if ($aba === $chave) aria-current="page" @endif>{{ $nome }}</a>
                @endforeach
            </nav>

            <a href="{{ route('busca') }}" class="rounded px-2 py-1 text-titulo hover:bg-superficie" aria-label="Buscar" title="Buscar (/ ou Ctrl+K)">
                <svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21"/></svg>
            </a>

            <details class="relative">
                <summary class="cursor-pointer list-none rounded px-2 py-1 text-sm text-suave hover:bg-superficie" aria-label="Menu">☰</summary>
                <div class="absolute right-0 mt-2 flex w-52 flex-col gap-1 rounded-md border border-linha bg-superficie p-2 text-sm shadow-lg">
                    <p class="px-2 py-1 text-xs text-suave">{{ auth()->user()->name }}</p>
                    <a href="{{ route('clientes.index') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Clientes</a>
                    <a href="{{ route('metas.index') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Metas e lucro</a>
                    <a href="{{ route('maquininhas') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Maquininhas</a>
                    <a href="{{ route('fornecedores.index') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Fornecedores</a>
                    <a href="{{ route('estoque.notas') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Notas fiscais e ajustes</a>
                    @if (auth()->user()->ehAdmin())
                        <a href="{{ route('configuracoes') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Configurações</a>
                    @endif
                    @if (\App\Http\Controllers\Auth\SessaoController::senhaLigada() && ! \App\Support\Demo::ligada())
                        <a href="{{ route('senha.form') }}" class="rounded px-2 py-1.5 hover:bg-fundo">Trocar a senha</a>
                    @endif
                    <form method="POST" action="{{ route('sair') }}">
                        @csrf
                        <button type="submit" class="w-full rounded px-2 py-1.5 text-left text-ruim hover:bg-fundo">Sair</button>
                    </form>
                </div>
            </details>
        </div>
    </header>

    <main class="mx-auto flex max-w-4xl flex-col gap-5 px-4 pb-28 pt-5 md:pb-12">
        @if ($voltar || ! $temTitulo)
            <div class="hidden flex-col items-start gap-1 md:flex">
                @if ($voltar)
                    <a href="{{ $voltar }}" class="text-sm text-suave underline-offset-4 hover:text-primaria hover:underline">‹ Voltar</a>
                @endif
                @unless ($temTitulo)
                    <h1 class="font-serif text-3xl text-titulo">{{ $titulo }}</h1>
                @endunless
            </div>
        @endif
        @if (session('status'))
            <x-aviso tipo="ok">{{ session('status') }}</x-aviso>
        @endif
        @error('geral')
            <x-aviso>{{ $message }}</x-aviso>
        @enderror
        @if ($errors->any() && ! $errors->has('geral'))
            <x-aviso>Confira os campos marcados: {{ $errors->first() }}</x-aviso>
        @endif

        {{ $slot }}
    </main>

    {{-- Foto ampliada (tocar numa miniatura com data-ampliar). Fecha no ×, no Esc ou tocando fora. --}}
    <dialog id="foto-ampliada" class="m-auto max-h-[92dvh] max-w-[94vw] rounded-lg border border-linha bg-superficie p-0 backdrop:bg-titulo/70" aria-label="Foto da peça">
        <form method="dialog" class="flex justify-end">
            <button class="px-4 py-2 text-2xl leading-none text-titulo" aria-label="Fechar">×</button>
        </form>
        <img alt="" class="block max-h-[78dvh] w-auto max-w-full object-contain px-3">
        <p class="px-4 pb-3 pt-2 text-center text-sm text-titulo"></p>
    </dialog>

    <nav class="fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t border-linha bg-superficie pb-[env(safe-area-inset-bottom)] md:hidden" aria-label="Principal">
        @foreach ($abas as $chave => [$nome, $url])
            <a href="{{ $url }}" @class(['flex flex-col items-center py-3 text-xs font-medium', 'text-primaria' => $aba === $chave,
                'text-suave' => $aba !== $chave]) @if ($aba === $chave) aria-current="page" @endif>
                <span @class(['mb-1 h-1 w-6 rounded-full', 'bg-primaria' => $aba === $chave, 'bg-transparent' => $aba !== $chave])></span>
                {{ $nome }}
            </a>
        @endforeach
    </nav>
</x-base>
