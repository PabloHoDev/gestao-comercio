<?php

namespace App\Services\Loja;

use App\Support\Dinheiro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conferência dos registros: procura dado que não fecha com as regras da loja. Só lê, nunca corrige.
 *
 * Os triggers já barram muita coisa na hora de gravar; aqui entra o que só aparece olhando o conjunto
 * (somas entre tabelas, o que ficou ativo depois de um estorno, auditoria faltando).
 *
 * Cada item leva só códigos (V001, nota 123, peça 012345) e o link para a tela: nada de nome de cliente,
 * porque o resultado também vai para o log do cron (LGPD).
 *
 * Gravidade: "erro" = o dado está inconsistente e precisa de correção; "atencao" = pode estar certo, mas vale olhar.
 */
final class Conferencia
{
    /** Itens por verificação mostrados na tela e no comando (a contagem é sempre a total). */
    public const LIMITE = 50;

    /**
     * @return list<object{codigo: string, titulo: string, explicacao: string, gravidade: string, total: int,
     *     itens: list<object{texto: string, url: ?string}>}>
     */
    public static function rodar(): array
    {
        return [
            self::verificacao('parcelas', 'Parcelas somam o valor da venda', 'erro',
                'A soma das parcelas de cada venda (não apagada) é igual ao valor dela.', self::parcelasDaVenda()),
            self::verificacao('itens', 'Peças somam o valor bruto da venda', 'erro',
                'Quantidade × preço das peças de cada venda é igual ao valor bruto (antes do desconto).', self::itensDaVenda()),
            self::verificacao('venda_vazia', 'Toda venda tem peça e parcela', 'erro',
                'Venda sem nenhuma peça ou sem nenhuma parcela não fecha o estoque nem o a receber.', self::vendaVazia()),
            self::verificacao('recebido_a_mais', 'Recebido não passa do valor da venda', 'erro',
                'Os pagamentos ativos de uma venda não somam mais do que o valor dela.', self::recebidoAMais()),
            self::verificacao('venda_apagada', 'Venda apagada sem nada ativo', 'erro',
                'Venda apagada não tem pagamento nem lançamento do caixa ainda valendo.', self::vendaApagadaAtiva()),
            self::verificacao('recebimento_solto', 'Pagamento ligado a uma venda', 'atencao',
                'Pagamento ativo sem venda não entra no a receber de ninguém.', self::recebimentoSolto()),
            self::verificacao('taxa_orfa', 'Taxa da maquininha segue o pagamento', 'erro',
                'Taxa da maquininha ativa cujo pagamento já foi apagado (sairia duas vezes do caixa).', self::taxaOrfa()),
            self::verificacao('estoque_negativo', 'Estoque sem saldo negativo', 'erro',
                'Nenhuma peça com mais saídas (vendas e ajustes) do que entradas (notas).', self::estoqueNegativo()),
            self::verificacao('nota_caixa', 'Nota paga pela loja saiu do caixa', 'erro',
                'Nota ativa paga pela loja tem a saída no caixa com o mesmo valor; nota apagada não tem saída valendo.', self::notaNoCaixa()),
            self::verificacao('troca_caixa', 'Diferença da troca com a cliente no caixa', 'erro',
                'Troca com a cliente ativa tem a diferença no caixa (entrada ou saída) com o mesmo valor; troca desfeita não tem lançamento valendo.', self::trocaNoCaixa()),
            self::verificacao('nota_itens', 'Peças da nota somam o valor da nota', 'atencao',
                'Quantidade × custo − desconto das peças bate com o valor da nota (frete ou imposto à parte podem explicar a diferença).', self::itensDaNota()),
            self::verificacao('conta_negativa', 'Contas sem saldo negativo', 'atencao',
                'Saldo negativo costuma ser aporte ou saldo inicial que não foi lançado.', self::contaNegativa()),
            self::verificacao('auditoria', 'Todo registro tem a auditoria de criação', 'erro',
                'Cada venda, pagamento, nota, lançamento, peça, cliente e troca (com o fornecedor ou com a cliente) tem o evento de criação na auditoria (gravado pelo banco).', self::auditoriaFaltando()),
        ];
    }

    /** @return object{erros: int, atencoes: int} quantas verificações falharam, por gravidade */
    public static function resumo(array $verificacoes): object
    {
        $falhas = collect($verificacoes)->filter(fn ($v) => $v->total > 0);

        return (object) [
            'erros' => $falhas->where('gravidade', 'erro')->count(),
            'atencoes' => $falhas->where('gravidade', 'atencao')->count(),
        ];
    }

    /** @param  Collection<int, object{texto: string, url: ?string}>  $itens */
    private static function verificacao(string $codigo, string $titulo, string $gravidade, string $explicacao, Collection $itens): object
    {
        return (object) [
            'codigo' => $codigo, 'titulo' => $titulo, 'explicacao' => $explicacao, 'gravidade' => $gravidade,
            'total' => $itens->count(), 'itens' => $itens->take(self::LIMITE)->values()->all(),
        ];
    }

    private static function item(string $texto, ?string $url = null): object
    {
        return (object) ['texto' => $texto, 'url' => $url];
    }

    private static function codigo(int|string $numero): string
    {
        return 'V'.str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }

    // ---------------------------------------------------------------- vendas

    private static function parcelasDaVenda(): Collection
    {
        $parcelas = DB::table('parcelas')->groupBy('venda_id')->select('venda_id', DB::raw('SUM(valor) as soma'));

        return DB::table('vendas as v')->leftJoinSub($parcelas, 'p', 'p.venda_id', '=', 'v.id')->whereNull('v.cancelada_em')
            ->orderBy('v.numero')->get(['v.id', 'v.numero', 'v.valor', 'p.soma'])
            ->filter(fn ($v) => $v->soma !== null && self::c($v->soma) !== self::c($v->valor))
            ->map(fn ($v) => self::item(self::codigo($v->numero).': venda de '.Dinheiro::reais($v->valor).', parcelas somam '.Dinheiro::reais($v->soma),
                route('vendas.show', $v->id)))->values();
    }

    private static function itensDaVenda(): Collection
    {
        $itens = DB::table('venda_itens')->groupBy('venda_id')->select('venda_id', DB::raw('SUM(quantidade * preco_unitario) as soma'));

        return DB::table('vendas as v')->leftJoinSub($itens, 'i', 'i.venda_id', '=', 'v.id')->whereNull('v.cancelada_em')
            ->orderBy('v.numero')->get(['v.id', 'v.numero', 'v.valor_bruto', 'i.soma'])
            ->filter(fn ($v) => $v->soma !== null && self::c($v->soma) !== self::c($v->valor_bruto))
            ->map(fn ($v) => self::item(self::codigo($v->numero).': bruto de '.Dinheiro::reais($v->valor_bruto).', peças somam '.Dinheiro::reais($v->soma),
                route('vendas.show', $v->id)))->values();
    }

    private static function vendaVazia(): Collection
    {
        return DB::table('vendas as v')->whereNull('v.cancelada_em')
            ->where(fn ($q) => $q->whereNotExists(fn ($e) => $e->from('venda_itens')->whereColumn('venda_itens.venda_id', 'v.id'))
                ->orWhereNotExists(fn ($e) => $e->from('parcelas')->whereColumn('parcelas.venda_id', 'v.id')))
            ->orderBy('v.numero')->get(['v.id', 'v.numero'])
            ->map(fn ($v) => self::item(self::codigo($v->numero).': sem peça ou sem parcela', route('vendas.show', $v->id)))->values();
    }

    private static function recebidoAMais(): Collection
    {
        $recebido = DB::table('recebimentos')->whereNull('estornado_em')->whereNotNull('venda_id')->groupBy('venda_id')
            ->select('venda_id', DB::raw('SUM(valor) as soma'));

        return DB::table('vendas as v')->joinSub($recebido, 'r', 'r.venda_id', '=', 'v.id')->whereNull('v.cancelada_em')
            ->orderBy('v.numero')->get(['v.id', 'v.numero', 'v.valor', 'r.soma'])
            ->filter(fn ($v) => self::c($v->soma) > self::c($v->valor))
            ->map(fn ($v) => self::item(self::codigo($v->numero).': venda de '.Dinheiro::reais($v->valor).', recebido '.Dinheiro::reais($v->soma),
                route('vendas.show', $v->id)))->values();
    }

    private static function vendaApagadaAtiva(): Collection
    {
        $comRecebimento = DB::table('vendas as v')->whereNotNull('v.cancelada_em')
            ->whereExists(fn ($e) => $e->from('recebimentos as r')->whereColumn('r.venda_id', 'v.id')->whereNull('r.estornado_em'))
            ->get(['v.id', 'v.numero'])->map(fn ($v) => [$v, 'pagamento ainda valendo']);
        $comLancamento = DB::table('vendas as v')->whereNotNull('v.cancelada_em')
            ->whereExists(fn ($e) => $e->from('lancamentos_caixa as l')->whereColumn('l.venda_id', 'v.id')->whereNull('l.estornado_em'))
            ->get(['v.id', 'v.numero'])->map(fn ($v) => [$v, 'lançamento do caixa ainda valendo']);

        return $comRecebimento->concat($comLancamento)->sortBy(fn ($x) => $x[0]->numero)
            ->map(fn ($x) => self::item(self::codigo($x[0]->numero).' (apagada): '.$x[1], route('vendas.show', $x[0]->id)))->values();
    }

    private static function recebimentoSolto(): Collection
    {
        return DB::table('recebimentos')->whereNull('estornado_em')->whereNull('venda_id')->orderBy('data')->get(['data', 'valor'])
            ->map(fn ($r) => self::item('Pagamento de '.Dinheiro::reais($r->valor).' em '.Dinheiro::data($r->data).' sem venda',
                route('receber.index')))->values();
    }

    private static function taxaOrfa(): Collection
    {
        return DB::table('lancamentos_caixa as l')->join('recebimentos as r', 'r.id', '=', 'l.recebimento_id')
            ->whereNull('l.estornado_em')->whereNotNull('r.estornado_em')->orderBy('l.data')->get(['l.data', 'l.valor'])
            ->map(fn ($l) => self::item('Taxa de '.Dinheiro::reais($l->valor).' em '.Dinheiro::data($l->data).' com o pagamento já apagado',
                route('caixa.index', ['mes' => substr($l->data, 0, 7)])))->values();
    }

    // ---------------------------------------------------------------- estoque

    private static function estoqueNegativo(): Collection
    {
        return Estoque::pecas()->filter(fn ($p) => $p->saldo < 0)->sortBy('codigo')
            ->map(fn ($p) => self::item("Peça {$p->codigo}: saldo {$p->saldo} (entrou {$p->entrou}, ajustes {$p->ajustes}, vendidas {$p->vendidas})",
                route('estoque.index', ['ver' => 'todas', 'q' => $p->codigo])))->values();
    }

    private static function notaNoCaixa(): Collection
    {
        $saidas = DB::table('lancamentos_caixa')->whereNull('estornado_em')->whereNotNull('nota_fiscal_id')->groupBy('nota_fiscal_id')
            ->select('nota_fiscal_id', DB::raw('SUM(valor) as soma'));

        return DB::table('notas_fiscais as n')->leftJoinSub($saidas, 's', 's.nota_fiscal_id', '=', 'n.id')
            ->orderBy('n.emissao')->get(['n.numero', 'n.valor', 'n.paga_por', 'n.cancelada_em', 's.soma'])
            ->map(function ($n) {
                $saiu = self::c($n->soma ?? 0);
                $problema = match (true) {
                    $n->cancelada_em !== null => $saiu > 0 ? 'apagada, mas a saída de '.Dinheiro::reais($n->soma).' ainda vale' : null,
                    $n->paga_por === 'loja' => $saiu !== self::c($n->valor) ? 'paga pela loja, valor '.Dinheiro::reais($n->valor).', saiu do caixa '.Dinheiro::reais($n->soma ?? 0) : null,
                    default => $saiu > 0 ? 'paga pelo dono, mas saiu '.Dinheiro::reais($n->soma).' do caixa' : null,
                };

                return $problema ? self::item("Nota {$n->numero}: {$problema}", route('estoque.notas')) : null;
            })->filter()->values();
    }

    private static function trocaNoCaixa(): Collection
    {
        $lanc = DB::table('lancamentos_caixa as l')->join('categorias_caixa as c', 'c.id', '=', 'l.categoria_id')
            ->whereNull('l.estornado_em')->whereNotNull('l.troca_cliente_id')->groupBy('l.troca_cliente_id')
            ->select('l.troca_cliente_id', DB::raw("SUM(CASE WHEN c.tipo = 'entrada' THEN l.valor ELSE -l.valor END) as soma"));

        return DB::table('trocas_cliente as t')->join('vendas as v', 'v.id', '=', 't.venda_id')
            ->leftJoinSub($lanc, 'l', 'l.troca_cliente_id', '=', 't.id')
            ->orderBy('t.data')->get(['v.numero', 't.diferenca', 't.estornado_em', 'l.soma'])
            ->map(function ($t) {
                $caixa = self::c($t->soma ?? 0);
                $problema = $t->estornado_em !== null
                    ? ($caixa !== 0 ? 'troca desfeita, mas a diferença de '.Dinheiro::reais(abs($caixa), true).' ainda vale no caixa' : null)
                    : ($caixa !== self::c($t->diferenca) ? 'diferença '.Dinheiro::reais($t->diferenca).', no caixa '.Dinheiro::reais($caixa, true) : null);

                return $problema ? self::item('Troca da venda '.self::codigo($t->numero).": {$problema}") : null;
            })->filter()->values();
    }

    private static function itensDaNota(): Collection
    {
        $itens = DB::table('nota_itens')->groupBy('nota_fiscal_id')
            ->select('nota_fiscal_id', DB::raw('SUM(quantidade * custo_unitario - desconto) as soma'));

        return DB::table('notas_fiscais as n')->joinSub($itens, 'i', 'i.nota_fiscal_id', '=', 'n.id')->whereNull('n.cancelada_em')
            ->orderBy('n.emissao')->get(['n.numero', 'n.valor', 'i.soma'])
            ->filter(fn ($n) => self::c($n->soma) !== self::c($n->valor))
            ->map(fn ($n) => self::item("Nota {$n->numero}: valor ".Dinheiro::reais($n->valor).', peças somam '.Dinheiro::reais($n->soma),
                route('estoque.notas')))->values();
    }

    // ---------------------------------------------------------------- caixa e auditoria

    private static function contaNegativa(): Collection
    {
        return Caixa::saldos()->filter(fn ($c) => $c->saldo < 0)
            ->map(fn ($c) => self::item("{$c->nome}: ".Dinheiro::reais($c->saldo, true), route('caixa.index')))->values();
    }

    /** Tabela => [ação de criação, como chamar o registro]. */
    private const CRIACAO = [
        'vendas' => ['VENDA_REGISTRADA', 'venda'],
        'recebimentos' => ['RECEBIMENTO_LANCADO', 'pagamento'],
        'notas_fiscais' => ['NOTA_LANCADA', 'nota'],
        'lancamentos_caixa' => ['LANCAMENTO_CRIADO', 'lançamento do caixa'],
        'produtos' => ['PRODUTO_CRIADO', 'peça'],
        'clientes' => ['CLIENTE_CRIADA', 'cliente'],
        'trocas_fornecedor' => ['TROCA_FORNECEDOR_LANCADA', 'troca com o fornecedor'],
        'trocas_cliente' => ['TROCA_CLIENTE_LANCADA', 'troca com a cliente'],
    ];

    private static function auditoriaFaltando(): Collection
    {
        return collect(self::CRIACAO)->map(function ($criacao, $tabela) {
            [$acao, $nome] = $criacao;
            $faltam = DB::table("{$tabela} as t")->whereNotExists(fn ($e) => $e->from('audit_logs as a')
                ->where('a.action', $acao)->where('a.target_table', $tabela)->whereColumn('a.target_id', 't.id'))->count();

            return $faltam ? self::item("{$faltam} {$nome}(s) sem o evento {$acao}") : null;
        })->filter()->values();
    }
}
