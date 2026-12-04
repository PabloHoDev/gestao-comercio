<?php

use App\Services\Loja\Conferencia;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Notas;
use App\Services\Loja\Recebimentos;
use App\Services\Loja\Recebiveis;
use App\Services\Loja\Vendas;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Conferência dos registros (E1): o cenário feito pelas telas/serviços fecha; cada verificação pega o defeito que
| foi feita para pegar (dado gravado direto no banco, passando pelos triggers, mas sem a regra dos serviços).
*/

uses(BancoDeTestes::class);

/** @return object da verificação com esse código */
function verificacao(string $codigo): object
{
    return collect(Conferencia::rodar())->firstWhere('codigo', $codigo);
}

/** Um mês de loja pelos serviços: aporte, notas, vendas nas três formas, baixas, estornos, ajuste e transferência. */
function lojaEmDia(): void
{
    $aporte = Loja::categoria('Aporte');
    Lancamentos::lancar(['data' => '2026-11-01', 'descricao' => 'Aporte inicial', 'categoria_id' => $aporte, 'valor' => 100000,
        'situacao' => 'pago', 'conta_id' => Loja::conta()]);

    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'C1', 'emissao' => '2026-11-02', 'valor' => 10000, 'paga_por' => 'loja',
        'itens' => [['codigo' => '000201', 'descricao' => 'BRINCO CONF', 'tipo' => 'brincos', 'quantidade' => 4, 'custo' => 2500]]]);
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'C2', 'emissao' => '2026-11-02', 'valor' => 6000, 'paga_por' => 'dono',
        'itens' => [['codigo' => '000202', 'descricao' => 'COLAR CONF', 'tipo' => 'colares', 'quantidade' => 2, 'custo' => 3200, 'desconto' => 400]]]);
    $brinco = DB::table('produtos')->where('codigo', '000201')->value('id');
    $colar = DB::table('produtos')->where('codigo', '000202')->value('id');

    // Pix pago na hora; crediário com a 1ª paga e baixa parcial da 2ª; cartão com o repasse e a taxa.
    Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-05', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => $brinco]]]);
    $crediario = Vendas::registrar(['cliente' => 'Cliente Exemplo B', 'data' => '2026-11-06', 'forma' => 'crediario', 'parcelas' => 3,
        'primeiro_vencimento' => '2026-11-06', 'pago_agora' => true, 'itens' => [['produto_id' => $colar]]]);
    $segunda = collect(Recebiveis::vendas([$crediario->id])->first()->parcelas)->firstWhere('numero', 2);
    Recebimentos::darBaixa(['parcela_id' => $segunda->id, 'data' => '2026-11-20', 'valor' => 1000, 'forma' => 'pix']);
    $cartao = Vendas::registrar(['cliente' => 'Cliente Exemplo C', 'data' => '2026-11-07', 'forma' => 'credito_parcelado', 'parcelas' => 2,
        'itens' => [['produto_id' => $brinco]]]);
    $repasse = DB::table('parcelas')->where('venda_id', $cartao->id)->value('id');
    Recebimentos::darBaixa(['parcela_id' => $repasse, 'data' => '2026-11-10', 'valor' => (int) round($cartao->valor * 100), 'liquido' => 7000]);

    // Venda apagada (com o pagamento junto) e um pagamento apagado com a taxa.
    $errada = Vendas::registrar(['cliente' => 'Cliente Exemplo A', 'data' => '2026-11-08', 'forma' => 'pix', 'pago_agora' => true,
        'itens' => [['produto_id' => $brinco]]]);
    Vendas::cancelar($errada, 'Lancei duas vezes');
    $outroCartao = Vendas::registrar(['cliente' => 'Cliente Exemplo C', 'data' => '2026-11-09', 'forma' => 'debito', 'itens' => [['produto_id' => $brinco]]]);
    $r = Recebimentos::darBaixa(['parcela_id' => DB::table('parcelas')->where('venda_id', $outroCartao->id)->value('id'), 'data' => '2026-11-10',
        'valor' => (int) round($outroCartao->valor * 100), 'liquido' => 6800]);
    Recebimentos::estornar($r, 'Repasse lançado errado');

    // Ajuste lançado e apagado; transferência entre contas.
    $ajuste = Notas::ajustar(['produto_id' => $colar, 'quantidade' => 1, 'motivo' => 'perda', 'data' => '2026-11-15']);
    Notas::estornarAjuste($ajuste, 'Achei a peça');
    Lancamentos::lancar(['data' => '2026-11-16', 'descricao' => 'Troco', 'categoria_id' => Loja::categoria('Transferência'), 'valor' => 5000,
        'situacao' => 'pago', 'conta_id' => Loja::conta(), 'conta_destino_id' => Loja::conta('Dinheiro em caixa')]);
}

it('a loja feita pelas telas fecha: nenhuma verificação acusa nada', function () {
    lojaEmDia();

    $falhas = collect(Conferencia::rodar())->filter(fn ($v) => $v->total > 0)->map(fn ($v) => $v->titulo.': '.json_encode($v->itens, JSON_UNESCAPED_UNICODE));

    expect($falhas->all())->toBe([])
        ->and(Conferencia::resumo(Conferencia::rodar()))->toEqual((object) ['erros' => 0, 'atencoes' => 0]);
});

it('cada verificação pega o defeito dela', function (string $codigo, Closure $defeito, string $trecho) {
    $defeito();
    $v = verificacao($codigo);

    expect($v->total)->toBeGreaterThan(0)
        ->and(collect($v->itens)->pluck('texto')->implode(' | '))->toContain($trecho);
})->with([
    'parcelas não somam a venda' => ['parcelas', function () {
        Loja::parcela(Loja::venda(), ['valor' => 100]);
    }, 'parcelas somam R$ 100,00'],
    'peças não somam o bruto' => ['itens', function () {
        Loja::grava('venda_itens', ['venda_id' => Loja::venda(), 'descricao' => 'X', 'quantidade' => 1, 'preco_unitario' => 90, 'tabela_preco' => 'pix']);
    }, 'peças somam R$ 90,00'],
    'venda sem peça nem parcela' => ['venda_vazia', fn () => Loja::venda(), 'V001'],
    'recebeu mais que a venda' => ['recebido_a_mais', function () {
        $venda = Loja::venda();
        Loja::recebimento(['parcela_id' => Loja::parcela($venda), 'valor' => 150]);
    }, 'recebido R$ 150,00'],
    'venda apagada com pagamento ativo' => ['venda_apagada', function () {
        $venda = Loja::venda();
        Loja::recebimento(['parcela_id' => Loja::parcela($venda)]);
        DB::table('vendas')->where('id', $venda)->update(['cancelada_em' => now(), 'motivo_cancelamento' => 'Teste']);
    }, 'pagamento ainda valendo'],
    'pagamento sem venda' => ['recebimento_solto', fn () => Loja::recebimento(), 'sem venda'],
    'taxa de pagamento apagado' => ['taxa_orfa', function () {
        $r = Loja::recebimento(['parcela_id' => Loja::parcela(Loja::venda())]);
        Loja::lancamento(['categoria_id' => Loja::categoria('Taxas da maquininha'), 'descricao' => 'Taxa', 'valor' => 3, 'recebimento_id' => $r]);
        DB::table('recebimentos')->where('id', $r)->update(['estornado_em' => now(), 'motivo_estorno' => 'Teste']);
    }, 'pagamento já apagado'],
    'peça vendida sem ter entrado' => ['estoque_negativo', function () {
        Loja::grava('venda_itens', ['venda_id' => Loja::venda(), 'produto_id' => Loja::produto(), 'quantidade' => 1,
            'preco_unitario' => 110, 'tabela_preco' => 'pix']);
    }, 'Peça 000001: saldo -1'],
    'nota da loja sem saída no caixa' => ['nota_caixa', fn () => Loja::nota(extra: ['paga_por' => 'loja']), 'saiu do caixa R$ 0,00'],
    'peças não somam a nota' => ['nota_itens', function () {
        Loja::grava('nota_itens', ['nota_fiscal_id' => Loja::nota(), 'produto_id' => Loja::produto(), 'quantidade' => 1, 'custo_unitario' => 50]);
    }, 'peças somam R$ 50,00'],
    'conta no negativo' => ['conta_negativa', fn () => Loja::lancamento(), 'Conta da loja'],
]);

it('o detalhe só leva códigos, nunca o nome da cliente', function () {
    Loja::parcela(Loja::venda(Loja::cliente(['nome' => 'Cliente Exemplo Sigilosa'])), ['valor' => 100]);

    expect(json_encode(Conferencia::rodar(), JSON_UNESCAPED_UNICODE))->not->toContain('Sigilosa');
    $this->artisan('loja:conferir')->doesntExpectOutputToContain('Sigilosa')->assertFailed();
});

it('o comando confere: tudo certo sai com sucesso; erro sai com falha e vai para o log só com as contagens', function () {
    lojaEmDia();
    $this->artisan('loja:conferir')->expectsOutputToContain('Tudo confere.')->assertSuccessful();

    Log::spy();
    $venda = Loja::venda(extra: ['numero' => 99]);
    Loja::grava('venda_itens', ['venda_id' => $venda, 'descricao' => 'X', 'quantidade' => 1, 'preco_unitario' => 110, 'tabela_preco' => 'pix']);
    Loja::parcela($venda, ['valor' => 100]);
    $this->artisan('loja:conferir')->expectsOutputToContain('✗ Parcelas somam o valor da venda: 1')->assertFailed();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($mensagem, $contexto) => $contexto === ['parcelas' => 1]);
});

it('atenção não derruba o comando', function () {
    Loja::lancamento(); // conta no negativo

    $this->artisan('loja:conferir')->expectsOutputToContain('1 ponto(s) para olhar')->assertSuccessful();
});

it('roda sozinho toda madrugada, sem sobrepor', function () {
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'loja:conferir'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('30 3 * * *')
        ->and($evento->timezone)->toBe('America/Sao_Paulo')
        ->and($evento->withoutOverlapping)->toBeTrue();
});

it('a tela é só do admin e mostra o resultado de agora', function () {
    $this->actingAs(Pessoas::dono())->get('/configuracoes/conferencia')->assertForbidden();

    $this->actingAs(Pessoas::admin())->get('/configuracoes/conferencia')->assertOk()
        ->assertSee('Conferência dos registros')->assertSee('Tudo confere.');

    $venda = Loja::venda();
    Loja::grava('venda_itens', ['venda_id' => $venda, 'descricao' => 'X', 'quantidade' => 1, 'preco_unitario' => 110, 'tabela_preco' => 'pix']);
    Loja::parcela($venda, ['valor' => 100]);
    $this->get('/configuracoes/conferencia')->assertOk()->assertSee('1 verificação encontrou')
        ->assertSee('V001: venda de R$ 110,00, parcelas somam R$ 100,00');
    $this->get('/configuracoes')->assertOk()->assertSee(route('configuracoes.conferencia'), false);
});
