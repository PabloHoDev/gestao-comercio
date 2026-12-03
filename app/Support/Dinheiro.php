<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Dinheiro e datas da loja. Contas em CENTAVOS inteiros (nunca float); o banco guarda DECIMAL(12,2).
 * Dia da loja = horário de Brasília (UTC−3, sem horário de verão); carimbos no banco continuam em UTC.
 */
final class Dinheiro
{
    public const FUSO = 'America/Sao_Paulo';

    /** "1.234,56", "12,5", "12.50", 12.5 → centavos. Vazio ou inválido = null. */
    public static function centavos(string|int|float|null $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_int($valor) || is_float($valor)) {
            return (int) round($valor * 100);
        }

        $texto = preg_replace('/[^\d,.\-]/', '', trim($valor));
        if ($texto === '' || $texto === '-') {
            return null;
        }
        // Com vírgula: padrão brasileiro (ponto = milhar). Sem vírgula: ponto decimal só se tiver 1 ou 2 casas.
        if (str_contains($texto, ',')) {
            $texto = str_replace(',', '.', str_replace('.', '', $texto));
        } elseif (preg_match('/\.\d{3}$/', $texto)) {
            $texto = str_replace('.', '', $texto);
        }
        if (! is_numeric($texto)) {
            return null;
        }

        return (int) round(((float) $texto) * 100);
    }

    /** Centavos → "123.45" (para gravar em DECIMAL). */
    public static function decimal(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $c = abs($centavos);

        return $sinal.intdiv($c, 100).'.'.str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Centavos ou DECIMAL → "R$ 1.234,56". */
    public static function reais(int|string|float|null $valor, bool $deCentavos = false): string
    {
        $c = $deCentavos ? (int) $valor : (self::centavos(is_string($valor) ? str_replace(',', '.', $valor) : $valor) ?? 0);
        $sinal = $c < 0 ? '− ' : '';

        return $sinal.'R$ '.number_format(abs($c) / 100, 2, ',', '.');
    }

    public static function hoje(): string
    {
        return CarbonImmutable::now(self::FUSO)->toDateString();
    }

    /** Próximo dia útil (pula sábado e domingo; feriado fica para depois). */
    public static function diaUtilDepois(string $dia, int $dias = 1): string
    {
        $d = CarbonImmutable::parse($dia);
        while ($dias > 0) {
            $d = $d->addDay();
            if (! $d->isWeekend()) {
                $dias--;
            }
        }

        return $d->toDateString();
    }

    /** "2026-12-01" → "01/12/2026". */
    public static function data(?string $dia): string
    {
        return $dia ? CarbonImmutable::parse($dia)->format('d/m/Y') : '';
    }
}
