<?php

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Configurações: premissas (tabela `parametros`) e taxas da maquininha (`maquininha_faixas`).
 * Só o papel admin altera; o banco audita cada mudança de premissa (de/para) e de taxa.
 * Taxa nova = tabela nova com data de vigência (as vendas antigas seguem a tabela da época);
 * na mesma data, corrige a tabela daquele dia.
 */
final class Configuracoes
{
    /** Premissas que não são percentual. */
    public const UNIDADES = ['arredondamento' => 'reais', 'repasse_dias_uteis' => 'dias'];

    /** Somadas, entram no markup: com o maior lucro desejado precisam ficar abaixo de 90%. */
    private const DO_MARKUP = ['folga_cartao', 'impostos', 'operacao', 'garantia_trocas'];

    private const LUCROS = ['lucro_ate_60', 'lucro_ate_100', 'lucro_acima_100'];

    /** @param  array<string, float>  $novas  chave => valor já na unidade do banco (0,17 para 17%) */
    public static function salvarPremissas(array $novas): int
    {
        $atuais = DB::table('parametros')->pluck('valor', 'chave')->map(fn ($v) => (float) $v);
        $novas = array_intersect_key($novas, $atuais->all());
        $final = $atuais->merge($novas);

        foreach ($novas as $chave => $v) {
            $unidade = self::UNIDADES[$chave] ?? 'pct';
            if ($v < 0 || ($unidade === 'pct' && $v >= 1) || ($unidade === 'dias' && ($v < 0 || $v > 30 || floor($v) != $v))
                || ($unidade === 'reais' && ($v < 1 || $v > 100))) {
                throw new Recusa('Valor fora do esperado em "'.DB::table('parametros')->where('chave', $chave)->value('descricao').'".');
            }
        }
        $despesas = collect(self::DO_MARKUP)->sum(fn ($k) => $final[$k] ?? 0);
        if ($despesas + collect(self::LUCROS)->max(fn ($k) => $final[$k] ?? 0) >= 0.9) {
            throw new Recusa('Despesas do preço + lucro desejado passam de 90%: o preço sugerido ficaria impossível.');
        }

        $mudou = 0;
        try {
            DB::transaction(function () use ($novas, $atuais, &$mudou) {
                foreach ($novas as $chave => $v) {
                    if (abs($atuais[$chave] - $v) > 0.00001) {
                        DB::table('parametros')->where('chave', $chave)->update(['valor' => $v, 'updated_at' => now()]);
                        $mudou++;
                    }
                }
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
        Precos::esquecer();

        return $mudou;
    }

    /**
     * Tabela de taxas vigente a partir de uma data. Mesmas faixas de faturamento da tabela atual.
     *
     * @param  list<array{debito: float, c1: float, c2: ?float, c3: float}>  $taxas  na ordem das faixas (0,0169 para 1,69%)
     */
    public static function salvarTaxas(string $desde, array $taxas): void
    {
        $base = Maquininhas::faixas($desde);
        if (count($taxas) !== $base->count()) {
            throw new Recusa('Preencha as taxas de todas as faixas.');
        }
        foreach ($taxas as $t) {
            foreach (['debito', 'c1', 'c3'] as $k) {
                if (! isset($t[$k]) || $t[$k] < 0 || $t[$k] >= 0.5) {
                    throw new Recusa('Taxa fora do esperado (de 0% a 50%).');
                }
            }
            if ($t['c2'] !== null && ($t['c2'] < 0 || $t['c2'] >= 0.5)) {
                throw new Recusa('Taxa fora do esperado (de 0% a 50%).');
            }
        }

        try {
            DB::transaction(function () use ($desde, $taxas, $base) {
                $agora = now();
                foreach ($base->values() as $i => $f) {
                    $dados = ['debito' => $taxas[$i]['debito'], 'credito_1x' => $taxas[$i]['c1'], 'credito_2x' => $taxas[$i]['c2'],
                        'credito_3x' => $taxas[$i]['c3'], 'updated_at' => $agora];
                    $ate = $f->ate === null ? null : $f->ate / 100;
                    $existe = DB::table('maquininha_faixas')->where('vigente_desde', $desde)
                        ->when($ate === null, fn ($q) => $q->whereNull('faturamento_ate'), fn ($q) => $q->where('faturamento_ate', $ate))->first();
                    if ($existe) {
                        DB::table('maquininha_faixas')->where('id', $existe->id)->update($dados);
                    } else {
                        DB::table('maquininha_faixas')->insert($dados + ['id' => (string) Str::uuid(), 'maquininha' => $f->maquininha,
                            'faturamento_ate' => $ate, 'vigente_desde' => $desde, 'created_at' => $agora]);
                    }
                }
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
