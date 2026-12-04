<?php

use App\Models\AuditLog;
use App\Models\Loja\NotaFiscal;
use App\Models\Loja\TrocaFornecedor;
use App\Models\Loja\Venda;
use App\Services\Loja\Caixa;
use App\Services\Loja\Conferencia;
use App\Services\Loja\Estoque;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use App\Services\Loja\Vendas;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Troca com o fornecedor (E3): a peça da nota volta e outra entra no lugar, ligada à mesma nota, com o custo da que
| voltou e sem mexer no caixa. Desfazer só com a peça nova no estoque; nota com troca ativa não é apagada.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'UTC'));
});

/** Nota paga pela loja com 2 unidades da peça 080001 (custo R$ 30,00 e R$ 2,00 de desconto na linha: líquido R$ 29,00). */
function notaParaTroca(): NotaFiscal
{
    return Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => '7001', 'emissao' => '2026-11-10', 'valor' => 6800,
        'paga_por' => 'loja', 'itens' => [
            ['codigo' => '080001', 'descricao' => 'BRINCO COM DEFEITO TESTE', 'tipo' => 'brincos', 'quantidade' => 2, 'custo' => 3000, 'desconto' => 200],
            ['codigo' => '080002', 'descricao' => 'COLAR TESTE', 'tipo' => 'colares', 'quantidade' => 1, 'custo' => 1000],
        ]]);
}

function pecaPorCodigo(string $codigo): string
{
    return DB::table('produtos')->where('codigo', $codigo)->value('id');
}

/** @param  array<string, mixed>  $extra */
function trocar(NotaFiscal $nota, array $extra = []): TrocaFornecedor
{
    return Notas::trocar($nota, $extra + ['produto_saiu_id' => pecaPorCodigo('080001'), 'quantidade' => 1, 'codigo' => '080009',
        'descricao' => 'BRINCO NOVO TESTE', 'tipo' => 'brincos', 'data' => '2026-11-20']);
}

it('a peça volta, a nova entra com o custo da que voltou, e o caixa não muda', function () {
    $nota = notaParaTroca();
    $caixa = Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo;
    $troca = trocar($nota);
    $pecas = Estoque::pecas([pecaPorCodigo('080001'), pecaPorCodigo('080009')]);

    expect($pecas[pecaPorCodigo('080001')]->saldo)->toBe(1)
        ->and($pecas[pecaPorCodigo('080009')]->saldo)->toBe(1)
        ->and($pecas[pecaPorCodigo('080009')]->custo)->toBe(2900)
        ->and((float) $troca->custo_unitario)->toBe(29.0)
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe($caixa)
        ->and(AuditLog::where('action', 'TROCA_FORNECEDOR_LANCADA')->where('target_id', $troca->id)->first()->details)
        ->toMatchArray(['nota_fiscal_id' => $nota->id, 'quantidade' => 1])
        ->and(collect(Conferencia::rodar())->where('gravidade', 'erro')->sum('total'))->toBe(0);
});

it('troca para uma peça que já existe soma no estoque dela', function () {
    $nota = notaParaTroca();
    trocar($nota, ['codigo' => '080002', 'descricao' => null, 'tipo' => null]);

    expect(Estoque::saldo(pecaPorCodigo('080002')))->toBe(2)
        ->and(Estoque::saldo(pecaPorCodigo('080001')))->toBe(1);
});

it('recusa o que não pode ser trocado', function () {
    $nota = notaParaTroca();
    $outra = Notas::lancar(['fornecedor' => 'Outro Fornecedor Teste', 'numero' => '9', 'emissao' => '2026-11-10', 'valor' => 1000,
        'paga_por' => 'dono', 'itens' => [['codigo' => '080050', 'descricao' => 'ANEL TESTE', 'tipo' => 'aneis', 'quantidade' => 1, 'custo' => 1000]]]);

    expect(fn () => trocar($nota, ['quantidade' => 3]))->toThrow(Recusa::class, 'só tem 2 unidade(s) para trocar')
        ->and(fn () => trocar($nota, ['produto_saiu_id' => pecaPorCodigo('080050')]))->toThrow(Recusa::class, 'Escolha uma peça desta nota')
        ->and(fn () => trocar($nota, ['codigo' => '080001']))->toThrow(Recusa::class, 'precisa ser outra')
        ->and(fn () => trocar($nota, ['codigo' => '080010', 'descricao' => '']))->toThrow(Recusa::class, 'informe a descrição e o tipo');

    trocar($nota);
    expect(fn () => trocar($nota, ['quantidade' => 2, 'codigo' => '080011']))->toThrow(Recusa::class, 'só tem 1 unidade(s) para trocar');

    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-20', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => pecaPorCodigo('080001')]]]);
    expect(fn () => trocar($nota, ['codigo' => '080012']))->toThrow(Recusa::class, 'não tem 1 unidade(s) no estoque')
        ->and(fn () => trocar($outra, ['produto_saiu_id' => pecaPorCodigo('080050'), 'codigo' => '080050']))->toThrow(Recusa::class, 'precisa ser outra');
});

it('trava em cascata: nota com troca não é apagada; desfazer só com a peça nova no estoque', function () {
    $nota = notaParaTroca();
    $troca = trocar($nota);

    expect(fn () => Notas::cancelar($nota, 'Errada'))->toThrow(Recusa::class, 'Desfaça a troca antes');

    $venda = Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-20', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => pecaPorCodigo('080009')]]]);
    expect(fn () => Notas::desfazerTroca($troca, 'Lançada errada'))->toThrow(Recusa::class, 'já saiu do estoque')
        ->and(fn () => Notas::desfazerTroca($troca, ' '))->toThrow(Recusa::class, 'Diga por que');

    Vendas::cancelar(Venda::find($venda->id), 'Teste');
    Notas::desfazerTroca($troca, 'Lançada errada');

    expect(Estoque::saldo(pecaPorCodigo('080001')))->toBe(2)
        ->and(Estoque::saldo(pecaPorCodigo('080009')))->toBe(0)
        ->and(AuditLog::where('action', 'TROCA_FORNECEDOR_DESFEITA')->where('target_id', $troca->id)->exists())->toBeTrue();

    Notas::cancelar(NotaFiscal::find($nota->id), 'Lançada errada');
    expect(Estoque::saldo(pecaPorCodigo('080001')))->toBe(0);
});

it('o banco guarda as regras da troca', function () {
    $nota = notaParaTroca();
    $troca = trocar($nota);
    $base = ['nota_fiscal_id' => $nota->id, 'produto_saiu_id' => pecaPorCodigo('080001'), 'produto_entrou_id' => pecaPorCodigo('080002'),
        'quantidade' => 1, 'custo_unitario' => 29, 'data' => '2026-11-20'];

    expect(fn () => Loja::grava('trocas_fornecedor', ['produto_saiu_id' => Loja::produto(['codigo' => '080099'])] + $base))
        ->toThrow(QueryException::class, 'precisa ser desta nota')
        ->and(fn () => Loja::grava('trocas_fornecedor', ['produto_entrou_id' => pecaPorCodigo('080001')] + $base))
        ->toThrow(QueryException::class, 'é outra, não a mesma')
        ->and(fn () => Loja::grava('trocas_fornecedor', ['quantidade' => 0] + $base))->toThrow(QueryException::class, 'maior que zero')
        ->and(fn () => DB::table('trocas_fornecedor')->where('id', $troca->id)->update(['quantidade' => 2]))
        ->toThrow(QueryException::class, 'A troca não muda')
        ->and(fn () => DB::table('trocas_fornecedor')->where('id', $troca->id)->delete())->toThrow(QueryException::class, 'Ninguém é apagado')
        ->and(fn () => DB::table('trocas_fornecedor')->where('id', $troca->id)->update(['estornado_em' => now()]))
        ->toThrow(QueryException::class, 'motivo do estorno')
        ->and(fn () => DB::table('notas_fiscais')->where('id', $nota->id)->update(['cancelada_em' => now(), 'motivo_cancelamento' => 'x']))
        ->toThrow(QueryException::class, 'troca ativa');
});

it('pela tela: lança a troca, mostra na nota e desfaz', function () {
    $this->actingAs(Pessoas::dono());
    $nota = notaParaTroca();

    $this->get(route('estoque.notas'))->assertOk()->assertSee('Trocar peça com o fornecedor');

    $this->post(route('estoque.trocas.store', $nota), ['produto_saiu_id' => pecaPorCodigo('080001'), 'quantidade' => '1',
        'codigo' => '080020', 'descricao' => 'BRINCO TROCADO TESTE', 'tipo' => 'brincos', 'data' => '2026-11-20', 'preco_pix' => ''])
        ->assertRedirect(route('estoque.notas'))->assertSessionHasNoErrors();

    $troca = TrocaFornecedor::query()->firstOrFail();
    expect($troca->criado_por)->not->toBeNull();
    $this->get(route('estoque.notas'))->assertOk()->assertSee('080001 voltou')->assertSee('080020 · BRINCO TROCADO TESTE entrou')
        ->assertSee('Desfazer troca');

    $this->from(route('estoque.notas'))->post(route('estoque.notas.apagar', $nota), ['motivo' => 'Errada'])
        ->assertSessionHasErrors('geral');

    $this->post(route('estoque.trocas.desfazer', $troca), ['motivo' => 'Lançada errada'])
        ->assertRedirect(route('estoque.notas'))->assertSessionHasNoErrors();

    expect(Estoque::saldo(pecaPorCodigo('080020')))->toBe(0)
        ->and(Estoque::saldo(pecaPorCodigo('080001')))->toBe(2);
});
