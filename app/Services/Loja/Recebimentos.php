<?php

namespace App\Services\Loja;

use App\Models\Loja\CategoriaCaixa;
use App\Models\Loja\LancamentoCaixa;
use App\Models\Loja\Parcela;
use App\Models\Loja\Recebimento;
use App\Models\Loja\Venda;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dar baixa (recebimento) e estornar ("Apagar" na tela). Regras:
 * - parcela da cliente: o que ela pagou, na conta escolhida;
 * - parcela da maquininha (repasse): o recebimento é o valor da venda; se caiu menos, a diferença vira
 *   "💳 Taxas da maquininha" no caixa, ligada ao recebimento (estornar o recebimento estorna a taxa).
 */
final class Recebimentos
{
    public const FORMAS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'debito' => 'Débito', 'credito' => 'Crédito',
        'repasse_maquininha' => 'Repasse da maquininha', 'outro' => 'Outro'];

    /**
     * @param  array{parcela_id: string, data: string, valor: int, forma?: ?string, conta_id?: ?string,
     *     liquido?: ?int, observacao?: ?string}  $d  centavos
     */
    public static function darBaixa(array $d): Recebimento
    {
        try {
            return DB::transaction(function () use ($d) {
                // Trava a venda (antes da parcela, na mesma ordem de Vendas::mudarVencimentos): duas baixas ao mesmo tempo
                // em parcelas diferentes da mesma venda não passam juntas do que falta receber.
                $vendaId = Parcela::query()->whereKey($d['parcela_id'])->value('venda_id') ?? throw new Recusa('Parcela não encontrada.');
                Venda::query()->whereKey($vendaId)->lockForUpdate()->first();
                $parcela = Parcela::query()->with('venda')->lockForUpdate()->findOrFail($d['parcela_id']);
                if ($parcela->venda->cancelada_em) {
                    throw new Recusa('Esta venda foi apagada.');
                }
                $valor = (int) ($d['valor'] ?? 0);
                if ($valor <= 0) {
                    throw new Recusa('Informe quanto foi recebido.');
                }
                $situacao = Recebiveis::vendas([$parcela->venda_id])->first();
                if ($valor > $situacao->falta) {
                    throw new Recusa('O valor passa do que falta receber desta venda ('.Dinheiro::reais($situacao->falta, true).').');
                }

                $maquininha = $parcela->pagador === 'maquininha';
                $forma = $maquininha ? 'repasse_maquininha' : ($d['forma'] ?? 'pix');
                $recebimento = self::lancar([
                    'parcela_id' => $parcela->id, 'data' => $d['data'], 'valor' => $valor, 'forma' => $forma,
                    'conta_id' => $d['conta_id'] ?? Vendas::contaPadrao($forma), 'observacao' => $d['observacao'] ?? null,
                ]);

                $liquido = $d['liquido'] ?? null;
                if ($maquininha && $liquido !== null && $liquido < $valor) {
                    if ($liquido <= 0) {
                        throw new Recusa('O valor que caiu na conta precisa ser maior que zero.');
                    }
                    LancamentoCaixa::create([
                        'data' => $d['data'], 'descricao' => 'Taxa da maquininha da venda '.$parcela->venda->codigo,
                        'categoria_id' => CategoriaCaixa::query()->where('nome', 'like', '%Taxas da maquininha%')->value('id'),
                        'valor' => Dinheiro::decimal($valor - $liquido), 'situacao' => 'pago', 'conta_id' => $recebimento->conta_id,
                        'forma' => 'outro', 'recebimento_id' => $recebimento->id, 'venda_id' => $parcela->venda_id,
                    ]);
                }

                return $recebimento;
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** Grava o recebimento (a venda e a cliente vêm da parcela, pelo trigger). */
    public static function lancar(array $d): Recebimento
    {
        return Recebimento::create([
            'parcela_id' => $d['parcela_id'], 'data' => $d['data'], 'valor' => Dinheiro::decimal((int) $d['valor']),
            'forma' => $d['forma'], 'conta_id' => $d['conta_id'],
            'observacao' => filled($d['observacao'] ?? null) ? trim($d['observacao']) : null,
        ]);
    }

    /** "Apagar" o recebimento: estorna com motivo, e a taxa da maquininha ligada a ele. */
    public static function estornar(Recebimento $r, string $motivo): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new Recusa('Diga por que o recebimento está sendo apagado.');
        }

        try {
            DB::transaction(function () use ($r, $motivo) {
                foreach (LancamentoCaixa::query()->where('recebimento_id', $r->id)->whereNull('estornado_em')->get() as $taxa) {
                    $taxa->forceFill(['estornado_em' => now(), 'motivo_estorno' => $motivo])->save();
                }
                $r->forceFill(['estornado_em' => now(), 'motivo_estorno' => $motivo])->save();
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
