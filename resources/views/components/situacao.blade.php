{{-- Selo de situação: quitada, atrasada, em dia; parcela paga, atrasada, vence hoje, aberta. --}}
@props(['valor'])
@php
    [$texto, $cor] = match ($valor) {
        'quitada', 'paga' => [$valor === 'paga' ? 'Paga' : 'Quitada', 'bg-ok/10 text-ok'],
        'atrasada' => ['Atrasada', 'bg-ruim/10 text-ruim'],
        'vence_hoje' => ['Vence hoje', 'bg-atencao/15 text-atencao'],
        'em_dia' => ['Em dia', 'bg-primaria/10 text-primaria'],
        default => ['Em aberto', 'bg-superficie-2 text-suave'],
    };
@endphp
<span {{ $attributes->class(['inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold', $cor]) }}>{{ $texto }}</span>
