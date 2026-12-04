<?php

use App\Models\AuditLog;
use App\Models\Loja\LancamentoCaixa;
use App\Models\Loja\TrocaCliente;
use App\Models\Loja\Venda;
use App\Models\Loja\VendaItem;
use App\Services\Loja\Conferencia;
use App\Services\Loja\Estoque;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use App\Services\Loja\Vendas;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Troca com a cliente (E4): a peça devolvida volta ao estoque, a nova sai, e a diferença é acertada na hora no caixa.
| A venda original não muda. Desfazer só com a peça devolvida no estoque; venda com troca ativa não é apagada.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'UTC'));
    // Peças com preço manual no Pix (o cartão sai pela regra): A R$ 70,00 · B R$ 90,00 · C R$ 50,00 · D R$ 70,00.
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => '8001', 'emissao' => '2026-11-01', 'valor' => 12000,
        'paga_por' => 'dono', 'itens' => [
            ['codigo' => '090001', 'descricao' => 'ANEL A TESTE', 'tipo' => 'aneis', 'quantidade' => 2, 'custo' => 2000, 'preco_pix' => 7000],
            ['codigo' => '090002', 'descricao' => 'ANEL B TESTE', 'tipo' => 'aneis', 'quantidade' => 2, 'custo' => 2000, 'preco_pix' => 9000],
            ['codigo' => '090003', 'descricao' => 'ANEL C TESTE', 'tipo' => 'aneis', 'quantidade' => 1, 'custo' => 2000, 'preco_pix' => 5000],
            ['codigo' => '090004', 'descricao' => 'ANEL D TESTE', 'tipo' => 'aneis', 'quantidade' => 1, 'custo' => 2000, 'preco_pix' => 7000],
        ]]);
});

function anel(string $letra): string
{
    return DB::table('produtos')->where('codigo', '09000'.['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4][$letra])->value('id');
}

/** Venda paga de 1 anel A (R$ 70,00 no Pix, ou o preço do cartão no crédito). */
function vendaDoAnelA(string $forma = 'pix'): VendaItem
{
    $venda = Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-15', 'forma' => $forma, 'pago_agora' => true,
        'itens' => [['produto_id' => anel('A')]]]);

    return $venda->itens()->firstOrFail();
}

function lancamentoDa(TrocaCliente $t): ?LancamentoCaixa
{
    return LancamentoCaixa::query()->where('troca_cliente_id', $t->id)->first();
}

it('peça mais cara: a cliente paga a diferença, que entra no caixa; a venda não muda', function () {
    $item = vendaDoAnelA();
    $troca = Vendas::trocar($item, ['codigo' => '090002', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']);
    $l = lancamentoDa($troca);

    expect((float) $troca->preco_devolvido)->toBe(70.0)
        ->and((float) $troca->preco_novo)->toBe(90.0)
        ->and((float) $troca->diferenca)->toBe(20.0)
        ->and(Estoque::saldo(anel('A')))->toBe(2)
        ->and(Estoque::saldo(anel('B')))->toBe(1)
        ->and((float) $l->valor)->toBe(20.0)
        ->and($l->categoria->nome)->toContain('diferença recebida')
        ->and($l->conta->nome)->toBe('Conta da loja')
        ->and((float) Venda::find($item->venda_id)->valor)->toBe(70.0)
        ->and(AuditLog::where('action', 'TROCA_CLIENTE_LANCADA')->where('target_id', $troca->id)->first()->details)
        ->toMatchArray(['venda_id' => $item->venda_id, 'quantidade' => 1])
        ->and(collect(Conferencia::rodar())->where('gravidade', 'erro')->sum('total'))->toBe(0);
});

it('peça mais barata: a loja devolve (sai do caixa); mesmo preço: o caixa não muda', function () {
    $item = vendaDoAnelA();
    $barata = Vendas::trocar($item, ['codigo' => '090003', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'dinheiro']);

    expect((float) $barata->diferenca)->toBe(-20.0)
        ->and(lancamentoDa($barata)->categoria->nome)->toContain('diferença devolvida')
        ->and(lancamentoDa($barata)->conta->nome)->toBe('Dinheiro em caixa');

    Vendas::desfazerTroca($barata, 'Mudou de ideia');
    $igual = Vendas::trocar($item, ['codigo' => '090004', 'quantidade' => 1, 'data' => '2026-11-20']);

    expect((float) $igual->diferenca)->toBe(0.0)
        ->and(lancamentoDa($igual))->toBeNull()
        ->and(lancamentoDa($barata)->estornado_em)->not->toBeNull()
        ->and(collect(Conferencia::rodar())->where('gravidade', 'erro')->sum('total'))->toBe(0);
});

it('na venda no cartão a peça nova vale o preço do cartão', function () {
    $item = vendaDoAnelA('credito_vista');
    $troca = Vendas::trocar($item, ['codigo' => '090002', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']);

    expect($troca->tabela_preco)->toBe('cartao')
        ->and((int) round($troca->preco_novo * 100))->toBe(Precos::cartao(9000))
        ->and((int) round($troca->preco_devolvido * 100))->toBe(Precos::cartao(7000));
});

it('recusa o que não pode ser trocado', function () {
    $item = vendaDoAnelA();
    $semPeca = Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-15', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Peça antiga sem código', 'preco' => 5000]]])->itens()->firstOrFail();
    $troca = fn (array $extra = []) => Vendas::trocar($item, $extra + ['codigo' => '090002', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']);

    expect(fn () => $troca(['forma' => null]))->toThrow(Recusa::class, 'Pix ou dinheiro')
        ->and(fn () => $troca(['quantidade' => 2]))->toThrow(Recusa::class, 'só resta(m) 1')
        ->and(fn () => $troca(['codigo' => '090001']))->toThrow(Recusa::class, 'precisa ser outra')
        ->and(fn () => $troca(['codigo' => '099999']))->toThrow(Recusa::class, 'Não achei a peça')
        ->and(fn () => Vendas::trocar($semPeca, ['codigo' => '090002', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']))
        ->toThrow(Recusa::class, 'não tem peça ligada');

    $troca(['codigo' => '090003', 'forma' => 'dinheiro']);
    $outra = vendaDoAnelA();
    expect(fn () => Vendas::trocar($outra, ['codigo' => '090003', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']))
        ->toThrow(Recusa::class, 'não tem 1 unidade(s) no estoque');
});

it('trava em cascata: venda com troca não é apagada; diferença só sai com a troca; desfazer só com a devolvida no estoque', function () {
    $item = vendaDoAnelA();
    $troca = Vendas::trocar($item, ['codigo' => '090002', 'quantidade' => 1, 'data' => '2026-11-20', 'forma' => 'pix']);

    expect(fn () => Vendas::cancelar(Venda::find($item->venda_id), 'Errada'))->toThrow(Recusa::class, 'Desfaça a troca antes')
        ->and(fn () => Lancamentos::estornar(lancamentoDa($troca), 'Errado'))->toThrow(Recusa::class, 'desfaça a troca na venda');

    // As duas unidades do anel A saem (a devolvida inclusive): não dá para desfazer.
    $outra = Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-20', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => anel('A'), 'quantidade' => 2]]]);
    expect(fn () => Vendas::desfazerTroca($troca, 'Lançada errada'))->toThrow(Recusa::class, 'já saiu do estoque');

    Vendas::cancelar($outra, 'Teste');
    Vendas::desfazerTroca($troca, 'Lançada errada');

    expect(Estoque::saldo(anel('A')))->toBe(1)
        ->and(Estoque::saldo(anel('B')))->toBe(2)
        ->and(lancamentoDa($troca)->estornado_em)->not->toBeNull()
        ->and(AuditLog::where('action', 'TROCA_CLIENTE_DESFEITA')->where('target_id', $troca->id)->exists())->toBeTrue();

    Vendas::cancelar(Venda::find($item->venda_id), 'Lançada errada');
    expect(Estoque::saldo(anel('A')))->toBe(2);
});

it('o banco guarda as regras da troca com a cliente', function () {
    $item = vendaDoAnelA();
    $troca = Vendas::trocar($item, ['codigo' => '090004', 'quantidade' => 1, 'data' => '2026-11-20']);
    $outroItem = vendaDoAnelA();
    $base = ['id' => (string) Str::uuid(), 'venda_id' => $item->venda_id, 'venda_item_id' => $item->id, 'produto_devolvido_id' => anel('A'),
        'produto_novo_id' => anel('B'), 'quantidade' => 1, 'preco_devolvido' => 70, 'preco_novo' => 90, 'tabela_preco' => 'pix',
        'diferenca' => 20, 'data' => '2026-11-20', 'created_at' => now(), 'updated_at' => now()];
    $grava = fn (array $muda) => DB::table('trocas_cliente')->insert($muda + $base);

    expect(fn () => $grava(['venda_item_id' => $outroItem->id]))->toThrow(QueryException::class, 'precisa ser desta venda')
        ->and(fn () => $grava(['diferenca' => 5]))->toThrow(QueryException::class, 'quantidade vezes')
        ->and(fn () => $grava(['produto_novo_id' => anel('A')]))->toThrow(QueryException::class, 'é outra, não a mesma')
        ->and(fn () => $grava(['tabela_preco' => 'outra']))->toThrow(QueryException::class, 'pix ou cartao')
        ->and(fn () => DB::table('trocas_cliente')->where('id', $troca->id)->update(['quantidade' => 2]))
        ->toThrow(QueryException::class, 'A troca não muda')
        ->and(fn () => DB::table('trocas_cliente')->where('id', $troca->id)->delete())->toThrow(QueryException::class, 'Ninguém é apagado')
        ->and(fn () => DB::table('vendas')->where('id', $item->venda_id)->update(['cancelada_em' => now(), 'motivo_cancelamento' => 'x']))
        ->toThrow(QueryException::class, 'troca ativa');
});

it('pela tela: troca a peça, mostra na venda e desfaz', function () {
    $this->actingAs(Pessoas::dono());
    $item = vendaDoAnelA();

    $this->get(route('vendas.show', $item->venda_id))->assertOk()->assertSee('Trocar esta peça');

    $this->post(route('vendas.trocas.store', $item), ['codigo' => '090002', 'quantidade' => '1', 'data' => '2026-11-20', 'forma' => 'pix', 'conta_id' => ''])
        ->assertRedirect(route('vendas.show', $item->venda_id))->assertSessionHasNoErrors();

    $troca = TrocaCliente::query()->firstOrFail();
    expect($troca->criado_por)->not->toBeNull();

    $this->get(route('vendas.show', $item->venda_id))->assertOk()->assertSee('Trocas com a cliente')
        ->assertSee('levou 090002 · ANEL B TESTE')->assertSee('A cliente pagou R$ 20,00 de diferença.');

    $this->post(route('vendas.trocas.desfazer', $troca), ['motivo' => 'Lançada errada'])
        ->assertRedirect(route('vendas.show', $item->venda_id))->assertSessionHasNoErrors();

    expect(Estoque::saldo(anel('B')))->toBe(2);
});
