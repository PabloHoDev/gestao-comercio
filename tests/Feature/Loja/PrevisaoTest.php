<?php

use App\Services\Loja\Painel;
use App\Services\Loja\Vendas;
use Carbon\CarbonImmutable;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Previsão de recebimentos (30/11/2026): parcelas já vendidas por mês de vencimento (dezembro, janeiro…), atraso à
| parte; meses futuros no seletor da Visão geral; Receber filtra por mês e por atraso.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 15:00', 'UTC')); // o cenário é de 30/11/2026
    // crediário 3x de R$ 100 (1ª paga) + crediário 2x de R$ 50 com a 1ª vencida + cartão 2x (repasse em 13/11, não lançado)
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-20', 'forma' => 'crediario', 'parcelas' => 3,
        'primeiro_vencimento' => '2026-11-20', 'pago_agora' => true, 'itens' => [['descricao' => 'Peça A', 'preco' => 30000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-10', 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => '2026-11-10', 'itens' => [['descricao' => 'Peça B', 'preco' => 10000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo C', 'data' => '2026-11-12', 'forma' => 'credito_parcelado', 'parcelas' => 2,
        'itens' => [['descricao' => 'Peça C', 'preco' => 33280]]]);
});

it('soma o que vence em cada mês a partir de hoje e separa o atraso', function () {
    $p = Painel::previsao('2026-11-30');

    expect($p->atraso->valor)->toBe(5000 + 33280)->and($p->atraso->n)->toBe(2)
        ->and($p->meses->pluck('valor', 'mes')->all())->toBe(['2026-12' => 15000, '2027-01' => 10000])
        ->and($p->meses->firstWhere('mes', '2026-12')->n)->toBe(2);
});

it('dezembro aparece no seletor como previsão, com quem vai pagar; Receber filtra pelo mês e pelo atraso', function () {
    $this->actingAs(Pessoas::dono());

    $this->get('/')->assertOk()->assertSee('A receber nos próximos meses')->assertSee('Dezembro de 2026 (previsão)', false)
        ->assertSee(e(route('receber.index', ['mes' => '2026-12'])), false)->assertSee(e(route('receber.index', ['ver' => 'atrasadas'])), false);
    $this->get('/?mes=2026-12')->assertOk()->assertSee('Previsto para entrar')->assertSee('O que deve entrar em dezembro de 2026')
        ->assertSee('Cliente Exemplo A')->assertSee('R$ 150,00');
    $this->get('/receber?mes=2027-01')->assertOk()->assertSee('que vencem em janeiro de 2027')->assertSee('Cliente Exemplo A')
        ->assertDontSee('Cliente Exemplo C');
    $this->get('/receber?ver=atrasadas')->assertOk()->assertSeeInOrder(['aria-current="true"', 'Atrasadas', '(2)'], false)->assertSee('V002 · parcela 1/2')
        ->assertDontSee('V001 · parcela 2/3'); // a cliente A aparece só em "Últimos pagamentos"
});
