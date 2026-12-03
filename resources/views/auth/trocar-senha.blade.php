{{-- Trocar a senha de reserva (obrigatório depois da senha temporária). A lista de requisitos acompanha a digitação
     (componente senhaNova, resources/js/app.js); quem decide é o servidor. --}}
<x-base :titulo="'Trocar a senha · '.config('loja.nome')">
    <main class="grid min-h-dvh place-items-center px-4 py-10">
        <section class="flex w-full max-w-sm flex-col gap-6 rounded-md border border-linha bg-superficie px-6 py-9 shadow-sm">
            <x-marca compacta />

            <div class="text-center">
                <h1 class="font-serif text-3xl font-medium text-titulo">Trocar a senha</h1>
                @if ($obrigatoria)
                    <p class="mt-2 text-sm text-suave">Você entrou com uma senha temporária. Crie a sua para continuar.</p>
                @else
                    <p class="mt-2 text-sm text-suave">A senha é a reserva para quando o Google não estiver disponível.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('senha.update') }}" class="flex flex-col gap-4" novalidate x-data="senhaNova">
                @csrf
                @method('PUT')
                <x-campo nome="senha_atual" :rotulo="$obrigatoria ? 'Senha temporária' : 'Senha atual'" tipo="password" autocomplete="current-password" required x-bind:type="tipo" />
                <x-campo nome="senha" rotulo="Senha nova" tipo="password" autocomplete="new-password" required x-model="senha" x-bind:type="tipo" aria-describedby="requisitos-da-senha" />
                <x-campo nome="senha_confirmation" rotulo="Repita a senha nova" tipo="password" autocomplete="new-password" required x-model="confirmacao" x-bind:type="tipo" />

                <label class="flex items-center gap-2 text-sm text-texto">
                    <input type="checkbox" class="h-4 w-4 accent-primaria" x-model="mostrar">
                    Mostrar as senhas
                </label>

                <ul id="requisitos-da-senha" class="flex flex-col gap-1 rounded-md bg-fundo px-3 py-2.5 text-sm" aria-live="polite">
                    <li x-bind:class="classeTamanho"><span aria-hidden="true" x-text="marcaTamanho">○</span> De 8 a 64 caracteres</li>
                    <li x-bind:class="classeLetra"><span aria-hidden="true" x-text="marcaLetra">○</span> Pelo menos uma letra</li>
                    <li x-bind:class="classeNumero"><span aria-hidden="true" x-text="marcaNumero">○</span> Pelo menos um número</li>
                    <li x-bind:class="classeIguais"><span aria-hidden="true" x-text="marcaIguais">○</span> As duas senhas iguais</li>
                </ul>

                <button type="submit" class="rounded-md bg-primaria px-4 py-3 text-base font-medium text-white hover:opacity-90">Salvar a senha</button>
            </form>

            <form method="POST" action="{{ route('sair') }}" class="text-center">
                @csrf
                <button type="submit" class="text-sm text-suave underline underline-offset-4 hover:text-titulo">Sair</button>
            </form>
        </section>
    </main>
</x-base>
