<?php

use App\Services\Loja\Notas;
use App\Services\Loja\Vendas;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Avisos levam aos itens (30/11/2026): "N vendas sem peça" mostra cada venda como link e abre a lista já filtrada;
| o aviso do crediário em Maquininhas abre as vendas no crediário do mês.
*/

uses(BancoDeTestes::class);

it('o aviso das vendas sem peça mostra cada venda e abre a lista filtrada', function () {
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'AV1', 'emissao' => '2026-11-01', 'valor' => 3500, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000001', 'descricao' => 'BRINCO AVISO', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 3500]]]);
    $peca = DB::table('produtos')->where('codigo', '000001')->value('id');
    $sem = Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-10', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Peça sem código', 'preco' => 5000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-11', 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => '2026-11-11', 'itens' => [['produto_id' => $peca, 'preco' => 10190]]]);
    $this->actingAs(Pessoas::dono());

    $this->get('/')->assertOk()->assertSee('1 venda está sem a peça informada')
        ->assertSee('href="'.route('vendas.show', $sem).'"', false)->assertSee('V001 · Cliente')
        ->assertSee('href="'.route('vendas.index', ['sem_peca' => 1]).'"', false);
    $this->get('/vendas?sem_peca=1')->assertOk()->assertSeeInOrder(['aria-current="true"', 'Sem peça', '(1)'], false)
        ->assertSee('V001 · Cliente Exemplo A')->assertDontSee('V002 · Cliente Exemplo B');
    $this->get('/vendas?forma=crediario&mes=2026-11')->assertOk()->assertSee('V002 · Cliente Exemplo B')->assertDontSee('V001 · Cliente Exemplo A');
    $this->get('/maquininhas?mes=2026-11')->assertOk()->assertSee(e(route('vendas.index', ['forma' => 'crediario', 'mes' => '2026-11'])), false);
});
