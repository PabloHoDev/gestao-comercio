<?php

use App\Models\Loja\NotaFiscal;
use App\Models\Loja\Venda;
use App\Services\Loja\Caixa;
use App\Services\Loja\Estoque;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recebimentos;
use App\Services\Loja\Recebiveis;
use App\Services\Loja\Recusa;
use App\Services\Loja\Vendas;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;

/*
| Serviços da loja: preços, estoque, venda, recebimento, nota fiscal e caixa (centavos; dados fictícios).
*/

uses(BancoDeTestes::class);

beforeEach(fn () => Precos::esquecer());

/** Nota paga pelo dono com 1 peça de custo R$ 35,00 (Pix sugerido R$ 69,90, cartão R$ 78,90). */
function pecaEmEstoque(string $codigo = '012345', int $qtd = 1, int $custo = 3500): string
{
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'NF-'.$codigo, 'emissao' => '2026-11-01',
        'valor' => $custo * $qtd, 'paga_por' => 'dono',
        'itens' => [['codigo' => $codigo, 'descricao' => 'BRINCO TESTE '.$codigo, 'tipo' => 'brincos', 'quantidade' => $qtd, 'custo' => $custo]]]);

    return DB::table('produtos')->where('codigo', $codigo)->value('id');
}

function vender(string $peca, array $extra = []): Venda
{
    return Vendas::registrar($extra + ['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-20', 'forma' => 'pix',
        'pago_agora' => true, 'itens' => [['produto_id' => $peca]]]);
}

it('calcula o preço sugerido e o do cartão pela regra da loja', function (int $custo, int $pix, int $cartao) {
    expect(Precos::sugerido($custo))->toBe($pix)->and(Precos::cartao($pix))->toBe($cartao);
})->with([
    'custo R$ 35' => [3500, 6990, 7890],
    'custo R$ 49' => [4900, 9990, 11190],
    'custo R$ 79 (faixa 60–100)' => [7900, 14990, 16790],
    'custo R$ 60,60' => [6060, 11990, 13490],
]);

it('lê valores como se digita', function (string $texto, ?int $centavos) {
    expect(Dinheiro::centavos($texto))->toBe($centavos);
})->with([['1.234,56', 123456], ['12,5', 1250], ['89.90', 8990], ['1.000', 100000], ['R$ 76,90', 7690], ['', null], ['abc', null]]);

it('venda no Pix paga na hora: baixa o estoque, lança o recebimento e fica quitada', function () {
    $peca = pecaEmEstoque();
    $venda = vender($peca);

    $s = Recebiveis::vendas([$venda->id])->first();
    expect($venda->codigo)->toBe('V001')
        ->and((float) $venda->valor)->toBe(69.90)
        ->and(Estoque::saldo($peca))->toBe(0)
        ->and($s->situacao)->toBe(Recebiveis::QUITADA)
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(6990);
});

it('não vende a peça sem unidade disponível', function () {
    $peca = pecaEmEstoque();
    vender($peca);

    expect(fn () => vender($peca))->toThrow(Recusa::class, 'não tem unidade disponível');
});

it('crediário em 3x usa o preço do cartão e divide os centavos na última parcela', function () {
    $peca = pecaEmEstoque(custo: 3500);
    $venda = vender($peca, ['forma' => 'crediario', 'parcelas' => 3, 'primeiro_vencimento' => '2026-12-10', 'pago_agora' => false,
        'itens' => [['produto_id' => $peca, 'preco' => 20000]]]);

    $parcelas = DB::table('parcelas')->where('venda_id', $venda->id)->orderBy('numero')->get();
    expect($parcelas->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([66.67, 66.67, 66.66])
        ->and($parcelas->pluck('vencimento')->all())->toBe(['2026-12-10', '2027-01-10', '2027-02-10'])
        ->and(DB::table('venda_itens')->where('venda_id', $venda->id)->value('tabela_preco'))->toBe('cartao');

    // sem preço digitado, o crediário usa o preço do cartão
    $outra = vender(pecaEmEstoque('000777'), ['forma' => 'crediario', 'parcelas' => 2, 'primeiro_vencimento' => '2026-12-10', 'pago_agora' => false]);
    expect((float) $outra->valor)->toBe(78.90);
});

it('parcela atrasada aparece e some quando o dono dá baixa', function () {
    $venda = vender(pecaEmEstoque(), ['forma' => 'crediario', 'parcelas' => 2, 'primeiro_vencimento' => '2026-11-01', 'pago_agora' => false,
        'itens' => [['produto_id' => pecaEmEstoque('000888'), 'preco' => 11000]]]);

    $s = Recebiveis::vendas([$venda->id], '2026-11-29')->first();
    expect($s->situacao)->toBe(Recebiveis::ATRASADA)->and($s->atraso)->toBe(5500);

    Recebimentos::darBaixa(['parcela_id' => $s->parcelas[0]->id, 'data' => '2026-11-29', 'valor' => 5500, 'forma' => 'pix']);

    $s = Recebiveis::vendas([$venda->id], '2026-11-29')->first();
    expect($s->situacao)->toBe(Recebiveis::EM_DIA)->and($s->falta)->toBe(5500)
        ->and(fn () => Recebimentos::darBaixa(['parcela_id' => $s->parcelas[1]->id, 'data' => '2026-11-29', 'valor' => 9000]))
        ->toThrow(Recusa::class, 'passa do que falta');
});

it('cartão: a maquininha paga no próximo dia útil e a taxa vai para o caixa', function () {
    $venda = vender(pecaEmEstoque(), ['forma' => 'credito_parcelado', 'parcelas' => 3, 'data' => '2026-11-27']); // sexta

    $parcela = DB::table('parcelas')->where('venda_id', $venda->id)->first();
    expect($parcela->pagador)->toBe('maquininha')
        ->and($parcela->vencimento)->toBe('2026-11-30') // segunda
        ->and((float) $venda->valor)->toBe(78.90)
        ->and(DB::table('recebimentos')->where('venda_id', $venda->id)->exists())->toBeFalse(); // pago_agora não vale no cartão

    $r = Recebimentos::darBaixa(['parcela_id' => $parcela->id, 'data' => '2026-11-30', 'valor' => 7890, 'liquido' => 7062]);

    expect($r->forma)->toBe('repasse_maquininha')
        ->and(Caixa::saldos()->firstWhere('nome', 'Maquininha')->saldo)->toBe(7062)
        ->and(Recebiveis::vendas([$venda->id])->first()->situacao)->toBe(Recebiveis::QUITADA);

    Recebimentos::estornar($r, 'Lancei errado');
    expect(Caixa::saldos()->firstWhere('nome', 'Maquininha')->saldo)->toBe(0); // a taxa sai junto
});

it('na campanha, a peça da campanha usa o preço dela e a venda fica ligada', function () {
    $peca = pecaEmEstoque(qtd: 2);
    $campanha = Loja::campanha();
    Loja::grava('campanha_pecas', ['campanha_id' => $campanha, 'produto_id' => $peca, 'preco_de' => 69.90, 'preco_pix' => 59.90, 'preco_cartao' => 66.90]);

    $novembro = vender($peca);
    $dezembro = vender($peca, ['data' => '2026-12-01', 'forma' => 'credito_parcelado', 'parcelas' => 3]);

    expect((float) $novembro->valor)->toBe(69.90)->and($novembro->campanha_id)->toBeNull()
        ->and((float) $dezembro->valor)->toBe(66.90)->and($dezembro->campanha_id)->toBe($campanha);
});

it('apagar a venda estorna o recebimento, devolve a peça e pede motivo', function () {
    $peca = pecaEmEstoque();
    $venda = vender($peca);

    expect(fn () => Vendas::cancelar($venda, ' '))->toThrow(Recusa::class, 'Diga por que');

    Vendas::cancelar($venda, 'Lançada duas vezes');

    expect(Estoque::saldo($peca))->toBe(1)
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(0)
        ->and(DB::table('vendas')->where('id', $venda->id)->value('cancelada_em'))->not->toBeNull()
        ->and(Recebiveis::vendas([$venda->id]))->toBeEmpty();
});

it('nota paga pela loja sai do caixa; apagar a nota tira do estoque e do caixa', function () {
    $nota = Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => '999', 'emissao' => '2026-11-25', 'valor' => 7000,
        'paga_por' => 'loja', 'itens' => [['codigo' => '000123', 'descricao' => 'COLAR TESTE', 'tipo' => 'colares', 'quantidade' => 2, 'custo' => 3500]]]);
    $peca = DB::table('produtos')->where('codigo', '000123')->value('id');

    expect(Estoque::saldo($peca))->toBe(2)
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(-7000)
        ->and(fn () => Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => '999', 'emissao' => '2026-11-25', 'valor' => 1,
            'paga_por' => 'dono', 'itens' => [['codigo' => '000124', 'descricao' => 'X', 'tipo' => 'colares', 'quantidade' => 1, 'custo' => 1]]]))
        ->toThrow(Recusa::class, 'já foi lançada');

    vender($peca);
    expect(fn () => Notas::cancelar($nota, 'Errada'))->toThrow(Recusa::class, 'já saiu do estoque');

    Vendas::cancelar(Venda::first(), 'Teste');
    Notas::cancelar(NotaFiscal::find($nota->id), 'Lançada errada');

    expect(Estoque::saldo($peca))->toBe(0)->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(0);
});

it('ajuste de estoque baixa a peça e pode ser apagado', function () {
    $peca = pecaEmEstoque();
    $ajuste = Notas::ajustar(['produto_id' => $peca, 'quantidade' => 1, 'motivo' => 'vendida_sem_registro', 'data' => '2026-11-29']);

    expect(Estoque::saldo($peca))->toBe(0)
        ->and(fn () => Notas::ajustar(['produto_id' => $peca, 'quantidade' => 1, 'motivo' => 'perda', 'data' => '2026-11-29']))
        ->toThrow(Recusa::class, 'não tem 1 unidade');

    Notas::estornarAjuste($ajuste, 'Achei a peça');
    expect(Estoque::saldo($peca))->toBe(1);
});

it('caixa: aporte, despesa a pagar, pagamento e transferência entre contas', function () {
    $loja = Loja::conta();
    $maquininha = Loja::conta('Maquininha');

    Lancamentos::lancar(['data' => '2026-11-29', 'descricao' => 'Aporte para o Natal', 'categoria_id' => Loja::categoria('Aporte'),
        'valor' => 50000, 'situacao' => 'pago', 'conta_id' => $loja]);
    $conta = Lancamentos::lancar(['data' => '2026-12-05', 'descricao' => 'Internet', 'categoria_id' => Loja::categoria('Despesas fixas'),
        'valor' => 10000, 'situacao' => 'a_pagar', 'conta_id' => $loja]);
    Lancamentos::lancar(['data' => '2026-11-29', 'descricao' => 'Repasse', 'categoria_id' => Loja::categoria('Transferência'),
        'valor' => 20000, 'situacao' => 'a_pagar', 'conta_id' => $loja, 'conta_destino_id' => $maquininha]);

    $saldo = fn (string $nome) => Caixa::saldos()->firstWhere('nome', $nome)->saldo;
    expect($saldo('Conta da loja'))->toBe(30000)->and($saldo('Maquininha'))->toBe(20000); // a pagar ainda não sai

    Lancamentos::pagar($conta, '2026-12-05', $loja);
    expect($saldo('Conta da loja'))->toBe(20000);

    Lancamentos::estornar($conta->refresh(), 'Paguei pela conta pessoal');
    expect($saldo('Conta da loja'))->toBe(30000);
});

it('a nova venda grava o WhatsApp no formato da ficha e recusa número inválido', function () {
    $venda = Vendas::registrar(['cliente' => 'Cliente Exemplo Z', 'whatsapp' => '11 99999 7777', 'data' => '2026-11-20', 'forma' => 'pix',
        'itens' => [['descricao' => 'Peça', 'preco' => 5000]]]);

    expect($venda->cliente->whatsapp)->toBe('(11) 9 9999-7777')
        ->and(fn () => Vendas::registrar(['cliente' => 'Cliente Exemplo Y', 'whatsapp' => '123', 'data' => '2026-11-20', 'forma' => 'pix',
            'itens' => [['descricao' => 'Peça', 'preco' => 5000]]]))->toThrow(Recusa::class, 'WhatsApp inválido')
        ->and(DB::table('clientes')->where('nome', 'Cliente Exemplo Y')->exists())->toBeFalse();
});
