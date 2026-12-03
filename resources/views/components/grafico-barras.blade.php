{{-- Gráfico de barras mês a mês (SVG feito no servidor: sem biblioteca, sem JavaScript, CSP rígida).
     linhas: objetos com ->mes ('Y-m') e os campos das séries (centavos) · series: [[campo, classe-do-fill, nome], ...]
     selecionado: mês em destaque · link: fn(mes) => url (tocar num mês abre o mês). Últimos 12 meses. --}}
@props(['linhas', 'series', 'selecionado' => null, 'link' => null, 'titulo' => 'Gráfico'])
@php
    $linhas = collect($linhas)->slice(-12)->values();
    $W = 640; $H = 230; $mb = 26; $mt = 10; $ml = 64;
    $maximo = max(100, (int) $linhas->flatMap(fn ($l) => collect($series)->map(fn ($s) => $l->{$s[0]}))->max());
    // escala "bonita": 4 faixas de 1, 2, 2,5 ou 5 × 10^n reais
    $reais = $maximo / 100;
    $passoBase = 10 ** floor(log10(max(1, $reais / 4)));
    $passo = collect([1, 2, 2.5, 5, 10])->map(fn ($f) => $f * $passoBase)->first(fn ($s) => $s * 4 >= $reais) ?? $passoBase * 10;
    $topo = $passo * 4;
    $y = fn (float $centavos) => $H - $mb - ($H - $mb - $mt) * ($centavos / 100) / $topo;
    $n = max(1, $linhas->count());
    $faixa = ($W - $ml) / $n;
    $largura = min(26, $faixa * 0.32);
    $ns = count($series);
    $rotulo = fn (float $v) => 'R$ '.number_format($v, 0, ',', '.');
@endphp
<figure {{ $attributes->class('flex flex-col gap-2') }}>
    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-auto w-full" role="img" aria-label="{{ $titulo }}">
        @foreach ([0, 1, 2, 3, 4] as $k)
            @php $ty = $y($k * $passo * 100); @endphp
            <line x1="{{ $ml }}" x2="{{ $W }}" y1="{{ $ty }}" y2="{{ $ty }}" class="{{ $k ? 'stroke-linha' : 'stroke-suave' }}" stroke-width="1" />
            <text x="{{ $ml - 8 }}" y="{{ $ty }}" dy="0.32em" text-anchor="end" font-size="11" class="fill-suave">{{ $rotulo($k * $passo) }}</text>
        @endforeach
        @foreach ($linhas as $i => $l)
            @php
                $x0 = $ml + $faixa * $i;
                $cx = $x0 + $faixa / 2;
                $sel = $l->mes === $selecionado;
                $mostrarRotulo = $n <= 8 || $i % 2 === ($n - 1) % 2 || $sel;
                $dica = \App\Services\Loja\Painel::nomeMes($l->mes).' · '.collect($series)->map(fn ($s) => $s[2].': '.Dinheiro::reais($l->{$s[0]}, true))->implode(' · ');
            @endphp
            @if ($link) <a href="{{ $link($l->mes) }}" aria-label="{{ $dica }}"> @endif
            <g @class(['opacity-100' => $sel || ! $selecionado, 'opacity-50' => ! $sel && $selecionado])>
                <title>{{ $dica }}</title>
                <rect x="{{ $x0 }}" y="{{ $mt }}" width="{{ $faixa }}" height="{{ $H - $mb - $mt }}" fill="transparent" />
                @foreach ($series as $j => [$campo, $cor])
                    @php
                        $v = $l->{$campo};
                        $bx = $cx - ($ns * $largura + ($ns - 1) * 4) / 2 + $j * ($largura + 4);
                    @endphp
                    <rect x="{{ $bx }}" y="{{ $y($v) }}" width="{{ $largura }}" height="{{ max(0, $y(0) - $y($v)) }}" rx="2" class="{{ $cor }}" />
                @endforeach
                @if ($mostrarRotulo)
                    <text x="{{ $cx }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="11" @class(['fill-titulo font-semibold' => $sel, 'fill-suave' => ! $sel])>{{ \App\Services\Loja\Painel::nomeMes($l->mes, true) }}</text>
                @endif
            </g>
            @if ($link) </a> @endif
        @endforeach
    </svg>
    <figcaption class="flex flex-wrap gap-4 text-xs text-suave">
        @foreach ($series as [$campo, $cor, $nome])
            <span class="flex items-center gap-1.5"><svg viewBox="0 0 10 10" class="h-2.5 w-2.5" aria-hidden="true"><rect width="10" height="10" rx="2" class="{{ $cor }}" /></svg>{{ $nome }}</span>
        @endforeach
        @if ($link) <span>· toque num mês para abri-lo</span> @endif
    </figcaption>
</figure>
