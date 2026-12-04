<?php

use App\Models\User;
use App\Services\Demo\DadosDeDemonstracao;
use App\Services\Loja\Precos;
use App\Support\Demo;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;

/*
| Modo demonstração (G3): botão "Entrar na demonstração", faixa de dados fictícios, ações bloqueadas, limite de
| gravações por IP e a recriação toda madrugada. Desligado (LOJA_DEMO=false), nada disso existe.
*/

uses(BancoDeTestes::class);

beforeEach(fn () => Precos::esquecer());

it('desligado: sem botão, sem faixa e sem a rota de entrada', function () {
    config(['loja.demo' => false]);

    $this->get('/entrar')->assertOk()->assertDontSee('Entrar na demonstração')->assertDontSee('dados fictícios');
    $this->post('/entrar/demonstracao')->assertNotFound();
    $this->assertGuest();
});

it('ligado: o botão entra na pessoa da demonstração (admin), com auditoria', function () {
    config(['loja.demo' => true]);
    $pessoa = DadosDeDemonstracao::pessoa();

    $this->get('/entrar')->assertOk()->assertSee('Entrar na demonstração')->assertSee('dados fictícios');
    $this->post('/entrar/demonstracao')->assertRedirect(route('inicio'));

    $this->assertAuthenticatedAs($pessoa);
    expect($pessoa->role)->toBe(User::PAPEL_ADMIN)
        ->and(DB::table('audit_logs')->where('action', 'LOGIN_DEMO')->count())->toBe(1);
    $this->get('/')->assertOk()->assertSee('dados fictícios')->assertDontSee('Trocar a senha');
});

it('ligado, mas sem a pessoa (banco sendo recriado): avisa e não entra', function () {
    config(['loja.demo' => true]);

    $this->from('/entrar')->post('/entrar/demonstracao')->assertRedirect('/entrar')->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('bloqueia senha, premissas, taxas e foto, com aviso', function () {
    config(['loja.demo' => true]);
    $this->actingAs(DadosDeDemonstracao::pessoa());

    $this->get('/senha')->assertRedirect(route('inicio'))->assertSessionHasErrors('geral');
    $this->put('/senha', ['password' => 'x'])->assertSessionHasErrors('geral');
    $this->put('/configuracoes/premissas', ['p' => ['acrescimo_cartao' => '20']])->assertSessionHasErrors('geral');
    $this->post('/configuracoes/taxas', [])->assertSessionHasErrors('geral');
    $this->post('/estoque/pecas/'.Loja::produto().'/foto', [])->assertSessionHasErrors('geral');

    expect(Precos::premissa('acrescimo_cartao'))->toBe(0.12);
    $this->get('/configuracoes')->assertOk(); // ver continua liberado
});

it('limita as gravações por IP; leitura não conta', function () {
    config(['loja.demo' => true]);
    $this->actingAs(DadosDeDemonstracao::pessoa());

    for ($i = 0; $i < Demo::GRAVACOES_POR_MINUTO; $i++) {
        $this->post('/metas', [])->assertSessionDoesntHaveErrors('geral'); // recusada pela validação, mas conta
    }
    $this->get('/')->assertOk();
    $this->post('/metas', [])->assertSessionHasErrors(['geral' => 'Muitas gravações seguidas na demonstração. Espere um minuto e tente de novo.']);
});

it('desligado: nada é bloqueado nem limitado', function () {
    config(['loja.demo' => false]);
    $this->actingAs(DadosDeDemonstracao::pessoa());

    $this->get('/senha')->assertOk();
    for ($i = 0; $i <= Demo::GRAVACOES_POR_MINUTO; $i++) {
        $this->post('/metas', [])->assertSessionDoesntHaveErrors('geral');
    }
});

it('recria a demonstração toda madrugada às 04:00, só com LOJA_DEMO=true', function () {
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'demo:recriar'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 4 * * *')
        ->and($evento->timezone)->toBe('America/Sao_Paulo')
        ->and((string) $evento->command)->toContain('--force')
        ->and($evento->withoutOverlapping)->toBeTrue();

    config(['loja.demo' => false]);
    expect($evento->filtersPass($this->app))->toBeFalse();
    config(['loja.demo' => true]);
    expect($evento->filtersPass($this->app))->toBeTrue();
});
