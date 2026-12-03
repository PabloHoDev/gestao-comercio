<?php

namespace App\Services\Loja;

use App\Models\Loja\Venda;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Maquininhas, em centavos. Mesma lógica do protótipo (telaMaquininhas):
 * - faixa do mês = faturamento no cartão (débito + crédito) do mês ANTERIOR;
 * - taxa estimada de cada venda = valor × taxa da faixa (débito, crédito 1x, 2x — sem 2x confirmado, usa o 3x —, 3x);
 * - taxas reais = lançamentos "💳 Taxas da maquininha" pagos no mês (vêm da baixa do repasse);
 * - simulador: quanto entra numa peça em cada forma, na faixa do mês.
 */
final class Maquininhas
{
    /**
     * Faixas vigentes num dia (a tabela mais recente com vigente_desde ≤ dia), da menor para a maior.
     *
     * @return Collection<int, object{nome: string, ate: ?int, debito: float, c1: float, c2: ?float, c3: float}>
     */
    public static function faixas(?string $dia = null): Collection
    {
        $dia ??= Dinheiro::hoje();
        $desde = DB::table('maquininha_faixas')->where('vigente_desde', '<=', $dia)->max('vigente_desde')
            ?? DB::table('maquininha_faixas')->min('vigente_desde');
        $linhas = DB::table('maquininha_faixas')->where('vigente_desde', $desde)->get()
            ->sortBy(fn ($f) => $f->faturamento_ate === null ? PHP_INT_MAX : (float) $f->faturamento_ate)->values();

        $antes = null;

        return $linhas->map(function ($f) use (&$antes) {
            $ate = $f->faturamento_ate === null ? null : (int) round($f->faturamento_ate * 100);
            $nome = match (true) {
                $ate === null => 'Acima de '.self::mil($antes),
                $antes === null => 'Até '.self::mil($ate),
                default => self::mil($antes).' a '.self::mil($ate),
            };
            $antes = $ate;

            return (object) ['maquininha' => $f->maquininha, 'nome' => $nome, 'ate' => $ate, 'debito' => (float) $f->debito,
                'c1' => (float) $f->credito_1x, 'c2' => $f->credito_2x === null ? null : (float) $f->credito_2x, 'c3' => (float) $f->credito_3x,
                'vigente_desde' => $f->vigente_desde];
        });
    }

    /** Faixa para um faturamento no cartão (do mês anterior). */
    public static function faixaPara(int $faturamento, Collection $faixas): object
    {
        return $faixas->first(fn ($f) => $f->ate === null || $faturamento <= $f->ate) ?? $faixas->last();
    }

    /** Taxa da faixa para a forma da venda. Crédito 2x sem taxa confirmada usa a do 3x (a mais cara, por segurança). */
    public static function taxa(object $faixa, string $forma, int $parcelas = 1): float
    {
        return match (true) {
            $forma === 'debito' => $faixa->debito,
            $forma === 'credito_parcelado' && $parcelas >= 3 => $faixa->c3,
            $forma === 'credito_parcelado' => $faixa->c2 ?? $faixa->c3,
            default => $faixa->c1,
        };
    }

    /** Total vendido no cartão num mês (centavos). */
    public static function noCartao(string $mes): int
    {
        return self::c(DB::table('vendas')->whereNull('cancelada_em')->whereIn('forma', Vendas::NA_MAQUININHA)
            ->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes])->sum('valor'));
    }

    /** O mês na maquininha: faixa, vendas no cartão com taxa estimada e repasse, taxas, quanto falta para a próxima faixa. */
    public static function doMes(string $mes, ?string $hoje = null): object
    {
        $hoje ??= Dinheiro::hoje();
        $faixas = self::faixas($mes.'-01');
        $anterior = CarbonImmutable::parse($mes.'-01')->subMonth()->format('Y-m');
        $totAnt = self::noCartao($anterior);
        $faixa = self::faixaPara($totAnt, $faixas);
        $i = $faixas->search(fn ($f) => $f === $faixa);
        $proxima = $faixas[$i + 1] ?? null;

        $vendas = Venda::query()->with('cliente')->whereNull('cancelada_em')->whereIn('forma', Vendas::NA_MAQUININHA)
            ->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes])->orderByDesc('data_compra')->orderByDesc('numero')->get();
        $situacoes = Recebiveis::vendas($vendas->pluck('id')->all(), $hoje);
        $linhas = $vendas->map(function ($v) use ($faixa, $situacoes) {
            $t = self::taxa($faixa, $v->forma, (int) $v->parcelas);
            $valor = self::c($v->valor);
            $s = $situacoes[$v->id] ?? null;

            return (object) ['venda' => $v, 'valor' => $valor, 'taxa' => $t, 'estimada' => (int) round($valor * $t),
                'falta' => $s?->falta ?? 0, 'cai_em' => $s?->proxima?->vencimento, 'atrasado' => ($s?->atraso ?? 0) > 0];
        });
        $total = $linhas->sum('valor');

        return (object) [
            'mes' => $mes, 'anterior' => $anterior, 'total_anterior' => $totAnt, 'faixas' => $faixas, 'faixa' => $faixa,
            'proxima' => $proxima, 'para_proxima' => $proxima ? max(0, $faixa->ate - $total + 1) : null,
            'vendas' => $linhas, 'total' => $total, 'taxas' => $linhas->sum('estimada'),
            'reais' => self::taxasReais($mes),
            'crediario' => DB::table('vendas')->whereNull('cancelada_em')->where('forma', 'crediario')
                ->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes])->selectRaw('COUNT(*) as n, COALESCE(SUM(valor), 0) as v')->first(),
        ];
    }

    /**
     * Mês a mês: no cartão, faixa aplicada, taxas estimadas e reais.
     *
     * @param  list<string>  $meses  'Y-m', em ordem
     */
    public static function historico(array $meses): Collection
    {
        return collect($meses)->map(function ($m) {
            $faixas = self::faixas($m.'-01');
            $faixa = self::faixaPara(self::noCartao(CarbonImmutable::parse($m.'-01')->subMonth()->format('Y-m')), $faixas);
            $vendas = DB::table('vendas')->whereNull('cancelada_em')->whereIn('forma', Vendas::NA_MAQUININHA)
                ->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$m])->get(['valor', 'forma', 'parcelas']);

            return (object) [
                'mes' => $m, 'faixa' => $faixa->nome, 'total' => $vendas->sum(fn ($v) => self::c($v->valor)),
                'estimadas' => (int) round($vendas->sum(fn ($v) => self::c($v->valor) * self::taxa($faixa, $v->forma, (int) $v->parcelas))),
                'reais' => self::taxasReais($m),
            ];
        });
    }

    /** Quanto entra numa peça (preço do Pix) em cada forma, na faixa dada. */
    public static function simular(int $pix, object $faixa): array
    {
        $cartao = Precos::cartao($pix);
        $formas = [
            ['Pix ou dinheiro', 'Preço do Pix', $pix, 0.0],
            ['Débito', 'Preço do Pix', $pix, $faixa->debito],
            ['Crédito à vista', 'Preço do cartão', $cartao, $faixa->c1],
            ['Crédito 2x', 'Preço do cartão', $cartao, $faixa->c2 ?? $faixa->c3],
            ['Crédito 3x', 'Preço do cartão', $cartao, $faixa->c3],
        ];

        return array_map(function ($f) use ($pix) {
            $entra = (int) round($f[2] * (1 - $f[3]));

            return (object) ['forma' => $f[0], 'preco' => $f[1], 'cobra' => $f[2], 'taxa' => $f[3], 'entra' => $entra, 'vs_pix' => $entra - $pix];
        }, $formas);
    }

    private static function taxasReais(string $mes): int
    {
        return self::c(DB::table('lancamentos_caixa as l')->join('categorias_caixa as c', 'c.id', '=', 'l.categoria_id')
            ->whereNull('l.estornado_em')->where('l.situacao', 'pago')->where('c.nome', 'like', '%Taxas da maquininha%')
            ->whereRaw("DATE_FORMAT(l.data, '%Y-%m') = ?", [$mes])->sum('l.valor'));
    }

    private static function mil(?int $centavos): string
    {
        return 'R$ '.number_format(($centavos ?? 0) / 100000, 0, ',', '.').' mil';
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
