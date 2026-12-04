<?php

use App\Services\Loja\Conferencia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Revisão fluxo a fluxo (E1): o dia da loja feito só pelas telas (HTTP, como no celular), do aporte ao estorno.
| Confere que cada ação gravou o que devia, com quem fez (criado_por) e a auditoria com o autor, e que no fim a
| conferência dos registros fecha. Cobre as ações que antes só eram testadas pelo serviço: pagar e apagar
| lançamento, lançar e apagar ajuste, apagar pagamento.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'UTC'));
    $this->dono = Pessoas::dono();
    $this->actingAs($this->dono);
});

/** A última auditoria de uma ação sobre um registro, com o autor. */
function eventoDe(string $acao, string $id): ?object
{
    return DB::table('audit_logs')->where('action', $acao)->where('target_id', $id)->orderByDesc('id')->first();
}

it('o dia da loja pelas telas fica todo salvo, com autor e auditoria, e a conferência fecha', function () {
    $dono = $this->dono->id;

    // Caixa: aporte, conta a pagar que é paga e um lançamento errado apagado.
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Aporte'), 'descricao' => 'Aporte', 'valor' => '1.000,00',
        'data' => '2026-11-01', 'situacao' => 'pago', 'conta_id' => Loja::conta()])->assertSessionHasNoErrors();
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Despesas fixas'), 'descricao' => 'Internet', 'valor' => '100,00',
        'data' => '2026-11-25', 'situacao' => 'a_pagar'])->assertSessionHasNoErrors();
    $internet = DB::table('lancamentos_caixa')->where('descricao', 'Internet')->first();
    $this->post(route('caixa.pagar', $internet->id), ['data' => '2026-11-20', 'conta_id' => Loja::conta()])
        ->assertSessionHasNoErrors()->assertSessionHas('status', 'Conta marcada como paga.');
    $this->post('/caixa', ['categoria_id' => Loja::categoria('Embalagens'), 'descricao' => 'Sacolas', 'valor' => '30,00',
        'data' => '2026-11-03', 'situacao' => 'pago', 'conta_id' => Loja::conta()])->assertSessionHasNoErrors();
    $sacolas = DB::table('lancamentos_caixa')->where('descricao', 'Sacolas')->value('id');
    $this->post(route('caixa.apagar', $sacolas), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('caixa.apagar', $sacolas), ['motivo' => 'Lancei duas vezes'])->assertSessionHas('status', 'Lançamento apagado.');

    // Estoque: nota paga pela loja, ajuste lançado e apagado.
    $this->post('/estoque/notas', ['fornecedor' => 'Fornecedor Teste', 'numero' => 'FL1', 'emissao' => '2026-11-02', 'valor' => '100,00',
        'paga_por' => 'loja', 'conta_id' => Loja::conta(),
        'itens' => [['codigo' => '000301', 'descricao' => 'BRINCO FLUXO', 'tipo' => 'brincos', 'quantidade' => 4, 'custo' => '25,00']]])
        ->assertSessionHasNoErrors();
    $peca = DB::table('produtos')->where('codigo', '000301')->value('id');
    $this->post('/estoque/ajustes', ['produto_id' => $peca, 'quantidade' => 1, 'motivo' => 'perda', 'data' => '2026-11-04'])
        ->assertSessionHas('status', 'Ajuste lançado.');
    $ajuste = DB::table('ajustes_estoque')->where('produto_id', $peca)->value('id');
    $this->post(route('estoque.ajustes.apagar', $ajuste), ['motivo' => 'Achei a peça'])
        ->assertSessionHas('status', 'Ajuste apagado. A peça voltou ao estoque.');

    // Vendas: crediário pela tela, baixa da 2ª parcela e o pagamento apagado.
    $this->post('/vendas', ['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-05', 'forma' => 'crediario', 'parcelas' => 2,
        'primeiro_vencimento' => '2026-11-05', 'pago_agora' => '1', 'itens' => [['produto_id' => $peca, 'quantidade' => 1]]])
        ->assertSessionHasNoErrors();
    $venda = DB::table('vendas')->first();
    $segunda = DB::table('parcelas')->where('venda_id', $venda->id)->where('numero', 2)->first();
    $this->post(route('receber.baixa', $segunda->id), ['data' => '2026-11-20', 'valor' => '10,00', 'forma' => 'pix'])->assertSessionHasNoErrors();
    $pagamento = DB::table('recebimentos')->where('parcela_id', $segunda->id)->value('id');
    $this->post(route('recebimentos.apagar', $pagamento), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('recebimentos.apagar', $pagamento), ['motivo' => 'Valor errado'])->assertSessionHas('status', 'Recebimento apagado.');

    // Tudo gravado como pedido.
    expect(DB::table('lancamentos_caixa')->where('id', $internet->id)->value('situacao'))->toBe('pago')
        ->and(DB::table('lancamentos_caixa')->where('id', $sacolas)->value('motivo_estorno'))->toBe('Lancei duas vezes')
        ->and(DB::table('ajustes_estoque')->where('id', $ajuste)->value('motivo_estorno'))->toBe('Achei a peça')
        ->and(DB::table('recebimentos')->where('id', $pagamento)->value('motivo_estorno'))->toBe('Valor errado')
        ->and(DB::table('recebimentos')->where('venda_id', $venda->id)->whereNull('estornado_em')->count())->toBe(1) // a 1ª, paga na hora
        ->and(DB::table('lancamentos_caixa')->whereNotNull('nota_fiscal_id')->whereNull('estornado_em')->sum('valor'))->toEqual(100);

    // Quem fez: o dono, em cada registro e em cada evento da auditoria.
    foreach (['lancamentos_caixa', 'notas_fiscais', 'produtos', 'ajustes_estoque', 'vendas', 'recebimentos', 'clientes'] as $tabela) {
        expect(DB::table($tabela)->whereNull('criado_por')->orWhere('criado_por', '<>', $dono)->count())->toBe(0, "{$tabela} sem o autor");
    }
    expect(eventoDe('LANCAMENTO_ALTERADO', $internet->id)->actor_id)->toBe($dono)
        ->and(eventoDe('LANCAMENTO_ESTORNADO', $sacolas)->actor_id)->toBe($dono)
        ->and(eventoDe('AJUSTE_ESTOQUE_ESTORNADO', $ajuste)->actor_id)->toBe($dono)
        ->and(eventoDe('VENDA_REGISTRADA', $venda->id)->actor_id)->toBe($dono)
        ->and(eventoDe('RECEBIMENTO_ESTORNADO', $pagamento)->actor_id)->toBe($dono)
        ->and(DB::table('audit_logs')->whereIn('action', ['VENDA_REGISTRADA', 'RECEBIMENTO_LANCADO', 'NOTA_LANCADA'])->where('origin', '<>', 'web')->count())->toBe(0);

    // E o conjunto fecha.
    expect(collect(Conferencia::rodar())->filter(fn ($v) => $v->total > 0)->pluck('titulo')->all())->toBe([]);
});

it('ação recusada pela regra não grava nada pela metade', function () {
    $this->post('/estoque/notas', ['fornecedor' => 'Fornecedor Teste', 'numero' => 'FL2', 'emissao' => '2026-11-02', 'valor' => '50,00',
        'paga_por' => 'loja', 'itens' => [['codigo' => '000302', 'descricao' => 'COLAR FLUXO', 'tipo' => 'colares', 'quantidade' => 1, 'custo' => '50,00']]]);
    $peca = DB::table('produtos')->where('codigo', '000302')->value('id');
    $antes = DB::table('audit_logs')->count();

    // Duas peças numa venda com só uma no estoque: recusa e nada fica (nem cliente nova, nem venda, nem parcela).
    $this->post('/vendas', ['cliente' => 'Cliente Exemplo Nova', 'data' => '2026-11-06', 'forma' => 'pix', 'pago_agora' => '1',
        'itens' => [['produto_id' => $peca, 'quantidade' => 2]]])->assertSessionHasErrors('geral');

    expect(DB::table('clientes')->where('nome', 'Cliente Exemplo Nova')->exists())->toBeFalse()
        ->and(DB::table('vendas')->count())->toBe(0)
        ->and(DB::table('parcelas')->count())->toBe(0)
        ->and(DB::table('audit_logs')->count())->toBe($antes);
});
