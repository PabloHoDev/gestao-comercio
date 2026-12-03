{{-- Mensagem curta acima de um formulário: erro (vermelho) ou confirmação (verde). --}}
@props(['tipo' => 'erro'])
<p role="{{ $tipo === 'erro' ? 'alert' : 'status' }}" {{ $attributes->class([
    'rounded-md border px-3 py-2 text-sm',
    'border-ruim/30 bg-ruim/5 text-ruim' => $tipo === 'erro',
    'border-ok/30 bg-ok/5 text-ok' => $tipo !== 'erro',
]) }}>{{ $slot }}</p>
