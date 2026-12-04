{{-- Entrar. Desde 29/11/2026: e-mail e senha (com "lembrar de mim") enquanto o Google Cloud não está pronto.
     O botão do Google aparece só com as chaves do Google no .env; com LOGIN_COM_SENHA=false, fica só ele. --}}
<x-base :titulo="'Entrar · '.config('loja.nome')">
    <main class="grid min-h-dvh place-items-center px-4 py-10">
        <section class="flex w-full max-w-sm flex-col gap-6 rounded-md border border-linha bg-superficie px-6 py-9 shadow-sm">
            <x-marca />

            <div class="text-center">
                <h1 class="font-serif text-3xl font-medium text-titulo">Entrar</h1>
                <p class="mt-2 text-sm text-suave">
                    @if ($senhaLigada)
                        Use o seu e-mail e a sua senha.
                    @else
                        Use a sua conta do Google (Gmail). Sem senha para lembrar.
                    @endif
                </p>
            </div>

            @error('email')
                <x-aviso>{{ $message }}</x-aviso>
            @enderror

            {{-- Modo demonstração: quem visita entra numa loja fictícia, sem cadastro. --}}
            @if ($demonstracao)
                <form method="POST" action="{{ route('entrar.demonstracao') }}" class="flex flex-col gap-2">
                    @csrf
                    <button type="submit" class="rounded-md bg-primaria px-4 py-3.5 text-base font-semibold text-white hover:opacity-90">Entrar na demonstração</button>
                    <p class="text-center text-xs text-suave">Sem cadastro. Os dados são fictícios e voltam ao original toda madrugada.</p>
                </form>
            @endif

            @if ($senhaLigada)
                <form method="POST" action="{{ route('entrar') }}" @class(['flex flex-col gap-4', 'border-t border-linha pt-5' => $demonstracao]) novalidate>
                    @csrf
                    <x-campo nome="email" rotulo="E-mail" tipo="email" autocomplete="username" inputmode="email" required />
                    {{-- Senha com o "olho" para ver o que foi digitado (componente senhaVisivel). --}}
                    <div class="flex flex-col gap-1 text-left" x-data="senhaVisivel">
                        <label for="password" class="text-sm font-medium text-titulo">Senha</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" x-bind:type="tipo" autocomplete="current-password" required
                                @class(['w-full rounded-md border bg-superficie py-2.5 pl-3 pr-12 text-base text-texto outline-none focus:border-primaria',
                                    'border-ruim' => $errors->has('password'), 'border-linha' => ! $errors->has('password')])>
                            <button type="button" class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-suave hover:text-titulo"
                                x-on:click="alternar" x-bind:aria-label="rotulo" x-bind:aria-pressed="mostrar" aria-label="Mostrar a senha">
                                <svg x-show="escondida" aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                                <svg x-show="mostrar" aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 3l18 18"/><path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7a9.9 9.9 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <span class="text-sm text-ruim">{{ $message }}</span>
                        @enderror
                    </div>
                    <label class="flex items-center gap-2 text-sm text-texto">
                        <input type="checkbox" name="lembrar" value="1" class="h-4 w-4 accent-primaria" @checked(! session()->hasOldInput() || old('lembrar'))>
                        Lembrar de mim neste aparelho (30 dias)
                    </label>
                    <button type="submit" class="rounded-md bg-primaria px-4 py-3 text-base font-medium text-white hover:opacity-90">Entrar</button>
                </form>
            @endif

            @if ($googleLigado)
                <form method="POST" action="{{ route('entrar.google') }}" x-data="botaoGoogle" x-on:submit="enviar" @class(['border-t border-linha pt-5' => $senhaLigada])>
                    @csrf
                    <button type="submit" x-bind:disabled="enviando"
                        class="flex w-full items-center justify-center gap-3 rounded-md border border-linha bg-white px-4 py-3.5 text-base font-medium text-texto shadow-sm transition hover:border-primaria hover:shadow active:scale-[0.99] disabled:cursor-wait disabled:opacity-70">
                        <svg aria-hidden="true" viewBox="0 0 48 48" class="h-5 w-5">
                            <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/>
                            <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
                            <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
                            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/>
                        </svg>
                        <span x-text="texto">Fazer login com o Google</span>
                    </button>
                </form>
            @endif

            <p class="border-t border-linha pt-4 text-center text-xs text-suave">
                @if ($demonstracao)
                    E-mail e senha são da equipe da loja. Para conhecer o app, use o botão acima.
                @else
                    Acesso só para a equipe da loja. Problemas para entrar? Fale com quem administra o sistema.
                @endif
            </p>
        </section>
    </main>
</x-base>
