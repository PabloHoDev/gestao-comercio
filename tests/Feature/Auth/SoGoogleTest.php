<?php

use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Entrada: e-mail e senha × Google.
| 17/11/2026: só Google. 29/11/2026: e-mail e senha ligados enquanto o Google Cloud não está configurado;
| o botão do Google só aparece com as chaves. Com as chaves e LOGIN_COM_SENHA=false, volta a ser só Google.
*/

uses(BancoDeTestes::class);

function comGoogle(): void
{
    config(['services.google.client_id' => 'id-de-teste', 'services.google.client_secret' => 'segredo-de-teste']);
}

function semGoogle(): void
{
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);
}

it('liga a senha quando faltam as chaves do Google', function () {
    expect(require config_path('auth.php'))->toHaveKey('senha_de_reserva', true);
})->skip(fn () => env('LOGIN_COM_SENHA') !== null || filled(env('GOOGLE_CLIENT_ID')), 'entrada definida no ambiente');

it('sem o Google, a tela de entrada tem só e-mail e senha, com "lembrar de mim"', function () {
    semGoogle();
    config(['auth.senha_de_reserva' => true]);

    $this->get('/entrar')->assertOk()
        ->assertSee('name="password"', false)
        ->assertSee('x-data="senhaVisivel"', false) // o "olho" para ver a senha
        ->assertSee('Lembrar de mim neste aparelho')
        ->assertDontSee('Fazer login com o Google');
});

it('com o Google e a senha ligada, mostra os dois', function () {
    comGoogle();
    config(['auth.senha_de_reserva' => true]);

    $this->get('/entrar')->assertOk()
        ->assertSee('name="password"', false)
        ->assertSee('Fazer login com o Google');
});

describe('só Google (chaves prontas e LOGIN_COM_SENHA=false)', function () {
    beforeEach(function () {
        comGoogle();
        config(['auth.senha_de_reserva' => false]);
    });

    it('a tela de entrada só tem o botão do Google', function () {
        $this->get('/entrar')->assertOk()
            ->assertSee('Fazer login com o Google')
            ->assertSee('x-data="botaoGoogle"', false)
            ->assertDontSee('name="password"', false);
    });

    it('a senha não entra nem por envio direto', function () {
        Pessoas::dono();

        $this->post('/entrar', ['email' => Pessoas::EMAIL_DONO, 'password' => Pessoas::SENHA])->assertNotFound();
        $this->assertGuest();
    });

    it('o painel não oferece troca de senha', function () {
        $this->actingAs(Pessoas::dono());

        $this->get('/')->assertOk()->assertDontSee('href="'.route('senha.form').'"', false);
        $this->get('/senha')->assertNotFound();
        $this->put('/senha', [])->assertNotFound();
    });
});
