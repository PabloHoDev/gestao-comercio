<?php

use App\Models\Loja\Recebimento;
use App\Models\Loja\Venda;
use App\Services\Loja\Painel;
use App\Services\Loja\Recebimentos;
use App\Services\Loja\Recebiveis;
use App\Services\Loja\Recusa;
use App\Services\Loja\Vendas;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| "Mudar vencimentos": a cliente pagou a 1ª depois e as próximas parcelas vão para frente.
| Nomes fictícios.
*/

uses(BancoDeTestes::class);

/** Crediário 3x de R$ 100, compra em 23/10, 1ª paga. */
function crediario3x(): Venda
{
    return Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-10-23', 'forma' => 'crediario', 'parcelas' => 3,
        'primeiro_vencimento' => '2026-10-23', 'pago_agora' => true, 'itens' => [['descricao' => 'Peça sem código', 'preco' => 30000]]]);
}

function parcelasDe(Venda $v): array
{
    return DB::table('parcelas')->where('venda_id', $v->id)->orderBy('numero')->pluck('vencimento', 'numero')->all();
}

it('remarca as parcelas em aberto: some o atraso, os valores não mudam e o motivo fica na venda', function () {
    $v = crediario3x();
    $ids = DB::table('parcelas')->where('venda_id', $v->id)->orderBy('numero')->pluck('id', 'numero');
    expect(Recebiveis::vendas([$v->id], '2026-11-30')->first()->situacao)->toBe(Recebiveis::ATRASADA);

    $n = Vendas::mudarVencimentos($v, [$ids[2] => '2026-12-20', $ids[3] => '2027-01-20'], 'Pagou a 1ª em 20/11');

    $s = Recebiveis::vendas([$v->id], '2026-11-30')->first();
    expect($n)->toBe(2)
        ->and(parcelasDe($v))->toBe([1 => '2026-10-23', 2 => '2026-12-20', 3 => '2027-01-20'])
        ->and($s->situacao)->toBe(Recebiveis::EM_DIA)->and($s->falta)->toBe(20000)
        ->and($v->refresh()->observacao)->toContain('2ª de 23/11/2026 para 20/12/2026')->toContain('Motivo: Pagou a 1ª em 20/11')
        ->and(DB::table('audit_logs')->where('action', 'PARCELA_ALTERADA')->count())->toBe(2);
});

it('não mexe em parcela paga, recusa data antes da compra e fora de ordem, e exige motivo', function () {
    $v = crediario3x();
    $ids = DB::table('parcelas')->where('venda_id', $v->id)->orderBy('numero')->pluck('id', 'numero');

    expect(fn () => Vendas::mudarVencimentos($v, [$ids[1] => '2026-11-20'], 'x'))->toThrow(Recusa::class, 'em aberto')
        ->and(fn () => Vendas::mudarVencimentos($v, [$ids[2] => '2026-10-01'], 'x'))->toThrow(Recusa::class, 'a partir do dia da compra')
        ->and(fn () => Vendas::mudarVencimentos($v, [$ids[2] => '2027-02-20'], 'x'))->toThrow(Recusa::class, 'ordem das parcelas')
        ->and(fn () => Vendas::mudarVencimentos($v, [$ids[2] => '2026-12-20'], ' '))->toThrow(Recusa::class, 'por que')
        ->and(fn () => Vendas::mudarVencimentos($v, [$ids[2] => '2026-11-23'], 'x'))->toThrow(Recusa::class, 'Nenhuma data mudou');
    expect(parcelasDe($v)[2])->toBe('2026-11-23');
});

it('não remarca o repasse da maquininha nem venda apagada', function () {
    $cartao = Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-12', 'forma' => 'credito_parcelado', 'parcelas' => 2,
        'itens' => [['descricao' => 'Peça sem código', 'preco' => 33280]]]);
    $id = DB::table('parcelas')->where('venda_id', $cartao->id)->value('id');
    expect(fn () => Vendas::mudarVencimentos($cartao, [$id => '2026-12-01'], 'x'))->toThrow(Recusa::class, 'em aberto');

    $v = crediario3x();
    Vendas::cancelar($v, 'Lançada em dobro');
    $id2 = DB::table('parcelas')->where('venda_id', $v->id)->where('numero', 2)->value('id');
    expect(fn () => Vendas::mudarVencimentos($v->refresh(), [$id2 => '2026-12-20'], 'x'))->toThrow(Recusa::class, 'apagada');
});

it('na ficha da venda: "Corrigir datas" com as parcelas em aberto e as observações', function () {
    $v = crediario3x();
    $ids = DB::table('parcelas')->where('venda_id', $v->id)->orderBy('numero')->pluck('id', 'numero');
    $this->actingAs(Pessoas::dono());

    $this->get("/vendas/{$v->id}")->assertOk()->assertSee('Corrigir datas')->assertSee('name="vencimento['.$ids[2].']"', false)
        ->assertDontSee('name="vencimento['.$ids[1].']"', false);
    $this->post("/vendas/{$v->id}/vencimentos", ['vencimento' => [$ids[2] => '2026-12-20', $ids[3] => '2027-01-20'], 'motivo' => 'Combinado com a cliente'])
        ->assertSessionHas('status', 'Datas da venda V001 corrigidas.');
    $this->get("/vendas/{$v->id}")->assertSee('Observações')->assertSee('Combinado com a cliente');
    $this->post("/vendas/{$v->id}/vencimentos", ['vencimento' => [$ids[2] => '2026-12-21']])->assertSessionHasErrors('motivo');
});

it('caso real: comprou em setembro, pagou a 1ª em novembro; apaga o pagamento errado, corrige as datas e dá baixa', function () {
    $v = crediario3x(); // lançada como 23/10, com a 1ª "paga" em 23/10
    $ids = DB::table('parcelas')->where('venda_id', $v->id)->orderBy('numero')->pluck('id', 'numero');
    Recebimentos::estornar(Recebimento::query()->where('venda_id', $v->id)->firstOrFail(), 'Data errada: pagou em novembro');

    Vendas::mudarVencimentos($v, [$ids[1] => '2026-11-20', $ids[2] => '2026-12-20', $ids[3] => '2027-01-20'],
        'Comprou em setembro; pagou a 1ª em 20/11', '2026-09-23');
    Recebimentos::darBaixa(['parcela_id' => $ids[1], 'data' => '2026-11-20', 'valor' => 10000]);

    $v->refresh();
    $s = Recebiveis::vendas([$v->id], '2026-11-30')->first();
    expect($v->data_compra->toDateString())->toBe('2026-09-23')->and($v->primeiro_vencimento->toDateString())->toBe('2026-11-20')
        ->and($s->situacao)->toBe(Recebiveis::EM_DIA)->and($s->recebido)->toBe(10000)
        ->and($v->observacao)->toContain('compra de 23/10/2026 para 23/09/2026')
        ->and(Painel::meses('2026-11-30')->firstWhere('mes', '2026-09')->vendido)->toBe(30000);
});

it('recusa compra depois de hoje ou depois do 1º vencimento', function () {
    $v = crediario3x();
    expect(fn () => Vendas::mudarVencimentos($v, [], 'x', '2099-01-01'))->toThrow(Recusa::class, 'depois de hoje')
        ->and(fn () => Vendas::mudarVencimentos($v, [], 'x', '2026-11-25'))->toThrow(Recusa::class, 'até o 1º vencimento');
});
