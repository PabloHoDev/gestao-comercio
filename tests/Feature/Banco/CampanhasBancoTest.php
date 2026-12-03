<?php

use App\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;

/*
| Campanhas, peças da campanha e cancelamento de nota fiscal, pelo usuário do app.
*/

uses(BancoDeTestes::class);

function campanhaDeExemplo(): object
{
    return DB::table('campanhas')->where('id', Loja::campanha())->first();
}

it('nasce sem campanha e com a premissa da promoção comum', function () {
    expect(DB::table('campanhas')->count())->toBe(0)
        ->and((float) DB::table('parametros')->where('chave', 'desconto_promocao')->value('valor'))->toBe(0.05);
});

it('grava a campanha com vigência, desconto, parcelas e entrega grátis', function () {
    $c = campanhaDeExemplo();

    expect($c->inicio)->toBe('2026-12-01')
        ->and($c->fim)->toBe('2026-12-31')
        ->and((float) $c->desconto_pix)->toBe(0.15)
        ->and((int) $c->parcelas_max)->toBe(3)
        ->and((bool) $c->leve2_entrega_gratis)->toBeTrue()
        ->and((float) $c->entrega_gratis_acima)->toBe(150.0);
});

it('valida as datas e o desconto da campanha', function (array $dados, string $mensagem) {
    expect(fn () => Loja::grava('campanhas', $dados + [
        'nome' => 'Teste', 'inicio' => '2027-01-01', 'fim' => '2027-01-31', 'desconto_pix' => 0.1, 'parcelas_max' => 3,
    ]))->toThrow(QueryException::class, $mensagem);
})->with([
    'fim antes do início' => [['fim' => '2026-12-31'], 'termina depois de começar'],
    'desconto de 100%' => [['desconto_pix' => 1], 'fora de 0% a 100%'],
    'parcelas demais' => [['parcelas_max' => 10], 'de 1 a 6 parcelas'],
]);

it('encerrar pede motivo, não tem volta e não deixa apagar', function () {
    $id = campanhaDeExemplo()->id;

    expect(fn () => DB::table('campanhas')->where('id', $id)->update(['encerrada_em' => now()]))
        ->toThrow(QueryException::class, 'motivo do encerramento');

    DB::table('campanhas')->where('id', $id)->update(['encerrada_em' => now(), 'motivo_encerramento' => 'Teste']);

    expect(AuditLog::where('action', 'CAMPANHA_ENCERRADA')->where('target_id', $id)->exists())->toBeTrue()
        ->and(fn () => DB::table('campanhas')->where('id', $id)->update(['nome' => 'Outra']))
        ->toThrow(QueryException::class, 'encerrada não pode ser alterada')
        ->and(fn () => DB::table('campanhas')->where('id', $id)->delete())
        ->toThrow(QueryException::class, 'Ninguém é apagado');
});

it('guarda o preço de cada peça na campanha, com o Pix nunca acima do preço "de"', function () {
    $campanha = campanhaDeExemplo()->id;
    $peca = Loja::produto();
    $preco = ['campanha_id' => $campanha, 'produto_id' => $peca, 'preco_de' => 79.90, 'preco_pix' => 67.90, 'preco_cartao' => 76.90];

    $id = Loja::grava('campanha_pecas', $preco);

    expect(fn () => Loja::grava('campanha_pecas', $preco))->toThrow(QueryException::class) // a peça entra uma vez
        ->and(fn () => Loja::grava('campanha_pecas', ['produto_id' => Loja::produto(['codigo' => '000002']), 'preco_pix' => 99] + $preco))
        ->toThrow(QueryException::class, 'não pode passar do preço de')
        ->and(fn () => DB::table('campanha_pecas')->where('id', $id)->delete())->toThrow(QueryException::class, 'Ninguém é apagado');
});

it('liga a venda à campanha, a peça ao site e a entrega à venda', function () {
    $venda = Loja::venda(extra: ['campanha_id' => campanhaDeExemplo()->id]);
    $peca = Loja::produto(['ref_site' => 'LU-003']);
    Loja::lancamento(['categoria_id' => Loja::categoria('Frete'), 'descricao' => 'Entrega', 'valor' => 20, 'venda_id' => $venda]);

    expect(DB::table('vendas')->where('id', $venda)->value('campanha_id'))->toBe(campanhaDeExemplo()->id)
        ->and(DB::table('produtos')->where('id', $peca)->value('ref_site'))->toBe('LU-003')
        ->and(DB::table('lancamentos_caixa')->where('venda_id', $venda)->sum('valor'))->toEqual(20)
        ->and(fn () => Loja::produto(['codigo' => '000009', 'ref_site' => 'LU-003']))->toThrow(QueryException::class); // ref única
});

it('cancela a nota com motivo, congela e não aceita peça nova', function () {
    $nota = Loja::nota();

    expect(fn () => DB::table('notas_fiscais')->where('id', $nota)->update(['cancelada_em' => now()]))
        ->toThrow(QueryException::class, 'motivo do estorno ou cancelamento');

    DB::table('notas_fiscais')->where('id', $nota)->update(['cancelada_em' => now(), 'motivo_cancelamento' => 'Lançada duas vezes']);

    expect(AuditLog::where('action', 'NOTA_CANCELADA')->where('target_id', $nota)->exists())->toBeTrue()
        ->and(fn () => DB::table('notas_fiscais')->where('id', $nota)->update(['valor' => 1]))
        ->toThrow(QueryException::class, 'não pode ser alterado')
        ->and(fn () => Loja::grava('nota_itens', ['nota_fiscal_id' => $nota, 'produto_id' => Loja::produto(), 'quantidade' => 1, 'custo_unitario' => 10]))
        ->toThrow(QueryException::class, 'Nota cancelada não recebe peças');
});

it('a nota continua sendo alterada e auditada normalmente', function () {
    $nota = Loja::nota();
    DB::table('notas_fiscais')->where('id', $nota)->update(['valor' => 150]);

    expect(AuditLog::where('action', 'NOTA_ALTERADA')->where('target_id', $nota)->exists())->toBeTrue()
        ->and(fn () => DB::table('notas_fiscais')->where('id', $nota)->update(['paga_por' => 'outro']))
        ->toThrow(QueryException::class, 'dono ou loja');
});
