<?php

use App\Models\AuditLog;
use App\Models\Loja\NotaFiscal;
use App\Services\Loja\Caixa;
use App\Services\Loja\Conferencia;
use App\Services\Loja\Estoque;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Peça avulsa (E2): entrada de peça sem nota fiscal, como nota interna AV-001… numerada pelo sistema, com o mesmo
| estoque, custo, caixa e "Apagar" da nota fiscal. Serviço, regras do banco (triggers) e tela.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'UTC'));
});

/** @param  array<string, mixed>  $extra */
function avulsa(array $extra = []): NotaFiscal
{
    return Notas::lancarAvulsa($extra + ['emissao' => '2026-11-20', 'paga_por' => 'dono',
        'itens' => [['codigo' => '070001', 'descricao' => 'ANEL AVULSO TESTE', 'tipo' => 'aneis', 'quantidade' => 2, 'custo' => 2500]]]);
}

it('lança a peça avulsa como AV-001, com fornecedor "Compra avulsa", valor da soma das peças e estoque', function () {
    $nota = avulsa();
    $peca = DB::table('produtos')->where('codigo', '070001')->value('id');

    expect($nota->numero)->toBe('AV-001')
        ->and($nota->avulsa)->toBeTrue()
        ->and($nota->rotulo())->toBe('Peça avulsa AV-001')
        ->and($nota->fornecedor->nome)->toBe(Notas::FORNECEDOR_AVULSO)
        ->and((float) $nota->valor)->toBe(50.0)
        ->and(Estoque::saldo($peca))->toBe(2)
        ->and(Estoque::pecas([$peca])[$peca]->custo)->toBe(2500)
        ->and(AuditLog::where('action', 'NOTA_LANCADA')->where('target_id', $nota->id)->first()->details)->toBe(['avulsa' => 1]);
});

it('numera em sequência para a loja inteira, sem reaproveitar o número de avulsa apagada', function () {
    $primeira = avulsa();
    Notas::cancelar($primeira, 'Lançada errada');
    $segunda = avulsa(['fornecedor' => 'Feira de Exemplo', 'itens' => [['codigo' => '070002', 'descricao' => 'BRINCO AVULSO',
        'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 1000, 'desconto' => 200]]]);

    expect($segunda->numero)->toBe('AV-002')
        ->and($segunda->fornecedor->nome)->toBe('Feira de Exemplo')
        ->and((float) $segunda->valor)->toBe(8.0)
        ->and(Notas::proximoAvulso())->toBe('AV-003');

    DB::table('notas_fiscais')->where('id', $segunda->id)->update(['numero' => 'AV-999']);
})->throws(QueryException::class, 'O número da peça avulsa não muda');

it('paga pela loja sai do caixa; apagar tira do estoque e do caixa', function () {
    $nota = avulsa(['paga_por' => 'loja']);
    $peca = DB::table('produtos')->where('codigo', '070001')->value('id');
    $lancamento = DB::table('lancamentos_caixa')->where('nota_fiscal_id', $nota->id)->first();

    expect($lancamento->descricao)->toBe('Peça avulsa AV-001 · Compra avulsa')
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(-5000);

    Notas::cancelar($nota, 'Lançada errada');

    expect(Estoque::saldo($peca))->toBe(0)
        ->and(Caixa::saldos()->firstWhere('nome', 'Conta da loja')->saldo)->toBe(0);
});

it('recusa avulsa sem peça e nota fiscal com número AV-', function () {
    expect(fn () => avulsa(['itens' => [['codigo' => '']]]))->toThrow(Recusa::class, 'pelo menos uma peça')
        ->and(fn () => Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'av-010', 'emissao' => '2026-11-20',
            'valor' => 100, 'paga_por' => 'dono', 'itens' => [['codigo' => '070003', 'descricao' => 'X', 'tipo' => 'aneis', 'quantidade' => 1, 'custo' => 100]]]))
        ->toThrow(Recusa::class, 'só da peça avulsa');
});

it('o banco guarda as regras da avulsa: formato do número, sem repetir e sem trocar de tipo', function () {
    $fornecedor = Loja::fornecedor();

    expect(fn () => Loja::nota($fornecedor, ['numero' => 'X-1', 'avulsa' => true]))->toThrow(QueryException::class, 'AV- seguido de algarismos')
        ->and(fn () => Loja::nota($fornecedor, ['numero' => 'AV-001']))->toThrow(QueryException::class, 'só da peça avulsa');

    $nota = Loja::nota($fornecedor, ['numero' => 'AV-001', 'avulsa' => true]);
    $outro = Loja::fornecedor(['nome' => 'Outro Fornecedor Teste']);

    expect(fn () => Loja::nota($outro, ['numero' => 'AV-001', 'avulsa' => true]))->toThrow(QueryException::class, 'já foi usado')
        ->and(fn () => DB::table('notas_fiscais')->where('id', $nota)->update(['avulsa' => false]))
        ->toThrow(QueryException::class, 'não troca entre fiscal e avulsa')
        ->and(fn () => Loja::nota($fornecedor, ['numero' => '555', 'cancelada_em' => now(), 'motivo_cancelamento' => 'x']))
        ->toThrow(QueryException::class, 'nasce sem estorno');
});

it('pela tela: lança a peça avulsa, aparece na lista e a conferência fecha', function () {
    $this->actingAs(Pessoas::dono());

    $this->get(route('estoque.avulsa.create'))->assertOk()->assertSee('Peça avulsa')->assertSee('AV-001')->assertDontSee('Número da nota');

    $this->post(route('estoque.avulsa.store'), ['fornecedor' => '', 'emissao' => '2026-11-20', 'paga_por' => 'dono',
        'itens' => [
            ['codigo' => '070010', 'descricao' => 'COLAR AVULSO TESTE', 'tipo' => 'colares', 'quantidade' => '3', 'custo' => '12,50', 'desconto' => ''],
            ['codigo' => '', 'descricao' => '', 'tipo' => '', 'quantidade' => '1', 'custo' => '', 'desconto' => ''],
        ]])->assertRedirect(route('estoque.notas'))->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, 'AV-001'));

    $nota = NotaFiscal::query()->where('numero', 'AV-001')->firstOrFail();

    expect((float) $nota->valor)->toBe(37.5)
        ->and($nota->criado_por)->not->toBeNull()
        ->and(collect(Conferencia::rodar())->sum('total'))->toBe(0);

    $this->get(route('estoque.notas'))->assertOk()->assertSee('Peça avulsa AV-001 · Compra avulsa')->assertSee('+ Peça avulsa');
});

it('pela tela: peça sem custo volta ao formulário', function () {
    $this->actingAs(Pessoas::dono());

    $this->from(route('estoque.avulsa.create'))->post(route('estoque.avulsa.store'), ['emissao' => '2026-11-20', 'paga_por' => 'dono',
        'itens' => [['codigo' => '070011', 'descricao' => 'X', 'tipo' => 'aneis', 'quantidade' => '1', 'custo' => '']]])
        ->assertRedirect(route('estoque.avulsa.create'))->assertSessionHasErrors('geral');

    expect(NotaFiscal::query()->count())->toBe(0);
});
