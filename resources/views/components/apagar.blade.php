{{-- "Apagar" com motivo. No banco nada é apagado: cancela/estorna com o motivo e fica na auditoria. --}}
@props(['acao', 'rotulo' => 'Apagar', 'aviso' => 'Sai das listas e dos totais. O histórico fica guardado.'])
<details {{ $attributes->class('group') }}>
    <summary class="cursor-pointer list-none text-sm text-ruim underline-offset-4 hover:underline">{{ $rotulo }}</summary>
    <form method="POST" action="{{ $acao }}" class="mt-2 flex flex-col gap-2 rounded-md border border-ruim/30 bg-ruim/5 p-3">
        @csrf
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium text-titulo">Por que apagar?</span>
            <input name="motivo" required maxlength="300" placeholder="Ex.: lancei duas vezes"
                class="rounded-md border border-linha bg-superficie px-3 py-2 text-base outline-none focus:border-primaria">
        </label>
        <p class="text-xs text-suave">{{ $aviso }}</p>
        <button type="submit" class="self-start rounded-md bg-ruim px-4 py-2 text-sm font-medium text-white hover:opacity-90">Confirmar e apagar</button>
    </form>
</details>
