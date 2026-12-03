<?php

use App\Services\Loja\Lancamentos;
use App\Services\Loja\Notas;
use App\Services\Loja\Vendas;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Filtros em chips com contagem e selos de prazo em dias (como no protótipo), 30/11/2026.
| As datas são relativas a hoje para o teste não depender do dia em que roda.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    $d = fn (int $dias) => CarbonImmutable::parse(Dinheiro::hoje())->addDays($dias)->toDateString();
    // atrasada há 5 dias · em dia (vence em 3 dias) · quitada (Pix pago)
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => $d(-35), 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => $d(-5), 'itens' => [['descricao' => 'Peça A', 'preco' => 10000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => $d(-1), 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => $d(3), 'itens' => [['descricao' => 'Peça B', 'preco' => 20000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo C', 'data' => $d(-1), 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Peça C', 'preco' => 5000]]]);
    $this->actingAs(Pessoas::dono());
});

it('Vendas: chips com contagem por situação e o prazo da próxima parcela', function () {
    $this->get('/vendas')->assertOk()
        ->assertSeeInOrder(['Todas', '(3)', 'Em dia', '(1)', 'Atrasadas', '(1)', 'Quitadas', '(1)', 'Sem peça', '(3)'])
        ->assertSee('Atrasada há 5 dias')->assertSee('Em 3 dias');
    $this->get('/vendas?ver=atrasada')->assertOk()->assertSee('Cliente Exemplo A')->assertDontSee('Cliente Exemplo B');
});

it('Receber: chips Atrasadas, Próximos 7 dias e Mais adiante, com o selo de dias', function () {
    $this->get('/receber')->assertOk()->assertSeeInOrder(['Atrasadas', '(1)', 'Próximos 7 dias', '(1)', 'Mais adiante', '(2)'])
        ->assertSee('Atrasada há 5 dias');
    $this->get('/receber?ver=semana')->assertOk()->assertSee('Em 3 dias')->assertDontSee('Atrasada há 5 dias');
});

it('Caixa e Estoque: chips com contagem (a pagar, tipos de peça)', function () {
    Lancamentos::lancar(['data' => CarbonImmutable::parse(Dinheiro::hoje())->subDays(2)->toDateString(), 'descricao' => 'Frete',
        'categoria_id' => Loja::categoria('Frete'), 'valor' => 1500, 'situacao' => 'a_pagar']);
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'FT1', 'emissao' => '2026-11-01', 'valor' => 7000, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000001', 'descricao' => 'BRINCO X', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 3500],
            ['codigo' => '000002', 'descricao' => 'COLAR X', 'tipo' => 'colares', 'quantidade' => 1, 'custo' => 3500]]]);

    $this->get('/caixa?ver=a_pagar')->assertOk()->assertSeeInOrder(['A pagar', '(1)'])->assertSee('Vencida há 2 dias');
    $this->get('/estoque')->assertOk()->assertSeeInOrder(['Disponíveis', '(2)'])->assertSeeInOrder(['Brincos', '(1)', 'Colares', '(1)']);
    $this->get('/estoque?tipo=colares')->assertOk()->assertSee('COLAR X')->assertDontSee('BRINCO X');
});

it('Vendas: a busca trata % e _ como letras, não como curinga', function () {
    $this->get('/vendas?q=%25')->assertOk()->assertDontSee('Cliente Exemplo A')->assertDontSee('Cliente Exemplo B');
    $this->get('/vendas?q=_')->assertOk()->assertDontSee('Cliente Exemplo A');
    $this->get('/vendas?q=Exemplo A')->assertOk()->assertSee('Cliente Exemplo A')->assertDontSee('Cliente Exemplo B');
});
