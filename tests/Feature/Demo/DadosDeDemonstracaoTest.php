<?php

use App\Models\Loja\Campanha;
use App\Services\Demo\DadosDeDemonstracao;
use App\Services\Loja\Clientes;
use App\Services\Loja\Conferencia;
use App\Services\Loja\Estoque;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;

/*
| Dados de demonstração (G2): seis meses da loja fictícia gravados pelos serviços. A conferência dos registros
| fecha sem erro em qualquer "hoje" (meio do mês, dia 1, fim de fevereiro), e o comando tem duas travas.
*/

uses(BancoDeTestes::class);

it('grava seis meses que fecham na conferência', function (string $hoje) {
    $this->travelTo(CarbonImmutable::parse("{$hoje} 15:00", 'America/Sao_Paulo'));

    $resumo = DadosDeDemonstracao::semear($hoje);

    expect($resumo['produtos'])->toBe(58)
        ->and($resumo['vendas'])->toBeGreaterThan(60)
        ->and($resumo['clientes'])->toBeGreaterThan(15)
        ->and($resumo['notas_fiscais'])->toBeGreaterThanOrEqual(4)
        ->and($resumo['campanhas'])->toBe(2);

    $erros = collect(Conferencia::rodar())->filter(fn ($v) => $v->gravidade === 'erro' && $v->total > 0);
    expect($erros->map(fn ($v) => "{$v->titulo}: {$v->total}")->values()->all())->toBe([]);
})->with(['meio do mês' => '2026-12-04', 'dia 1' => '2027-03-01', 'fim de fevereiro' => '2027-02-28']);

it('conta a história da demonstração: campanha vigente, meta, atraso, perda e venda apagada', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00', 'America/Sao_Paulo'));
    DadosDeDemonstracao::semear('2026-12-04');

    expect(Campanha::vigente('2026-12-04')?->nome)->toBe('Semana Lume')
        ->and(DB::table('metas_mensais')->where('mes', '2026-12-01')->where('ativa', true)->exists())->toBeTrue()
        ->and(Clientes::lista('2026-12-04')->where('situacao', 'atrasada')->count())->toBeGreaterThanOrEqual(1)
        ->and(DB::table('vendas')->whereNotNull('cancelada_em')->count())->toBe(1)
        ->and(DB::table('lancamentos_caixa')->where('situacao', 'a_pagar')->exists())->toBeTrue();

    $lu058 = DB::table('produtos')->where('codigo', 'LU-058')->value('id');
    expect(Estoque::saldo($lu058))->toBe(0); // indisponível, como no site
});

it('usa só contatos de exemplo', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00', 'America/Sao_Paulo'));
    DadosDeDemonstracao::semear('2026-12-04');

    $whats = DB::table('clientes')->whereNotNull('whatsapp')->distinct()->pluck('whatsapp')
        ->merge(DB::table('fornecedores')->whereNotNull('whatsapp')->distinct()->pluck('whatsapp'))->unique()->values()->all();
    expect($whats)->toBe([DadosDeDemonstracao::WHATSAPP]);
});

it('demo:recriar não roda sem LOJA_DEMO=true', function () {
    config(['loja.demo' => false]);

    $this->artisan('demo:recriar')->expectsOutputToContain('LOJA_DEMO=true')->assertFailed();
});

it('demo:recriar pede --force com APP_ENV=production', function () {
    config(['loja.demo' => true]);
    $this->app['env'] = 'production';

    $this->artisan('demo:recriar')->expectsOutputToContain('--force')->assertFailed();
});
