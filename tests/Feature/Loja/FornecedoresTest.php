<?php

use App\Models\Loja\Fornecedor;
use App\Services\Loja\Fornecedores;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Notas;
use App\Services\Loja\Recusa;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Fornecedores: cadastro (CNPJ, WhatsApp, e-mail, site/Instagram, cidade), o que falta preencher e o
| que a loja comprou (notas) e pagou no caixa a cada um. CNPJs fictícios, com dígitos válidos.
*/

uses(BancoDeTestes::class);

it('confere o CNPJ (dígitos verificadores) e formata', function () {
    expect(Fornecedores::cnpj('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(Fornecedores::cnpj('12.345.678/0001-95'))->toBe('12.345.678/0001-95')
        ->and(Fornecedores::cnpj('11.222.333/0001-82'))->toBeNull()
        ->and(Fornecedores::cnpj('11111111111111'))->toBeNull()
        ->and(Fornecedores::cnpj('123'))->toBeNull();
});

it('lista com o comprado nas notas, o pago no caixa e o que falta preencher', function () {
    Notas::lancar(['fornecedor' => 'Fornecedor Peças', 'numero' => 'F1', 'emissao' => '2026-11-09', 'valor' => 63200, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000001', 'descricao' => 'BRINCO F', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 63200]]]);
    Lancamentos::lancar(['data' => '2026-11-09', 'descricao' => 'Sacolas e caixetas', 'categoria_id' => Loja::categoria('Embalagens'), 'valor' => 11600,
        'situacao' => 'pago', 'conta_id' => Loja::conta(), 'fornecedor' => 'Fornecedor Embalagens']);

    $l = Fornecedores::lista()->keyBy(fn ($x) => $x->fornecedor->nome);

    expect($l['Fornecedor Peças']->comprado)->toBe(63200)->and($l['Fornecedor Peças']->notas)->toBe(1)
        ->and($l['Fornecedor Embalagens']->pago_caixa)->toBe(11600)->and($l['Fornecedor Embalagens']->comprado)->toBe(0)
        ->and($l['Fornecedor Embalagens']->faltando)->toBe(['CNPJ', 'WhatsApp', 'e-mail', 'site/Instagram', 'cidade']);
});

it('o dono completa a ficha: CNPJ e WhatsApp conferidos e formatados; nome único', function () {
    $f = Fornecedores::salvar(null, ['nome' => 'Fornecedor Embalagens', 'tipo' => 'embalagens']);
    $this->actingAs(Pessoas::dono());

    $this->put("/fornecedores/{$f->id}", ['nome' => 'Fornecedor Embalagens', 'tipo' => 'embalagens', 'cnpj' => '11222333000181',
        'whatsapp' => '11 99999 8888', 'email' => 'vendas@exemplo.com.br', 'site' => '@exemplo', 'cidade' => 'São Paulo/SP'])
        ->assertSessionHas('status', 'Dados do fornecedor salvos.');
    $f->refresh();
    expect($f->cnpj)->toBe('11.222.333/0001-81')->and($f->whatsapp)->toBe('(11) 9 9999-8888')->and(Fornecedores::faltando($f))->toBe([]);

    $this->put("/fornecedores/{$f->id}", ['nome' => 'Fornecedor Embalagens', 'tipo' => 'embalagens', 'cnpj' => '123'])->assertSessionHasErrors('geral');
    Fornecedores::salvar(null, ['nome' => 'Outro', 'tipo' => 'pecas']);
    $this->put("/fornecedores/{$f->id}", ['nome' => 'Outro', 'tipo' => 'embalagens'])->assertSessionHasErrors('nome');
    expect(fn () => Fornecedores::salvar(null, ['nome' => 'X', 'tipo' => 'pecas', 'whatsapp' => '12']))->toThrow(Recusa::class, 'WhatsApp');
});

it('abre a aba, o aviso de dados faltando leva à ficha, cadastra e a busca acha', function () {
    $f = Fornecedores::salvar(null, ['nome' => 'Fornecedor Embalagens', 'tipo' => 'embalagens']);
    $this->actingAs(Pessoas::dono());

    $this->get('/fornecedores')->assertOk()->assertSee('Quem fornece para a loja')->assertSee('1 fornecedor está com dados faltando')
        ->assertSee('href="'.route('fornecedores.show', $f).'"', false)->assertSee('Falta: CNPJ, WhatsApp, e-mail, site/Instagram, cidade');
    $this->get("/fornecedores/{$f->id}")->assertOk()->assertSee('Falta preencher:')->assertSee('Pagamentos no caixa');
    $this->get('/fornecedores/novo')->assertOk()->assertSee('Cadastrar fornecedor');
    $this->post('/fornecedores', ['nome' => 'Fornecedor Novo', 'tipo' => 'servicos', 'cidade' => 'São Paulo/SP'])->assertRedirect();
    expect(Fornecedor::query()->where('nome', 'Fornecedor Novo')->value('cidade'))->toBe('São Paulo/SP');
    $this->get('/busca?q=fornecedor novo')->assertOk()->assertSee(route('fornecedores.show', Fornecedor::query()->where('nome', 'Fornecedor Novo')->value('id')), false);
    expect(DB::table('audit_logs')->where('action', 'like', 'FORNECEDOR%')->count())->toBeGreaterThan(0);
});
