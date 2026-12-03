<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Middleware\SessaoValida;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as ContaGoogle;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| entrar com o Google (Socialite simulado: nenhum teste fala com o Google de verdade).
| Só entra quem está cadastrado e ativo, com e-mail verificado. Nada é criado no retorno.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    config([
        'services.google.client_id' => 'id-de-teste',
        'services.google.client_secret' => 'segredo-de-teste',
        'services.google.redirect' => 'http://localhost/entrar/google/retorno',
    ]);
});

function contaGoogle(string $email = Pessoas::EMAIL_DONO, string $id = '111222333', bool $verificado = true): ContaGoogle
{
    return (new ContaGoogle)
        ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verificado])
        ->map(['id' => $id, 'email' => $email, 'name' => 'Conta Google']);
}

function retornoDoGoogle(ContaGoogle $conta)
{
    Socialite::shouldReceive('driver->user')->andReturn($conta);

    return test()->get('/entrar/google/retorno?state=x&code=y');
}

it('manda para a escolha de conta do Google, pedindo só openid, e-mail e perfil', function () {
    $resposta = $this->post('/entrar/google');

    $destino = $resposta->headers->get('Location');
    expect($destino)->toStartWith('https://accounts.google.com/')
        ->and($destino)->toContain('prompt=select_account')
        ->and(urldecode($destino))->toMatch('/scope=(openid|email|profile)( (openid|email|profile)){2}&/');
});

it('sem as chaves no .env, avisa e oferece a senha', function () {
    config(['services.google.client_id' => null]);

    $this->post('/entrar/google')->assertRedirect('/entrar')
        ->assertSessionHasErrors(['email' => GoogleController::NAO_CONFIGURADO]);
});

it('cadastrada e ativa: entra, grava o vínculo com o Google e fica lembrada', function () {
    $dono = Pessoas::dono();

    $resposta = retornoDoGoogle(contaGoogle());

    $resposta->assertRedirect('/');
    $this->assertAuthenticatedAs($dono);
    expect($dono->refresh()->google_id)->toBe('111222333')
        ->and(collect($resposta->headers->getCookies())->map->getName())->toContain(Auth::guard()->getRecallerName())
        ->and(AuditLog::where('action', 'LOGIN_GOOGLE')->where('target_id', $dono->id)->exists())->toBeTrue();
});

it('e-mail fora da lista: "sem acesso" e nada é criado', function () {
    Pessoas::dono();
    $antes = User::count();

    retornoDoGoogle(contaGoogle('estranho@gmail.invalid'))
        ->assertRedirect('/entrar')
        ->assertSessionHasErrors(['email' => GoogleController::SEM_ACESSO]);

    $this->assertGuest();
    expect(User::count())->toBe($antes);
    $recusa = AuditLog::where('action', 'LOGIN_REFUSED')->latest('id')->first();
    expect($recusa->details)->toEqualCanonicalizing(['motivo' => 'sem_acesso', 'via' => 'google'])
        ->and(json_encode($recusa->getAttributes()))->not->toContain('estranho');
});

it('e-mail não verificado pelo Google não entra', function () {
    Pessoas::dono();

    retornoDoGoogle(contaGoogle(verificado: false))->assertSessionHasErrors(['email' => GoogleController::SEM_ACESSO]);
    $this->assertGuest();
});

it('desativada não entra pelo Google', function () {
    Pessoas::dono(['active' => false]);

    retornoDoGoogle(contaGoogle())->assertSessionHasErrors(['email' => SessaoValida::ACESSO_ENCERRADO]);
    $this->assertGuest();
});

it('mesmo e-mail, mas outra conta do Google: não entra', function () {
    Pessoas::dono(['google_id' => '111222333']);

    retornoDoGoogle(contaGoogle(id: '999888777'))->assertSessionHasErrors(['email' => GoogleController::SEM_ACESSO]);
    $this->assertGuest();
});

it('nos acessos seguintes, confere o vínculo e entra', function () {
    $dono = Pessoas::dono(['google_id' => '111222333']);

    retornoDoGoogle(contaGoogle())->assertRedirect('/');
    $this->assertAuthenticatedAs($dono);
});

it('pelo Google, a senha temporária não atrapalha: entra direto', function () {
    Pessoas::dono(['must_change_password' => true]);

    retornoDoGoogle(contaGoogle())->assertRedirect('/');
    $this->get('/')->assertOk();
});

it('cancelou no Google ou o retorno veio adulterado: volta com aviso', function () {
    $this->get('/entrar/google/retorno?error=access_denied')
        ->assertRedirect('/entrar')->assertSessionHasErrors(['email' => GoogleController::FALHOU]);

    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);
    $this->get('/entrar/google/retorno?state=adulterado&code=y')
        ->assertRedirect('/entrar')->assertSessionHasErrors(['email' => GoogleController::FALHOU]);

    $this->assertGuest();
});

it('o início do login com o Google exige o formulário (CSRF), não um link', function () {
    $this->get('/entrar/google')->assertStatus(405);
});
