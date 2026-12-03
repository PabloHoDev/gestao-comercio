<?php

use App\Models\Loja\Cliente;
use App\Services\Loja\Clientes;
use App\Services\Loja\Maquininhas;
use App\Services\Loja\Precos;
use App\Services\Loja\Vendas;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Clientes (situação, relacionamento, ficha, WhatsApp) e Maquininhas (faixa, taxas, simulador).
| Nomes fictícios.
*/

uses(BancoDeTestes::class);

beforeEach(fn () => Precos::esquecer());

function vendaDe(string $cliente, string $data, int $valor, string $forma = 'pix', array $extra = []): void
{
    Vendas::registrar($extra + ['cliente' => $cliente, 'data' => $data, 'forma' => $forma, 'pago_agora' => $forma === 'pix',
        'itens' => [['descricao' => 'Peça sem código', 'preco' => $valor]]]);
}

it('situação e relacionamento: atrasada, paga, sumida e recorrente; o repasse da maquininha não é dívida da cliente', function () {
    vendaDe('Cliente Exemplo A', '2026-09-10', 20000, 'crediario', ['parcelas' => 2, 'primeiro_vencimento' => '2026-11-10']);
    vendaDe('Cliente Exemplo B', '2026-11-20', 10000);
    vendaDe('Cliente Exemplo B', '2026-11-25', 5000);
    vendaDe('Cliente Exemplo C', '2026-11-28', 8990, 'debito');
    vendaDe('Cliente Exemplo D', '2026-07-01', 5000);

    $l = Clientes::lista('2026-11-29')->keyBy('nome');

    expect($l->keys()->first())->toBe('Cliente Exemplo A') // atrasadas primeiro
        ->and($l['Cliente Exemplo A']->situacao)->toBe('atrasada')->and($l['Cliente Exemplo A']->atrasado)->toBe(10000)
        ->and($l['Cliente Exemplo A']->em_aberto)->toBe(20000)
        ->and($l['Cliente Exemplo B']->situacao)->toBe('pago')->and($l['Cliente Exemplo B']->relacao)->toBe('recorrente')
        ->and($l['Cliente Exemplo B']->ticket)->toBe(7500)
        ->and($l['Cliente Exemplo C']->situacao)->toBe('pago')->and($l['Cliente Exemplo C']->em_aberto)->toBe(0)
        ->and($l['Cliente Exemplo C']->relacao)->toBe('nova')
        ->and($l['Cliente Exemplo D']->relacao)->toBe('sumida')->and($l['Cliente Exemplo D']->dias)->toBe(151);
});

it('WhatsApp: normaliza o número e monta o link com a cobrança da próxima parcela', function () {
    expect(Clientes::whatsNormalizado('11999998888'))->toBe('(11) 9 9999-8888')
        ->and(Clientes::whatsNormalizado('+55 (11) 3333-4444'))->toBe('(11) 3333-4444')
        ->and(Clientes::whatsNormalizado('9999-8888'))->toBeNull()
        ->and(Clientes::linkWhats('(11) 9 9999-8888', 'Oi'))->toBe('https://wa.me/5511999998888?text=Oi');

    vendaDe('Cliente Exemplo A', '2026-09-10', 20000, 'crediario', ['parcelas' => 2, 'primeiro_vencimento' => '2026-10-10']);
    $cliente = Cliente::query()->where('nome', 'Cliente Exemplo A')->first();
    $cliente->update(['whatsapp' => '(11) 9 9999-8888']);

    $f = Clientes::ficha($cliente, '2026-11-29');

    expect($f->proxima->parcela->vencimento)->toBe('2026-10-10')
        ->and($f->mensagem)->toContain('Oi, Cliente!')->toContain('R$ 100,00')->toContain('V001')->toContain('que venceu em 10/10/2026')
        ->and($f->whatsLink)->toStartWith('https://wa.me/5511999998888?text=');
});

it('o dono grava a ficha; WhatsApp inválido é recusado', function () {
    vendaDe('Cliente Exemplo A', '2026-11-10', 10000);
    $cliente = Cliente::query()->where('nome', 'Cliente Exemplo A')->first();
    $this->actingAs(Pessoas::dono());

    $this->put("/clientes/{$cliente->id}", ['nome' => 'Cliente Exemplo A', 'whatsapp' => '11 99999 8888', 'cliente_desde' => '2026-11-10',
        'preferencias' => 'Brincos pequenos', 'observacoes' => 'Prefere pagar dia 10'])->assertSessionHas('status', 'Ficha salva.');
    $cliente->refresh();
    expect($cliente->whatsapp)->toBe('(11) 9 9999-8888')->and($cliente->preferencias)->toBe('Brincos pequenos');

    $this->put("/clientes/{$cliente->id}", ['nome' => 'Cliente Exemplo A', 'whatsapp' => '123'])->assertSessionHasErrors('geral');
    expect($cliente->refresh()->whatsapp)->toBe('(11) 9 9999-8888');
});

it('maquininha: faixa pelo cartão do mês anterior, taxa por forma (2x sem confirmação usa o 3x)', function () {
    vendaDe('Cliente Exemplo A', '2026-11-10', 350000, 'debito');
    vendaDe('Cliente Exemplo B', '2026-12-05', 20000, 'credito_parcelado', ['parcelas' => 2]);

    $nov = Maquininhas::doMes('2026-11', '2026-12-10');
    $dez = Maquininhas::doMes('2026-12', '2026-12-10');

    expect($nov->faixa->nome)->toBe('Até R$ 3 mil')->and($nov->total)->toBe(350000)
        ->and($nov->taxas)->toBe(5565) // 3.500 × 1,59%
        ->and($nov->proxima->nome)->toBe('R$ 3 mil a R$ 6 mil')->and($nov->para_proxima)->toBe(0)
        ->and($dez->faixa->nome)->toBe('R$ 3 mil a R$ 6 mil')->and($dez->total_anterior)->toBe(350000)
        ->and($dez->vendas->first()->taxa)->toBe(0.0849) // 2x da faixa 2 a confirmar: usa o 3x
        ->and($dez->para_proxima)->toBe(580001);

    expect(Maquininhas::faixaPara(300000, $nov->faixas)->nome)->toBe('Até R$ 3 mil')
        ->and(Maquininhas::faixaPara(9999999, $nov->faixas)->nome)->toBe('Acima de R$ 30 mil')
        ->and(Maquininhas::taxa($nov->faixa, 'credito_parcelado', 2))->toBe(0.0899);
});

it('simulador: quanto entra numa peça de R$ 100 no Pix em cada forma', function () {
    $faixa = Maquininhas::faixas('2026-11-29')->first();
    $s = collect(Maquininhas::simular(10000, $faixa))->keyBy('forma');

    expect($s['Pix ou dinheiro']->entra)->toBe(10000)
        ->and($s['Débito']->entra)->toBe(9841)
        ->and($s['Crédito à vista']->cobra)->toBe(11290)->and($s['Crédito à vista']->entra)->toBe(10896)
        ->and($s['Crédito 3x']->vs_pix)->toBe(106); // 112,90 × (1 − 10,49%) = 101,06
});

it('abre Clientes, a ficha e Maquininhas', function () {
    vendaDe('Cliente Exemplo A', '2026-11-10', 10000, 'debito');
    $cliente = Cliente::query()->first();
    $this->actingAs(Pessoas::dono());

    $this->get('/clientes')->assertOk()->assertSee('Quem compra e como está pagando')->assertSee('Cliente Exemplo A');
    $this->get('/clientes?situacao=atrasada&tipo=nova&q=exemplo')->assertOk()->assertSee('Nenhuma cliente aqui');
    $this->get("/clientes/{$cliente->id}")->assertOk()->assertSee('Cadastre o WhatsApp abaixo')->assertSee('Histórico de compras');
    $this->get('/maquininhas?valor=150,00')->assertOk()->assertSee('Maquininha Exemplo')->assertSee('Quanto entra numa venda')
        ->assertSee('value="150,00"', false)->assertSee('Taxas por faixa de faturamento');
});
