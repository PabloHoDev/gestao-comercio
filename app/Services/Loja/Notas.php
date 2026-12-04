<?php

namespace App\Services\Loja;

use App\Models\Loja\AjusteEstoque;
use App\Models\Loja\CategoriaCaixa;
use App\Models\Loja\Fornecedor;
use App\Models\Loja\LancamentoCaixa;
use App\Models\Loja\NotaFiscal;
use App\Models\Loja\NotaItem;
use App\Models\Loja\Produto;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Entrada de mercadoria e correções do estoque:
 * - peça avulsa (sem nota fiscal): nota interna AV-001…, numerada pelo sistema, com o mesmo estoque, custo e caixa;
 * - nota fiscal com as peças (código novo = peça nova; código que já existe = mais unidades da mesma peça);
 * - paga pela loja: a saída "📦 Compra de mercadoria (NF)" entra no caixa junto; paga pelo dono: investimento dele;
 * - "Apagar" a nota = cancelar com motivo (sai do estoque e do caixa), desde que nenhuma peça dela já tenha saído;
 * - ajuste: vendida sem registro, devolução, perda ou brinde (nunca mexer na quantidade da nota).
 */
final class Notas
{
    public const TIPOS = ['brincos' => 'Brincos', 'colares' => 'Colares', 'pulseiras' => 'Pulseiras e braceletes',
        'conjuntos' => 'Conjuntos', 'aneis' => 'Anéis', 'pingentes' => 'Pingentes', 'tornozeleiras' => 'Tornozeleiras',
        'correntes' => 'Correntes', 'piercings' => 'Piercings', 'bolsas' => 'Bolsas', 'outros' => 'Outros'];

    /** Fornecedor usado na peça avulsa quando ninguém é informado. */
    public const FORNECEDOR_AVULSO = 'Compra avulsa';

    public const MOTIVOS_AJUSTE = ['vendida_sem_registro' => 'Vendida sem registro', 'devolucao' => 'Devolução ao fornecedor',
        'perda' => 'Perda ou defeito', 'brinde' => 'Brinde'];

    /**
     * @param  array{fornecedor: string, numero: string, emissao: string, valor: int, paga_por: string,
     *     forma_pagamento?: ?string, conta_id?: ?string, observacao?: ?string,
     *     itens: list<array{codigo: string, descricao?: ?string, tipo?: ?string, quantidade: int, custo: int, desconto?: int, preco_pix?: ?int}>}  $d
     */
    public static function lancar(array $d): NotaFiscal
    {
        if (preg_match('/^AV-/i', trim($d['numero']))) {
            throw new Recusa('Número AV- é só da peça avulsa: use o número da nota do fornecedor.');
        }

        return self::gravar($d, avulsa: false);
    }

    /**
     * Peça avulsa: entrada sem nota fiscal, registrada como nota interna AV-001, AV-002… (o sistema numera).
     * Fornecedor opcional (vazio = "Compra avulsa"); o valor é a soma das peças (quantidade × custo − desconto).
     * Estoque, custo, caixa e "Apagar" funcionam como na nota fiscal.
     *
     * @param  array{fornecedor?: ?string, emissao: string, paga_por: string, forma_pagamento?: ?string,
     *     conta_id?: ?string, observacao?: ?string,
     *     itens: list<array{codigo: string, descricao?: ?string, tipo?: ?string, quantidade: int, custo: int, desconto?: int, preco_pix?: ?int}>}  $d
     */
    public static function lancarAvulsa(array $d): NotaFiscal
    {
        $d['fornecedor'] = filled($d['fornecedor'] ?? null) ? $d['fornecedor'] : self::FORNECEDOR_AVULSO;
        $d['valor'] = (int) collect(self::itensPreenchidos($d))
            ->sum(fn ($i) => max(1, (int) $i['quantidade']) * (int) $i['custo'] - (int) ($i['desconto'] ?? 0));

        return self::gravar($d, avulsa: true);
    }

    /**
     * Próximo número de peça avulsa (AV-001…), uma sequência para a loja inteira; avulsa cancelada não libera o número.
     * Chamar dentro da transação: trava as avulsas (índice avulsa+numero) até o fim, e duas entradas ao mesmo tempo
     * não pegam o mesmo número.
     */
    public static function proximoAvulso(): string
    {
        $ultimo = (int) DB::table('notas_fiscais')->where('avulsa', true)->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(numero, 4) AS UNSIGNED)) as n')->value('n');

        return 'AV-'.str_pad((string) ($ultimo + 1), 3, '0', STR_PAD_LEFT);
    }

    /** @return list<array<string, mixed>> as linhas com código (linha vazia do formulário fica de fora) */
    private static function itensPreenchidos(array $d): array
    {
        return array_values(array_filter($d['itens'] ?? [], fn ($i) => filled($i['codigo'] ?? null)));
    }

    private static function gravar(array $d, bool $avulsa): NotaFiscal
    {
        try {
            return DB::transaction(function () use ($d, $avulsa) {
                $itens = self::itensPreenchidos($d);
                if ($itens === []) {
                    throw new Recusa($avulsa ? 'Coloque pelo menos uma peça.' : 'Coloque pelo menos uma peça na nota.');
                }
                $nomeFornecedor = preg_replace('/\s+/', ' ', trim($d['fornecedor']));
                $fornecedor = Fornecedor::query()->where('nome', $nomeFornecedor)->first()
                    ?? Fornecedor::create(['nome' => $nomeFornecedor, 'tipo' => 'pecas']);

                if ($avulsa) {
                    $numero = self::proximoAvulso();
                } else {
                    $numero = trim($d['numero']);
                    if (NotaFiscal::query()->where('fornecedor_id', $fornecedor->id)->where('numero', $numero)->whereNull('cancelada_em')->exists()) {
                        throw new Recusa("A nota {$numero} deste fornecedor já foi lançada.");
                    }
                }

                $nota = NotaFiscal::create([
                    'numero' => $numero, 'avulsa' => $avulsa, 'fornecedor_id' => $fornecedor->id, 'emissao' => $d['emissao'],
                    'valor' => Dinheiro::decimal((int) $d['valor']), 'forma_pagamento' => $d['forma_pagamento'] ?? null,
                    'paga_por' => $d['paga_por'], 'observacao' => $d['observacao'] ?? null,
                ]);

                $vistos = [];
                foreach ($itens as $i) {
                    $codigo = trim($i['codigo']);
                    if (isset($vistos[$codigo])) {
                        throw new Recusa("O código {$codigo} aparece duas vezes: some as quantidades numa linha só.");
                    }
                    $vistos[$codigo] = true;

                    $produto = Produto::query()->where('codigo', $codigo)->first();
                    if (! $produto) {
                        if (blank($i['descricao'] ?? null) || ! isset(self::TIPOS[$i['tipo'] ?? ''])) {
                            throw new Recusa("Peça nova {$codigo}: informe a descrição e o tipo.");
                        }
                        $produto = Produto::create(['codigo' => $codigo, 'descricao' => trim($i['descricao']), 'tipo' => $i['tipo'],
                            'preco_pix_manual' => isset($i['preco_pix']) ? Dinheiro::decimal((int) $i['preco_pix']) : null]);
                    }
                    NotaItem::create([
                        'nota_fiscal_id' => $nota->id, 'produto_id' => $produto->id, 'quantidade' => max(1, (int) $i['quantidade']),
                        'custo_unitario' => Dinheiro::decimal((int) $i['custo']), 'desconto' => Dinheiro::decimal((int) ($i['desconto'] ?? 0)),
                    ]);
                }

                if ($d['paga_por'] === 'loja') {
                    LancamentoCaixa::create([
                        'data' => $d['emissao'], 'descricao' => "{$nota->rotulo()} · {$fornecedor->nome}",
                        'categoria_id' => CategoriaCaixa::query()->where('nome', 'like', '%Compra de mercadoria%')->value('id'),
                        'valor' => Dinheiro::decimal((int) $d['valor']), 'situacao' => 'pago',
                        'conta_id' => $d['conta_id'] ?? Vendas::contaPadrao('pix'), 'forma' => 'outro',
                        'fornecedor_id' => $fornecedor->id, 'nota_fiscal_id' => $nota->id,
                    ]);
                }

                return $nota;
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    public static function cancelar(NotaFiscal $nota, string $motivo): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new Recusa('Diga por que a nota está sendo apagada.');
        }

        try {
            DB::transaction(function () use ($nota, $motivo) {
                // Trava a nota e as peças dela: uma venda ao mesmo tempo (que trava as mesmas peças) espera o cancelamento,
                // e o saldo conferido abaixo não muda até o fim.
                $nota = NotaFiscal::query()->lockForUpdate()->findOrFail($nota->id);
                $nota->load('itens.produto');
                Produto::query()->whereIn('id', $nota->itens->pluck('produto_id'))->lockForUpdate()->get();
                $saldos = Estoque::pecas($nota->itens->pluck('produto_id')->all());
                foreach ($nota->itens as $item) {
                    if (($saldos[$item->produto_id]->saldo ?? 0) < $item->quantidade) {
                        throw new Recusa("A peça {$item->produto->codigo} desta nota já saiu do estoque. Apague a venda ou o ajuste antes.");
                    }
                }
                foreach (LancamentoCaixa::query()->where('nota_fiscal_id', $nota->id)->whereNull('estornado_em')->get() as $l) {
                    $l->forceFill(['estornado_em' => now(), 'motivo_estorno' => 'Nota apagada: '.$motivo])->save();
                }
                $nota->forceFill(['cancelada_em' => now(), 'motivo_cancelamento' => $motivo])->save();
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** @param  array{produto_id: string, quantidade: int, motivo: string, data: string, observacao?: ?string}  $d */
    public static function ajustar(array $d): AjusteEstoque
    {
        try {
            return DB::transaction(function () use ($d) {
                $produto = Produto::query()->lockForUpdate()->findOrFail($d['produto_id']);
                $qtd = max(1, (int) $d['quantidade']);
                if (Estoque::saldo($produto->id) < $qtd) {
                    throw new Recusa("A peça {$produto->codigo} não tem {$qtd} unidade(s) disponível(is).");
                }

                return AjusteEstoque::create(['produto_id' => $produto->id, 'quantidade' => $qtd, 'motivo' => $d['motivo'],
                    'data' => $d['data'], 'observacao' => $d['observacao'] ?? null]);
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    public static function estornarAjuste(AjusteEstoque $ajuste, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw new Recusa('Diga por que o ajuste está sendo apagado.');
        }
        try {
            $ajuste->forceFill(['estornado_em' => now(), 'motivo_estorno' => trim($motivo)])->save();
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
