<?php

use App\Services\Loja\Lancamentos;
use App\Services\Loja\Metas;
use App\Services\Loja\Notas;
use App\Services\Loja\Painel;
use App\Services\Loja\Precos;
use App\Services\Loja\Vendas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Dashboards: Visão geral (mês a mês, patrimônio, semana, formas, tipos), Metas e lucro, gráfico do Caixa.
*/

uses(BancoDeTestes::class);

beforeEach(fn () => Precos::esquecer());

/** Peça de custo R$ 35 (Pix R$ 69,90) com N unidades, nota paga pelo dono. */
function estoqueDeTeste(string $codigo = '012345', int $qtd = 3): string
{
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'D'.$codigo, 'emissao' => '2026-09-01', 'valor' => 3500 * $qtd, 'paga_por' => 'dono',
        'itens' => [['codigo' => $codigo, 'descricao' => 'BRINCO TESTE', 'tipo' => 'brincos', 'quantidade' => $qtd, 'custo' => 3500]]]);

    return DB::table('produtos')->where('codigo', $codigo)->value('id');
}

function vendaEm(string $data, ?string $peca = null, int $preco = 10000, string $forma = 'pix', bool $pago = true): void
{
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => $data, 'forma' => $forma, 'pago_agora' => $pago,
        'itens' => [$peca ? ['produto_id' => $peca, 'preco' => $preco] : ['descricao' => 'Peça sem código', 'preco' => $preco]]]);
}

it('monta o mês a mês do 1º movimento até hoje', function () {
    vendaEm('2026-09-10');
    vendaEm('2026-11-05', preco: 20000, pago: false);

    $meses = Painel::meses('2026-11-29');

    expect($meses->pluck('mes')->all())->toBe(['2026-09', '2026-10', '2026-11'])
        ->and($meses[0]->vendido)->toBe(10000)->and($meses[0]->recebido)->toBe(10000)
        ->and($meses[1]->vendido)->toBe(0)
        ->and($meses[2]->vendido)->toBe(20000)->and($meses[2]->recebido)->toBe(0);
});

it('patrimônio = estoque pelo custo + a receber + dinheiro nas contas (sem a conta pessoal 🚩)', function () {
    $peca = estoqueDeTeste(qtd: 2);
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-10', 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => '2026-12-10', 'itens' => [['produto_id' => $peca, 'preco' => 10000]]]);
    Lancamentos::lancar(['data' => '2026-11-11', 'descricao' => 'Aporte', 'categoria_id' => Loja::categoria('Aporte'), 'valor' => 5000,
        'situacao' => 'pago', 'conta_id' => Loja::conta()]);
    Lancamentos::lancar(['data' => '2026-11-11', 'descricao' => 'Pessoal', 'categoria_id' => Loja::categoria('Aporte'), 'valor' => 99900,
        'situacao' => 'pago', 'conta_id' => Loja::conta('Conta pessoal')]);

    $p = Painel::patrimonio('2026-11-29');

    expect($p['estoque'])->toBe(3500)->and($p['pecas'])->toBe(1)->and($p['estoque_venda'])->toBe(6990)
        ->and($p['receber'])->toBe(10000)->and($p['caixa'])->toBe(5000)
        ->and($p['total'])->toBe(18500);
});

it('meta automática: média dos 3 meses anteriores com venda + 8%, para cima em R$ 50', function () {
    vendaEm('2026-08-10', preco: 30000);
    vendaEm('2026-09-10', preco: 40000);
    vendaEm('2026-10-10', preco: 50000);

    $meta = Metas::doMes('2026-11', Painel::meses('2026-11-29'), '2026-11-29');

    expect($meta->automatica)->toBe(45000) // média 400 × 1,08 = 432 → 450
        ->and($meta->meta)->toBe(45000)
        ->and($meta->definida)->toBeNull()
        ->and($meta->situacao)->toBe('Faltam R$ 450,00');
});

it('o dono define a meta do mês, inclusive de dezembro, e volta ao automático', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 15:00', 'America/Sao_Paulo'));
    vendaEm('2026-11-10', preco: 30000);
    $this->actingAs(Pessoas::dono());

    $this->post('/metas', ['mes' => '2026-12', 'valor' => '2.000,00', 'motivo' => 'Campanha de Natal'])->assertSessionHas('status');
    $meses = Painel::meses('2026-11-29');
    expect(Metas::doMes('2026-12', $meses, '2026-11-29')->meta)->toBe(200000);

    $this->post('/metas/automatica', ['mes' => '2026-12']);
    expect(Metas::doMes('2026-12', $meses, '2026-11-29')->meta)->toBe(35000); // 300 × 1,1 = 330 → R$ 350
});

it('mês que já passou não muda a meta: nem nova, nem volta ao automático', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'America/Sao_Paulo'));
    vendaEm('2026-10-10', preco: 30000);
    Metas::definir('2026-11', 100000, null); // a meta que novembro teve
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00', 'America/Sao_Paulo'));
    $this->actingAs(Pessoas::dono());

    $this->post('/metas', ['mes' => '2026-11', 'valor' => '9.000,00'])->assertSessionHasErrors('geral');
    $this->post('/metas/automatica', ['mes' => '2026-11'])->assertSessionHasErrors('geral');

    $nov = DB::table('metas_mensais')->where('mes', '2026-11-01')->first();
    expect((float) $nov->valor)->toBe(1000.0)->and((bool) $nov->ativa)->toBeTrue();
});

it('lucro: custo real com peça; margem média sem peça (aproximado)', function () {
    $peca = estoqueDeTeste(qtd: 2);
    vendaEm('2026-11-10', $peca, 10000);

    $l = Metas::lucro('2026-11');
    expect($l['lucro'])->toBe(4900)->and($l['aproximado'])->toBeFalse(); // 100 × 0,84 − 35

    vendaEm('2026-11-11', preco: 10000);
    expect(Metas::lucro('2026-11')['aproximado'])->toBeTrue();
});

it('formas de pagamento do mês, vendido e recebido', function () {
    vendaEm('2026-11-10', preco: 10000);
    vendaEm('2026-11-12', preco: 5000, forma: 'dinheiro');

    expect(Painel::formas('2026-11')->pluck('valor', 'nome')->all())->toBe(['Pix' => 10000, 'Dinheiro' => 5000])
        ->and(Painel::formas('2026-11', 'recebido')->sum('valor'))->toBe(15000);
});

it('abre a Visão geral, Metas e lucro e o Caixa com os gráficos', function () {
    $peca = estoqueDeTeste();
    vendaEm('2026-10-10', $peca, 8990);
    $this->actingAs(Pessoas::dono());

    $this->get('/')->assertOk()->assertSee('Como está a loja')->assertSee('Vendido e recebido, mês a mês')
        ->assertSee('<svg viewBox="0 0 640 230"', false)->assertSee('Do que é feito o patrimônio')->assertSee('O que mais vende');
    $this->get('/?mes=2026-10&formas=recebido')->assertOk()->assertSee('O que entrou em outubro de 2026');
    $this->get('/metas')->assertOk()->assertSee('Meta e vendido, mês a mês')->assertSee('Premissas');
    $this->get('/caixa')->assertOk()->assertSee('Entrou e saiu, mês a mês')->assertSee('Investimento do dono');
});
