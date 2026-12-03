<?php

use App\Services\Loja\Estoque;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recebiveis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Telas da loja pelo navegador: abrir, lançar e "Apagar" (cancelar/estornar com motivo).
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    $this->actingAs(Pessoas::dono());
});

function pecaNaLoja(string $codigo = '012345'): string
{
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'N'.$codigo, 'emissao' => '2026-11-01', 'valor' => 3500, 'paga_por' => 'dono',
        'itens' => [['codigo' => $codigo, 'descricao' => 'BRINCO TESTE', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 3500]]]);

    return DB::table('produtos')->where('codigo', $codigo)->value('id');
}

it('quem não entrou vai para a tela de entrada', function (string $url) {
    auth()->logout();
    $this->get($url)->assertRedirect(route('entrar.form'));
})->with(['/', '/vendas', '/vendas/nova', '/receber', '/estoque', '/estoque/notas', '/estoque/notas/nova', '/caixa', '/caixa/novo']);

it('abre todas as telas', function (string $url, string $texto) {
    pecaNaLoja();
    $this->get($url)->assertOk()->assertSee($texto);
})->with([
    'início' => ['/', '+ Nova venda'],
    'vendas' => ['/vendas', 'Nenhuma venda aqui ainda'],
    'nova venda' => ['/vendas/nova', 'Registrar venda'],
    'receber' => ['/receber', 'Nada a receber'],
    'estoque' => ['/estoque', 'BRINCO TESTE'],
    'notas' => ['/estoque/notas', 'Nota N012345'],
    'nova nota' => ['/estoque/notas/nova', 'Lançar nota'],
    'caixa' => ['/caixa', 'Saldo das contas hoje'],
    'novo lançamento' => ['/caixa/novo', 'Registrar lançamento'],
]);

it('registra a venda pelo formulário e abre a ficha', function () {
    $peca = pecaNaLoja();

    $resposta = $this->post('/vendas', [
        'cliente' => 'Cliente Exemplo A', 'data' => '2026-11-29', 'forma' => 'pix', 'pago_agora' => '1',
        'itens' => [['produto_id' => $peca, 'quantidade' => 1, 'preco' => '89,90']],
    ]);

    $venda = DB::table('vendas')->first();
    $resposta->assertRedirect(route('vendas.show', $venda->id))->assertSessionHas('status', 'Venda registrada.');
    expect(Estoque::saldo($peca))->toBe(0);

    $this->get(route('vendas.show', $venda->id))->assertOk()->assertSee('Cliente : Cliente Exemplo A')->assertSee('Quitada');
});

it('recusa a venda sem peça disponível e volta com a mensagem', function () {
    $peca = pecaNaLoja();
    Notas::ajustar(['produto_id' => $peca, 'quantidade' => 1, 'motivo' => 'perda', 'data' => '2026-11-29']);

    $this->from('/vendas/nova')->post('/vendas', ['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-29', 'forma' => 'pix',
        'itens' => [['produto_id' => $peca]]])
        ->assertRedirect('/vendas/nova')->assertSessionHasErrors('geral');
    expect(DB::table('vendas')->count())->toBe(0);
});

it('o dono dá baixa na parcela atrasada e apaga a venda errada', function () {
    $this->post('/vendas', ['cliente' => 'Cliente Exemplo B', 'data' => '2026-10-01', 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => '2026-10-01', 'itens' => [['produto_id' => '', 'descricao' => 'Peça antiga', 'preco' => '110,00']]]);
    $venda = DB::table('vendas')->first();
    $parcela = DB::table('parcelas')->where('venda_id', $venda->id)->where('numero', 1)->first();

    $this->get('/receber')->assertOk()->assertSee('Atrasadas')->assertSee('Cliente Exemplo B');

    $this->post(route('receber.baixa', $parcela->id), ['data' => '2026-11-29', 'valor' => '55,00', 'forma' => 'pix'])
        ->assertSessionHas('status');
    expect(Recebiveis::vendas([$venda->id])->first()->recebido)->toBe(5500);

    $this->post(route('vendas.apagar', $venda->id), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('vendas.apagar', $venda->id), ['motivo' => 'Lancei duas vezes'])->assertRedirect(route('vendas.index'));

    expect(DB::table('vendas')->value('cancelada_em'))->not->toBeNull()
        ->and(DB::table('recebimentos')->value('estornado_em'))->not->toBeNull();
    $this->get('/vendas')->assertDontSee('Cliente Exemplo B');
});

it('lança a nota fiscal com peça nova e apaga', function () {
    $this->post('/estoque/notas', [
        'fornecedor' => 'Fornecedor Novo', 'numero' => '555', 'emissao' => '2026-11-29', 'valor' => '79,00', 'paga_por' => 'loja',
        'conta_id' => Loja::conta(),
        'itens' => [['codigo' => '030001', 'descricao' => 'ANEL TESTE', 'tipo' => 'aneis', 'quantidade' => 1, 'custo' => '79,00']],
    ])->assertRedirect(route('estoque.notas'));

    $nota = DB::table('notas_fiscais')->where('numero', '555')->first();
    expect(DB::table('lancamentos_caixa')->where('nota_fiscal_id', $nota->id)->value('valor'))->toEqual('79.00');
    $this->get('/estoque')->assertSee('ANEL TESTE')->assertSee('149,90'); // custo 79 → Pix R$ 149,90

    $this->post(route('estoque.notas.apagar', $nota->id), ['motivo' => 'Nota errada'])->assertRedirect(route('estoque.notas'));
    expect(DB::table('notas_fiscais')->where('id', $nota->id)->value('cancelada_em'))->not->toBeNull();
});

it('lança aporte, despesa a pagar e transferência no caixa', function () {
    $loja = Loja::conta();
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Aporte'), 'descricao' => 'Aporte', 'valor' => '500,00',
        'data' => '2026-11-29', 'situacao' => 'pago', 'conta_id' => $loja])->assertSessionHas('status');
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Despesas fixas'), 'descricao' => 'Internet', 'valor' => '100',
        'data' => '2026-12-05', 'situacao' => 'a_pagar'])->assertSessionHas('status');
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Transferência'), 'descricao' => 'Para o dinheiro', 'valor' => '50,00',
        'data' => '2026-11-29', 'situacao' => 'pago', 'conta_id' => $loja, 'conta_destino_id' => Loja::conta('Dinheiro em caixa')])
        ->assertSessionHas('status');

    $this->get('/caixa?mes=2026-11')->assertOk()->assertSee('Contas a pagar')->assertSee('Internet')->assertSee('R$ 450,00');
});

it('as telas não têm JavaScript inline (a CSP bloquearia)', function () {
    $proibido = [];
    foreach (File::allFiles(resource_path('views')) as $arquivo) {
        $html = $arquivo->getContents();
        if (preg_match('/\son[a-z]+\s*=\s*["\']/i', $html) || preg_match('/<script(?![^>]*type="application\/json")(?![^>]*src=)[^>]*>/i', $html)) {
            $proibido[] = $arquivo->getRelativePathname();
        }
    }
    expect($proibido)->toBe([]);
});
