{{-- Selo de prazo (como no protótipo): "Atrasada há 7 dias", "Vence hoje", "Vence amanhã", "Em 12 dias".
     Cor nunca sozinha: o texto diz a situação. maquininha = repasse da maquininha ("Cai hoje", "Repasse atrasado há…"). --}}
@props(['vencimento', 'hoje' => null, 'maquininha' => false, 'pagar' => false])
@php
    $d = (int) \Carbon\CarbonImmutable::parse($hoje ?? Dinheiro::hoje())->diffInDays(\Carbon\CarbonImmutable::parse($vencimento), false);
    $n = abs($d).' '.(abs($d) === 1 ? 'dia' : 'dias');
    [$texto, $cor] = match (true) {
        $d < 0 => [($maquininha ? 'Repasse atrasado há ' : ($pagar ? 'Vencida há ' : 'Atrasada há ')).$n, 'bg-ruim/10 text-ruim'],
        $d === 0 => [$maquininha ? 'Cai hoje' : 'Vence hoje', 'bg-atencao/15 text-atencao'],
        $d === 1 => [$maquininha ? 'Cai amanhã' : 'Vence amanhã', 'bg-atencao/15 text-atencao'],
        $d <= 7 => ['Em '.$n, 'bg-atencao/15 text-atencao'],
        default => ['Em '.$n, 'bg-superficie-2 text-suave'],
    };
@endphp
<span {{ $attributes->class(['inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold', $cor]) }}>{{ $texto }}</span>
