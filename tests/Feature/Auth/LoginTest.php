<?php

use App\Http\Controllers\Auth\SessaoController;
use App\Http\Middleware\SessaoValida;
use App\Models\AuditLog;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| entrar com e-mail e senha (reserva do Google), sair, freio de tentativas, senha temporária.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    config(['auth.senha_de_reserva' => true]); // a entrada com senha está desligada em produção; aqui testamos ela ligada
    RateLimiter::clear('login-ip:127.0.0.1');
});

function entrarComSenha(string $email = Pessoas::EMAIL_DONO, string $senha = Pessoas::SENHA, bool $lembrar = false)
{
    return test()->post('/entrar', array_filter(['email' => $email, 'password' => $senha, 'lembrar' => $lembrar ? '1' : null]));
}

it('entra com e-mail e senha certos e vai para o início', function () {
    $dono = Pessoas::dono();

    entrarComSenha()->assertRedirect('/');

    $this->assertAuthenticatedAs($dono);
    $this->get('/')->assertOk()->assertSee('Olá, Ana');
    expect(AuditLog::where('action', 'LOGIN_PASSWORD')->where('target_id', $dono->id)->exists())->toBeTrue();
});

it('não diferencia maiúsculas nem espaços no e-mail', function () {
    Pessoas::dono();

    entrarComSenha('  DONO@Teste.Gestao.invalid ')->assertRedirect('/');
    $this->assertAuthenticated();
});

it('troca o código da sessão ao entrar (evita sequestro de sessão)', function () {
    Pessoas::dono();
    $this->startSession();
    $antes = session()->getId();

    entrarComSenha();

    expect(session()->getId())->not->toBe($antes);
});

it('responde igual para senha errada e para e-mail que não existe', function () {
    Pessoas::dono();

    entrarComSenha(senha: 'senha-errada-1')->assertSessionHasErrors(['email' => SessaoController::ERRO_CREDENCIAIS]);
    entrarComSenha('ninguem@teste.gestao.invalid')->assertSessionHasErrors(['email' => SessaoController::ERRO_CREDENCIAIS]);

    $this->assertGuest();
});

it('desativada: "acesso encerrado" só depois da senha certa', function () {
    Pessoas::dono(['active' => false]);

    entrarComSenha(senha: 'senha-errada-1')->assertSessionHasErrors(['email' => SessaoController::ERRO_CREDENCIAIS]);
    entrarComSenha()->assertSessionHasErrors(['email' => SessaoValida::ACESSO_ENCERRADO]);

    $this->assertGuest();
});

it('freio por e-mail + IP: 5 erros por minuto e nem a senha certa entra', function () {
    Pessoas::dono();

    foreach (range(1, SessaoController::LIMITE_POR_EMAIL) as $_) {
        entrarComSenha(senha: 'senha-errada-1');
    }

    entrarComSenha()->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toStartWith('Muitas tentativas.');
    $this->assertGuest();

    // A auditoria registra o freio uma vez, sem o e-mail.
    $freios = AuditLog::where('action', 'LOGIN_THROTTLED')->get();
    expect($freios)->toHaveCount(1)
        ->and($freios->first()->details)->toBe(['freio' => 'email+ip']);
});

it('"lembrar de mim" grava o lembrete por 30 dias', function () {
    Pessoas::dono();

    $resposta = entrarComSenha(lembrar: true);

    $cookie = collect($resposta->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard()->getRecallerName());
    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime() - time())->toBeGreaterThan((AppServiceProvider::LEMBRAR_MINUTOS - 5) * 60)
        ->and($cookie->getExpiresTime() - time())->toBeLessThanOrEqual(AppServiceProvider::LEMBRAR_MINUTOS * 60);
});

it('sem a caixa marcada, não grava o lembrete', function () {
    Pessoas::dono();

    $resposta = entrarComSenha(lembrar: false);

    expect(collect($resposta->headers->getCookies())->map->getName())->not->toContain(Auth::guard()->getRecallerName());
});

it('senha temporária: entra só para trocar, sem lembrete, e não navega antes', function () {
    Pessoas::dono(['must_change_password' => true]);

    $resposta = entrarComSenha(lembrar: true);

    $resposta->assertRedirect('/senha');
    expect(collect($resposta->headers->getCookies())->map->getName())->not->toContain(Auth::guard()->getRecallerName());
    $this->get('/')->assertRedirect('/senha');
    $this->get('/senha')->assertOk()->assertSee('Você entrou com uma senha temporária');
});

it('sair encerra a sessão e fica na auditoria', function () {
    $dono = Pessoas::dono();
    entrarComSenha();

    $this->post('/sair')->assertRedirect('/entrar');

    $this->assertGuest();
    expect(AuditLog::where('action', 'LOGOUT')->where('target_id', $dono->id)->exists())->toBeTrue();
});

it('desativada no meio do uso sai no próximo clique', function () {
    $dono = Pessoas::dono();
    $this->actingAs($dono);

    DB::table('users')->where('id', $dono->id)->update(['active' => false]);

    $this->get('/')->assertRedirect('/entrar')->assertSessionHasErrors(['email' => SessaoValida::ACESSO_ENCERRADO]);
    $this->assertGuest();
});

it('quem já entrou não vê a tela de entrada de novo', function () {
    $this->actingAs(Pessoas::dono());

    $this->get('/entrar')->assertRedirect('/');
});

it('não existe cadastro aberto', function () {
    $this->get('/cadastro')->assertNotFound();
    $this->get('/register')->assertNotFound();
});
