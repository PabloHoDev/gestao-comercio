<?php

namespace App\Services\Loja;

use App\Models\Loja\Campanha;
use Illuminate\Support\Facades\DB;

/**
 * Preços da loja, em centavos.
 * Pix (à vista: Pix, dinheiro, débito) = manual ou custo × markup, para cima na dezena, terminando em ,90.
 * Cartão (crédito e crediário) = Pix + 13%, para cima no real, terminando em ,90. Nunca digitado.
 * Na campanha vigente, a peça da campanha usa o preço da campanha (Pix e cartão já prontos).
 */
final class Precos
{
    /** @var array<string, float>|null */
    private static ?array $premissas = null;

    public static function premissa(string $chave): float
    {
        self::$premissas ??= DB::table('parametros')->pluck('valor', 'chave')->map(fn ($v) => (float) $v)->all();

        return self::$premissas[$chave] ?? 0.0;
    }

    /** Depois de alterar uma premissa (ou entre testes). */
    public static function esquecer(): void
    {
        self::$premissas = null;
    }

    public static function markup(int $custoCentavos): float
    {
        $despesas = self::premissa('folga_cartao') + self::premissa('impostos') + self::premissa('operacao') + self::premissa('garantia_trocas');
        $lucro = match (true) {
            $custoCentavos <= 6000 => self::premissa('lucro_ate_60'),
            $custoCentavos <= 10000 => self::premissa('lucro_ate_100'),
            default => self::premissa('lucro_acima_100'),
        };

        return 1 / (1 - ($despesas + $lucro));
    }

    /** Preço sugerido no Pix pelo custo unitário líquido. */
    public static function sugerido(int $custoCentavos): int
    {
        if ($custoCentavos <= 0) {
            return 0;
        }
        $passo = (int) round(self::premissa('arredondamento') * 100) ?: 1000;
        $bruto = $custoCentavos * self::markup($custoCentavos);

        // tolerância de 1 milésimo de centavo contra o resto do float
        return (int) (ceil(($bruto - 0.001) / $passo) * $passo) - 10;
    }

    /** Cartão = Pix + acréscimo, para cima no real, terminando em ,90: ceil(pix × 1,13 + 0,10) − 0,10. */
    public static function cartao(int $pixCentavos): int
    {
        $comAcrescimo = $pixCentavos * (1 + self::premissa('acrescimo_cartao')) + 10;

        return (int) (ceil(($comAcrescimo - 0.001) / 100) * 100) - 10;
    }

    /**
     * Preços de uma peça num dia: ['pix' => centavos, 'cartao' => centavos, 'de' => ?centavos, 'campanha_id' => ?string].
     *
     * @param  object{id: string, preco_pix_manual: ?string}  $produto
     */
    public static function daPeca(object $produto, int $custoCentavos, string $dia, ?Campanha $campanha = null): array
    {
        $campanha ??= Campanha::vigente($dia);
        if ($campanha) {
            $especial = DB::table('campanha_pecas')->where('campanha_id', $campanha->id)->where('produto_id', $produto->id)->first();
            if ($especial) {
                return [
                    'pix' => (int) round($especial->preco_pix * 100),
                    'cartao' => (int) round($especial->preco_cartao * 100),
                    'de' => (int) round($especial->preco_de * 100),
                    'campanha_id' => $campanha->id,
                ];
            }
        }

        $pix = $produto->preco_pix_manual !== null ? (int) round($produto->preco_pix_manual * 100) : self::sugerido($custoCentavos);

        return ['pix' => $pix, 'cartao' => self::cartao($pix), 'de' => null, 'campanha_id' => null];
    }
}
