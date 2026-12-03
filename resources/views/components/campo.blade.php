{{-- Campo de formulário com rótulo e erro. O valor antigo volta sozinho (exceto senha). --}}
@props(['nome', 'rotulo', 'tipo' => 'text', 'valor' => null])
<label class="flex flex-col gap-1 text-left">
    <span class="text-sm font-medium text-titulo">{{ $rotulo }}</span>
    <input name="{{ $nome }}" type="{{ $tipo }}"
        value="{{ $tipo === 'password' ? '' : old($nome, $valor) }}"
        {{ $attributes->class([
            'w-full rounded-md border bg-superficie px-3 py-2.5 text-base text-texto outline-none focus:border-primaria',
            'border-ruim' => $errors->has($nome),
            'border-linha' => ! $errors->has($nome),
        ]) }}>
    @error($nome)
        <span class="text-sm text-ruim">{{ $message }}</span>
    @enderror
</label>
