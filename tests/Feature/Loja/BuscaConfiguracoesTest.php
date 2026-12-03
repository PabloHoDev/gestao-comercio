<?php

use App\Models\Loja\VendaItem;
use App\Services\Loja\Busca;
use App\Services\Loja\Estoque;
use App\Services\Loja\Maquininhas;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use App\Services\Loja\Vendas;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Busca geral, "Ligar peça" às vendas antigas, peças paradas, Configurações (só admin) e aviso de cliente parecida.
| Nomes fictícios.
*/

uses(BancoDeTestes::class);

beforeEach(fn () => Precos::esquecer());

function pecaComNota(string $codigo, int $qtd, string $emissao = '2026-09-01', string $descricao = 'BRINCO TESTE'): string
{
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'B'.$codigo, 'emissao' => $emissao, 'valor' => 3500 * $qtd, 'paga_por' => 'dono',
        'itens' => [['codigo' => $codigo, 'descricao' => $descricao, 'tipo' => 'brincos', 'quantidade' => $qtd, 'custo' => 3500]]]);

    return DB::table('produtos')->where('codigo', $codigo)->value('id');
}

function vendaSemPeca(string $cliente = 'Cliente Exemplo A', int $qtd = 1): VendaItem
{
    $v = Vendas::registrar(['cliente' => $cliente, 'data' => '2026-10-10', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['descricao' => 'Brinco sem código', 'quantidade' => $qtd, 'preco' => 8990]]]);

    return VendaItem::query()->where('venda_id', $v->id)->firstOrFail();
}

it('busca geral: cliente, venda pelo número, peça pelo código ou nome sem acento, lançamento', function () {
    pecaComNota('012345', 2, descricao: 'COLAR CORAÇÃO');
    vendaSemPeca('Cliente Exemplo Ângela');

    expect(Busca::procurar('angela'))->toHaveKeys(['Clientes', 'Vendas', 'Recebimentos'])
        ->and(Busca::procurar('V001')['Vendas'][0]->titulo)->toBe('V001 · Cliente Exemplo Ângela')
        ->and(Busca::procurar('coracao')['Peças'][0]->detalhe)->toBe('012345 · Brincos')
        ->and(Busca::procurar('012345')['Peças'][0]->url)->toContain('q=012345')
        ->and(Busca::procurar('fornecedor teste'))->toHaveKeys(['Fornecedores'])
        ->and(Busca::procurar('x'))->toBe([])
        ->and(Busca::procurar('nadaassim'))->toBe([]);
});

it('ligar peça: o item ganha a peça, o estoque baixa e o preço da venda não muda', function () {
    $peca = pecaComNota('012345', 2);
    $item = vendaSemPeca();

    Vendas::ligarPeca($item, $peca);

    expect($item->refresh()->produto_id)->toBe($peca)->and((float) $item->preco_unitario)->toBe(89.9)
        ->and(Estoque::saldo($peca))->toBe(1);
    expect(fn () => Vendas::ligarPeca($item, $peca))->toThrow(Recusa::class, 'já tem peça');
});

it('ligar peça que saiu como "vendida sem registro" desfaz o ajuste (sem contar duas vezes)', function () {
    $peca = pecaComNota('012345', 3);
    Notas::ajustar(['produto_id' => $peca, 'quantidade' => 2, 'motivo' => 'vendida_sem_registro', 'data' => '2026-10-15']);
    expect(Estoque::saldo($peca))->toBe(1);

    Vendas::ligarPeca(vendaSemPeca(), $peca);

    expect(Estoque::saldo($peca))->toBe(1) // 3 − 1 (ajuste que sobrou) − 1 (venda)
        ->and(DB::table('ajustes_estoque')->whereNull('estornado_em')->sum('quantidade'))->toEqual(1)
        ->and(DB::table('ajustes_estoque')->whereNotNull('estornado_em')->value('motivo_estorno'))->toBe('Peça ligada à venda V001');
});

it('ligar peça sem unidade disponível é recusado e nada muda', function () {
    $peca = pecaComNota('012345', 1);
    Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-10-11', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => $peca, 'preco' => 8990]]]);
    $item = vendaSemPeca();

    expect(fn () => Vendas::ligarPeca($item, $peca))->toThrow(Recusa::class, 'não tem 1 unidade');
    expect($item->refresh()->produto_id)->toBeNull();
});

it('peças paradas: dias desde a última venda ou, sem venda, desde a nota', function () {
    $parada = pecaComNota('000001', 2, '2026-08-01');
    $vendida = pecaComNota('000002', 2, '2026-08-01');
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-20', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => $vendida, 'preco' => 8990]]]);

    $dias = Estoque::diasParada('2026-11-29');

    expect($dias[$parada])->toBe(120)->and($dias[$vendida])->toBe(9);
    $this->actingAs(Pessoas::dono())->get('/estoque')->assertOk()->assertSee('1 peça parada');
    // os dias exatos dependem de hoje; a conta está conferida acima, no serviço
    $this->get('/estoque?ver=paradas')->assertOk()->assertSee('parada há')->assertDontSee('000002');
});

it('Configurações: só o admin abre e salva', function () {
    $this->actingAs(Pessoas::dono())->get('/configuracoes')->assertForbidden();
    $this->put('/configuracoes/premissas', ['p' => ['acrescimo_cartao' => '20']])->assertForbidden();
    expect(Precos::premissa('acrescimo_cartao'))->toBe(0.12);
});

it('Configurações: premissas em %, com trava no markup, e o preço muda na hora', function () {
    $this->actingAs(Pessoas::admin());
    $this->get('/configuracoes')->assertOk()->assertSee('Premissas e taxas')->assertSee('value="12"', false);

    $this->put('/configuracoes/premissas', ['p' => ['acrescimo_cartao' => '15', 'meta_crescimento' => '12,5']])->assertSessionHas('status');
    expect(Precos::premissa('acrescimo_cartao'))->toBe(0.15)->and(Precos::premissa('meta_crescimento'))->toBe(0.125)
        ->and(DB::table('audit_logs')->where('action', 'PARAMETRO_ALTERADO')->count())->toBe(2);

    $this->put('/configuracoes/premissas', ['p' => ['lucro_ate_60' => '80']])->assertSessionHasErrors('geral');
    $this->put('/configuracoes/premissas', ['p' => ['impostos' => 'abc']])->assertSessionHasErrors('geral');
    Precos::esquecer();
    expect(Precos::premissa('lucro_ate_60'))->toBe(0.30);
});

it('Configurações: taxa nova vale a partir da data; antes segue a tabela antiga', function () {
    $this->actingAs(Pessoas::admin());
    $f = Maquininhas::faixas('2026-11-29')->map(fn ($x) => ['debito' => '1,5', 'c1' => '3,5', 'c2' => '9', 'c3' => '10'])->all();

    $this->post('/configuracoes/taxas', ['desde' => '2026-12-01', 'f' => $f])->assertSessionHas('status');

    expect(Maquininhas::faixas('2026-11-30')->first()->debito)->toBe(0.0159)
        ->and(Maquininhas::faixas('2026-12-01')->first()->debito)->toBe(0.015)
        ->and(Maquininhas::faixas('2026-12-01')->get(1)->c2)->toBe(0.09)
        ->and(Maquininhas::faixas('2026-12-01')->count())->toBe(5);

    $f[0]['debito'] = '1,4'; // mesma data: corrige, não duplica
    $this->post('/configuracoes/taxas', ['desde' => '2026-12-01', 'f' => $f]);
    expect(DB::table('maquininha_faixas')->where('vigente_desde', '2026-12-01')->count())->toBe(5)
        ->and(Maquininhas::faixas('2026-12-01')->first()->debito)->toBe(0.014);
});

it('abre a busca, a ficha da venda com "Ligar peça" e a nova venda com a lista de clientes para o aviso', function () {
    pecaComNota('012345', 1);
    $item = vendaSemPeca();
    $this->actingAs(Pessoas::dono());

    $this->get('/busca?q=exemplo')->assertOk()->assertSee('Clientes')->assertSee('Cliente Exemplo A');
    $this->get('/busca')->assertOk()->assertSee('Digite pelo menos 2 letras');
    $this->get('/vendas/'.$item->venda_id)->assertOk()->assertSee('Ligar peça')->assertSee('012345 · BRINCO TESTE (1 un.)');
    $this->post("/vendas/itens/{$item->id}/peca", ['produto_id' => DB::table('produtos')->value('id')])->assertSessionHas('status', 'Peça ligada à venda.');
    $this->get('/vendas/nova')->assertOk()->assertSee('"clientes":["Cliente Exemplo A"]', false)->assertSee('avisoParecida');
});
