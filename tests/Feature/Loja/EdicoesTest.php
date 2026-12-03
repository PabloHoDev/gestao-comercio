<?php

use App\Models\Loja\Cliente;
use App\Models\Loja\Produto;
use App\Services\Loja\Estoque;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Vendas;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Editar a peça (descrição, tipo, referência do site, preço manual) e corrigir o nome da cliente (30/11/2026).
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'ED1', 'emissao' => '2026-11-01', 'valor' => 3500, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000001', 'descricao' => 'BRINCO ERRADO', 'tipo' => 'colares', 'quantidade' => 2, 'custo' => 3500]]]);
    $this->peca = Produto::query()->where('codigo', '000001')->firstOrFail();
    $this->actingAs(Pessoas::dono());
});

it('edita a peça: descrição, tipo, referência e preço manual (vazio volta ao sugerido); o código não muda', function () {
    $this->put("/estoque/pecas/{$this->peca->id}", ['descricao' => 'Brinco ponto de luz', 'tipo' => 'brincos', 'ref_site' => 'lu-012',
        'preco_pix' => '99,90', 'observacao' => 'Vitrine'])->assertSessionHas('status', 'Peça 000001 atualizada.');
    $p = $this->peca->refresh();
    expect($p->descricao)->toBe('Brinco ponto de luz')->and($p->tipo)->toBe('brincos')->and($p->ref_site)->toBe('LU-012')
        ->and((float) $p->preco_pix_manual)->toBe(99.9)->and($p->codigo)->toBe('000001')
        ->and(Precos::daPeca(Estoque::pecas([$p->id])->first(), 3500, '2026-11-30')['pix'])->toBe(9990);

    $this->put("/estoque/pecas/{$p->id}", ['descricao' => 'Brinco ponto de luz', 'tipo' => 'brincos', 'preco_pix' => '']);
    expect($p->refresh()->preco_pix_manual)->toBeNull()->and($p->ref_site)->toBeNull();
    expect(DB::table('audit_logs')->where('action', 'PRODUTO_ALTERADO')->count())->toBe(2);
});

it('recusa referência repetida ou fora do formato e preço inválido', function () {
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'ED2', 'emissao' => '2026-11-01', 'valor' => 3500, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000002', 'descricao' => 'OUTRA', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 3500]]]);
    DB::table('produtos')->where('codigo', '000002')->update(['ref_site' => 'LU-050']);
    $base = ['descricao' => 'X', 'tipo' => 'brincos'];

    $this->put("/estoque/pecas/{$this->peca->id}", $base + ['ref_site' => 'LU-050'])->assertSessionHasErrors('geral');
    $this->put("/estoque/pecas/{$this->peca->id}", $base + ['ref_site' => '12'])->assertSessionHasErrors('geral');
    $this->put("/estoque/pecas/{$this->peca->id}", $base + ['preco_pix' => 'abc'])->assertSessionHasErrors('preco_pix');
    expect($this->peca->refresh()->descricao)->toBe('BRINCO ERRADO');
    $this->get('/estoque')->assertOk()->assertSee('✎ Editar peça')->assertSee('Salvar peça');
});

it('corrige o nome da cliente na ficha; não deixa repetir o nome de outra cliente', function () {
    Vendas::registrar(['cliente' => 'Cliente Exemplo Errado', 'data' => '2026-11-10', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Peça', 'preco' => 5000]]]);
    Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-10', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Peça', 'preco' => 5000]]]);
    $c = Cliente::query()->where('nome', 'Cliente Exemplo Errado')->firstOrFail();

    $this->put("/clientes/{$c->id}", ['nome' => '  Cliente   Exemplo Certo '])->assertSessionHas('status', 'Ficha salva.');
    expect($c->refresh()->nome)->toBe('Cliente Exemplo Certo');
    $this->get('/vendas')->assertSee('V001 · Cliente Exemplo Certo');

    $this->put("/clientes/{$c->id}", ['nome' => 'Cliente Exemplo B'])->assertSessionHasErrors('geral');
    $this->put("/clientes/{$c->id}", ['nome' => ''])->assertSessionHasErrors('nome');
    expect($c->refresh()->nome)->toBe('Cliente Exemplo Certo');
});
