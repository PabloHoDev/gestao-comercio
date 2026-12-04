<?php

namespace App\Services\Loja;

use App\Models\Loja\CategoriaCaixa;
use App\Models\Loja\Fornecedor;
use App\Models\Loja\LancamentoCaixa;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Caixa além das vendas: despesa, aporte do dono, retirada, outras entradas e transferência entre contas.
 * Pago = sai/entra no saldo da conta. A pagar = conta a pagar com vencimento (sem conta até ser paga).
 * "Apagar" = estornar com motivo. Vendas recebidas não entram aqui (já estão nos recebimentos).
 */
final class Lancamentos
{
    /**
     * @param  array{data: string, descricao: string, categoria_id: string, valor: int, situacao: string,
     *     conta_id?: ?string, conta_destino_id?: ?string, forma?: ?string, fornecedor?: ?string, venda_id?: ?string, observacao?: ?string}  $d
     */
    public static function lancar(array $d): LancamentoCaixa
    {
        try {
            return DB::transaction(function () use ($d) {
                $categoria = CategoriaCaixa::query()->where('ativa', true)->find($d['categoria_id']);
                if (! $categoria) {
                    throw new Recusa('Escolha o tipo do lançamento.');
                }
                $transferencia = $categoria->tipo === 'transferencia';
                $fornecedor = null;
                if (filled($d['fornecedor'] ?? null)) {
                    $nome = preg_replace('/\s+/', ' ', trim($d['fornecedor']));
                    $fornecedor = Fornecedor::query()->where('nome', $nome)->first()
                        ?? Fornecedor::create(['nome' => $nome, 'tipo' => 'outros']);
                }

                return LancamentoCaixa::create([
                    'data' => $d['data'], 'descricao' => trim($d['descricao']), 'categoria_id' => $categoria->id,
                    'valor' => Dinheiro::decimal((int) $d['valor']),
                    'situacao' => $transferencia ? 'pago' : $d['situacao'],
                    'conta_id' => ($transferencia || $d['situacao'] === 'pago') ? ($d['conta_id'] ?? null) : null,
                    'conta_destino_id' => $transferencia ? ($d['conta_destino_id'] ?? null) : null,
                    'forma' => $d['forma'] ?? null, 'fornecedor_id' => $fornecedor?->id, 'venda_id' => $d['venda_id'] ?? null,
                    'observacao' => filled($d['observacao'] ?? null) ? trim($d['observacao']) : null,
                ]);
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** Conta a pagar que foi paga: entra no saldo da conta na data do pagamento. */
    public static function pagar(LancamentoCaixa $l, string $data, string $contaId): void
    {
        if ($l->situacao === 'pago') {
            throw new Recusa('Este lançamento já está pago.');
        }
        try {
            $l->update(['situacao' => 'pago', 'data' => $data, 'conta_id' => $contaId]);
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    public static function estornar(LancamentoCaixa $l, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw new Recusa('Diga por que o lançamento está sendo apagado.');
        }
        if ($l->troca_cliente_id) {
            throw new Recusa('Esta diferença sai junto com a troca: desfaça a troca na venda.');
        }
        if ($l->recebimento_id || $l->nota_fiscal_id) {
            throw new Recusa($l->recebimento_id
                ? 'Esta taxa sai junto com o recebimento: apague o recebimento.'
                : 'Esta saída sai junto com a nota fiscal: apague a nota.');
        }
        try {
            $l->forceFill(['estornado_em' => now(), 'motivo_estorno' => trim($motivo)])->save();
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
