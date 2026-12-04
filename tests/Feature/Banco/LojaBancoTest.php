<?php

use App\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Autor;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| proteções das tabelas da loja no próprio banco (triggers), pelo usuário do app.
*/

uses(BancoDeTestes::class);

function auditoria(string $acao): ?AuditLog
{
    return AuditLog::query()->where('action', $acao)->orderByDesc('id')->first();
}

// ------------------------------------------------------------------ dados iniciais

it('nasce com as 4 contas, as categorias do caixa, as premissas e as taxas da maquininha de exemplo', function () {
    expect(DB::table('contas')->orderBy('ordem')->pluck('nome')->all())
        ->toBe(['Conta da loja', 'Maquininha', 'Dinheiro em caixa', 'Conta pessoal'])
        ->and(DB::table('contas')->where('mistura_pf', true)->pluck('nome')->all())->toBe(['Conta pessoal'])
        ->and(DB::table('categorias_caixa')->count())->toBe(15) // 13 iniciais + as 2 da troca com a cliente (E4)
        ->and(DB::table('categorias_caixa')->where('grupo', 'Troca com cliente')->orderBy('ordem')->pluck('tipo')->all())->toBe(['entrada', 'saida'])
        ->and(DB::table('categorias_caixa')->where('tipo', 'transferencia')->count())->toBe(1)
        ->and((float) DB::table('parametros')->where('chave', 'acrescimo_cartao')->value('valor'))->toBe(0.12)
        ->and((float) DB::table('parametros')->where('chave', 'despesas_sem_cartao')->value('valor'))->toBe(0.16)
        ->and(DB::table('maquininha_faixas')->count())->toBe(5)
        ->and((float) DB::table('maquininha_faixas')->where('faturamento_ate', 3000)->value('credito_3x'))->toBe(0.1049);
});

// ------------------------------------------------------------------ ninguém é apagado

it('não deixa apagar nada da loja', function (string $tabela, Closure $cria, string $mensagem) {
    $id = $cria();

    expect(fn () => DB::table($tabela)->where('id', $id)->delete())->toThrow(QueryException::class, $mensagem);
})->with([
    'cliente' => ['clientes', fn () => Loja::cliente(), 'a cliente fica no histórico'],
    'peça' => ['produtos', fn () => Loja::produto(), 'a peça fica no histórico'],
    'venda' => ['vendas', fn () => Loja::venda(), 'cancele a venda'],
    'recebimento' => ['recebimentos', fn () => Loja::recebimento(), 'estorne o recebimento'],
    'lançamento' => ['lancamentos_caixa', fn () => Loja::lancamento(), 'estorne o lançamento'],
    'conta' => ['contas', fn () => Loja::conta(), 'desative a conta'],
]);

it('não deixa apagar premissa', function () {
    expect(fn () => DB::table('parametros')->where('chave', 'reinvestir')->delete())
        ->toThrow(QueryException::class, 'as premissas ficam');
});

// ------------------------------------------------------------------ autoria e auditoria (LGPD)

it('grava quem registrou e audita a cliente sem nome nem contato', function () {
    $dono = Pessoas::dono();
    Autor::como($dono->id);

    $cliente = Loja::cliente(['nome' => 'Cliente Exemplo Sigilosa', 'whatsapp' => '11999990000']);

    $evento = auditoria('CLIENTE_CRIADA');
    expect(DB::table('clientes')->where('id', $cliente)->value('criado_por'))->toBe($dono->id)
        ->and($evento->actor_id)->toBe($dono->id)
        ->and($evento->target_id)->toBe($cliente)
        ->and(json_encode($evento->getAttributes()))->not->toContain('Sigilosa')
        ->and(json_encode($evento->getAttributes()))->not->toContain('11999990000');
});

it('audita a venda com número e forma, sem valor nem cliente', function () {
    $venda = Loja::venda(extra: ['numero' => 9, 'forma' => 'crediario', 'parcelas' => 3, 'primeiro_vencimento' => '2026-11-20']);

    expect(auditoria('VENDA_REGISTRADA')->details)->toEqual(['numero' => 9, 'forma' => 'crediario'])
        ->and(auditoria('VENDA_REGISTRADA')->target_id)->toBe($venda);
});

it('não deixa trocar quem registrou nem o número da venda', function () {
    $venda = Loja::venda();

    expect(fn () => DB::table('vendas')->where('id', $venda)->update(['numero' => 2]))
        ->toThrow(QueryException::class, 'O número da venda não pode mudar');
    expect(fn () => DB::table('vendas')->where('id', $venda)->update(['criado_por' => Pessoas::dono()->id]))
        ->toThrow(QueryException::class, 'Quem registrou não pode mudar');
});

it('audita a premissa alterada com o de/para', function () {
    DB::table('parametros')->where('chave', 'reinvestir')->update(['valor' => 0.5]);

    expect(auditoria('PARAMETRO_ALTERADO')->details)->toEqual(['chave' => 'reinvestir', 'de' => 0.6, 'para' => 0.5]);
});

// ------------------------------------------------------------------ vendas

it('confere valor, desconto e forma da venda', function (array $dados, string $mensagem) {
    expect(fn () => Loja::venda(extra: $dados))->toThrow(QueryException::class, $mensagem);
})->with([
    'valor ≠ bruto − desconto' => [['valor_bruto' => 110, 'desconto' => 10, 'valor' => 110], 'bruto menos o desconto'],
    'desconto maior que a venda' => [['valor_bruto' => 50, 'desconto' => 60, 'valor' => -10], 'Desconto da venda inválido'],
    'valor zero' => [['valor_bruto' => 0, 'valor' => 0], 'maior que zero'],
    'forma desconhecida' => [['forma' => 'cheque'], 'Forma de pagamento da venda inválida'],
    'à vista com parcelas' => [['forma' => 'pix', 'parcelas' => 2], 'Venda à vista tem 1 parcela'],
    'cartão em 4x' => [['forma' => 'credito_parcelado', 'parcelas' => 4], 'Cartão parcelado: 2 ou 3 vezes'],
    'crediário em 7x' => [['forma' => 'crediario', 'parcelas' => 7, 'primeiro_vencimento' => '2026-11-20'], 'de 1 a 6 parcelas'],
    'crediário sem vencimento' => [['forma' => 'crediario', 'parcelas' => 3], 'Crediário precisa do 1º vencimento'],
]);

it('aceita as formas da loja', function () {
    $cliente = Loja::cliente();
    Loja::venda($cliente, ['numero' => 1, 'forma' => 'debito']);
    Loja::venda($cliente, ['numero' => 2, 'forma' => 'credito_parcelado', 'parcelas' => 3]);
    Loja::venda($cliente, ['numero' => 3, 'forma' => 'crediario', 'parcelas' => 3, 'primeiro_vencimento' => '2026-11-20']);
    Loja::venda($cliente, ['numero' => 4, 'valor_bruto' => 120, 'desconto' => 10, 'valor' => 110]);

    expect(DB::table('vendas')->count())->toBe(4);
});

it('não repete o número da venda', function () {
    $cliente = Loja::cliente();
    Loja::venda($cliente);

    expect(fn () => Loja::venda($cliente))->toThrow(QueryException::class);
});

it('item sem peça precisa de descrição', function () {
    $venda = Loja::venda();

    expect(fn () => Loja::grava('venda_itens', ['venda_id' => $venda, 'preco_unitario' => 110, 'tabela_preco' => 'pix']))
        ->toThrow(QueryException::class, 'Item sem peça precisa de descrição');

    Loja::grava('venda_itens', ['venda_id' => $venda, 'produto_id' => Loja::produto(), 'preco_unitario' => 110, 'tabela_preco' => 'pix']);
    expect(DB::table('venda_itens')->count())->toBe(1);
});

it('cancelar a venda pede motivo, marca a hora, audita e congela a venda', function () {
    $venda = Loja::venda();
    Loja::parcela($venda);

    expect(fn () => DB::table('vendas')->where('id', $venda)->update(['cancelada_em' => now()]))
        ->toThrow(QueryException::class, 'Informe o motivo');

    DB::table('vendas')->where('id', $venda)->update(['cancelada_em' => '2000-01-01 00:00:00', 'motivo_cancelamento' => 'Lançada em dobro']);

    expect(DB::table('vendas')->where('id', $venda)->value('cancelada_em'))->not->toBe('2000-01-01 00:00:00')
        ->and(auditoria('VENDA_CANCELADA')->target_id)->toBe($venda);
    expect(fn () => DB::table('vendas')->where('id', $venda)->update(['observacao' => 'x']))
        ->toThrow(QueryException::class, 'não pode ser alterado');
    expect(fn () => Loja::parcela($venda, ['numero' => 2]))
        ->toThrow(QueryException::class, 'Venda cancelada não muda');
    expect(fn () => Loja::recebimento(['venda_id' => $venda]))
        ->toThrow(QueryException::class, 'Venda cancelada não recebe pagamento');
});

it('venda não nasce cancelada', function () {
    expect(fn () => Loja::venda(extra: ['cancelada_em' => now(), 'motivo_cancelamento' => 'x']))
        ->toThrow(QueryException::class, 'nasce sem estorno');
});

it('parcela é da cliente ou da maquininha e não repete o número', function () {
    $venda = Loja::venda();
    Loja::parcela($venda, ['pagador' => 'maquininha']);

    expect(fn () => Loja::parcela($venda, ['numero' => 2, 'pagador' => 'banco']))->toThrow(QueryException::class, 'cliente ou maquininha');
    expect(fn () => Loja::parcela($venda))->toThrow(QueryException::class);
});

// ------------------------------------------------------------------ recebimentos

it('o recebimento herda a venda da parcela e a cliente da venda', function () {
    $cliente = Loja::cliente();
    $venda = Loja::venda($cliente);
    $parcela = Loja::parcela($venda);

    $recebimento = Loja::recebimento(['parcela_id' => $parcela]);

    $linha = DB::table('recebimentos')->where('id', $recebimento)->first();
    expect($linha->venda_id)->toBe($venda)->and($linha->cliente_id)->toBe($cliente);
});

it('recusa parcela de outra venda e venda de outra cliente', function () {
    $venda = Loja::venda();
    $outra = Loja::venda(extra: ['numero' => 2]);
    $parcelaDaOutra = Loja::parcela($outra);

    expect(fn () => Loja::recebimento(['venda_id' => $venda, 'parcela_id' => $parcelaDaOutra]))
        ->toThrow(QueryException::class, 'A parcela não é desta venda');
    expect(fn () => Loja::recebimento(['venda_id' => $venda, 'cliente_id' => Loja::cliente(['nome' => 'Cliente Exemplo B'])]))
        ->toThrow(QueryException::class, 'A venda não é desta cliente');
});

it('aceita recebimento sem venda ligada (o painel avisa)', function () {
    Loja::recebimento(['cliente_id' => Loja::cliente()]);

    expect(auditoria('RECEBIMENTO_LANCADO')->details)->toMatchArray(['venda_id' => null, 'forma' => 'pix']);
});

it('estorno do recebimento pede motivo e não volta atrás', function () {
    $recebimento = Loja::recebimento();

    DB::table('recebimentos')->where('id', $recebimento)->update(['estornado_em' => now(), 'motivo_estorno' => 'Pix devolvido']);

    expect(auditoria('RECEBIMENTO_ESTORNADO')->target_id)->toBe($recebimento);
    expect(fn () => DB::table('recebimentos')->where('id', $recebimento)->update(['estornado_em' => null]))
        ->toThrow(QueryException::class, 'não pode ser alterado');
});

it('recusa recebimento zerado e forma desconhecida', function () {
    expect(fn () => Loja::recebimento(['valor' => 0]))->toThrow(QueryException::class, 'maior que zero');
    expect(fn () => Loja::recebimento(['forma' => 'cheque']))->toThrow(QueryException::class, 'Forma do recebimento inválida');
});

// ------------------------------------------------------------------ caixa

it('lançamento pago precisa da conta; a pagar pode ficar sem', function () {
    expect(fn () => Loja::lancamento(['conta_id' => null]))->toThrow(QueryException::class, 'Lançamento pago precisa da conta');

    Loja::lancamento(['conta_id' => null, 'situacao' => 'a_pagar']);
    expect(auditoria('LANCAMENTO_CRIADO')->details)->toMatchArray(['situacao' => 'a_pagar']);
});

it('transferência tem origem e destino diferentes; só ela tem destino', function () {
    $transferencia = Loja::categoria('Transferência');
    $loja = Loja::conta();
    $dinheiro = Loja::conta('Dinheiro em caixa');

    expect(fn () => Loja::lancamento(['categoria_id' => $transferencia, 'conta_destino_id' => $loja]))
        ->toThrow(QueryException::class, 'origem e de destino diferentes');
    expect(fn () => Loja::lancamento(['conta_destino_id' => $dinheiro]))
        ->toThrow(QueryException::class, 'Só a transferência tem conta de destino');

    Loja::lancamento(['categoria_id' => $transferencia, 'conta_destino_id' => $dinheiro, 'descricao' => 'Troco']);
    expect(DB::table('lancamentos_caixa')->count())->toBe(1);
});

// ------------------------------------------------------------------ estoque e cadastros

it('confere peça, nota, item da nota e ajuste', function () {
    expect(fn () => Loja::produto(['tipo' => 'relogios']))->toThrow(QueryException::class, 'Tipo de peça inválido');
    expect(fn () => Loja::nota(extra: ['paga_por' => 'banco']))->toThrow(QueryException::class, 'dono ou loja');

    $produto = Loja::produto();
    $nota = Loja::nota();
    expect(fn () => Loja::grava('nota_itens', ['nota_fiscal_id' => $nota, 'produto_id' => $produto, 'quantidade' => 0, 'custo_unitario' => 30]))
        ->toThrow(QueryException::class, 'quantidade da nota');
    expect(fn () => Loja::grava('ajustes_estoque', ['produto_id' => $produto, 'quantidade' => 1, 'motivo' => 'sumiu', 'data' => '2026-11-20']))
        ->toThrow(QueryException::class, 'Motivo do ajuste inválido');

    Loja::grava('nota_itens', ['nota_fiscal_id' => $nota, 'produto_id' => $produto, 'quantidade' => 1, 'custo_unitario' => 30]);
    Loja::grava('ajustes_estoque', ['produto_id' => $produto, 'quantidade' => 1, 'motivo' => 'devolucao', 'data' => '2026-11-20', 'nota_fiscal_id' => $nota]);
    expect(auditoria('AJUSTE_ESTOQUE_LANCADO')->details)->toMatchArray(['motivo' => 'devolucao', 'quantidade' => 1]);
});

it('não repete código de peça nem a nota do mesmo fornecedor', function () {
    Loja::produto();
    expect(fn () => Loja::produto())->toThrow(QueryException::class);

    $fornecedor = Loja::fornecedor();
    Loja::nota($fornecedor);
    expect(fn () => Loja::nota($fornecedor))->toThrow(QueryException::class);
});

it('a meta do mês é sempre no dia 1 e guarda quem definiu', function () {
    $dono = Pessoas::dono();
    Autor::como($dono->id);

    expect(fn () => Loja::grava('metas_mensais', ['mes' => '2026-12-15', 'valor' => 3000]))
        ->toThrow(QueryException::class, 'sempre o dia 1');

    $meta = Loja::grava('metas_mensais', ['mes' => '2026-12-01', 'valor' => 3000, 'motivo' => 'Natal']);
    expect(DB::table('metas_mensais')->where('id', $meta)->value('definido_por'))->toBe($dono->id)
        ->and(auditoria('META_DEFINIDA')->details)->toEqual(['mes' => '2026-12-01', 'ativa' => 1]);
});

it('a taxa da maquininha fica entre 0% e 100%', function () {
    expect(fn () => Loja::grava('maquininha_faixas', [
        'maquininha' => 'Maquininha Exemplo', 'debito' => 1.69, 'credito_1x' => 0.03, 'credito_3x' => 0.11, 'vigente_desde' => '2026-12-01',
    ]))->toThrow(QueryException::class, 'fora de 0% a 100%');
});
