<?php

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| trocar a senha de reserva (obrigatório depois da senha temporária).
| A consulta de senha vazada (Have I Been Pwned) é simulada: nenhum teste sai para a internet.
*/

uses(BancoDeTestes::class);

/** Senhas que o serviço simulado diz que vazaram (vazio = nenhuma). */
$GLOBALS['senhasVazadas'] = [];

beforeEach(function () {
    config(['auth.senha_de_reserva' => true]); // a entrada com senha está desligada em produção; aqui testamos ela ligada
    $GLOBALS['senhasVazadas'] = [];
    Http::preventStrayRequests();
    // O serviço recebe os 5 primeiros caracteres do hash e devolve os finais dos hashes vazados.
    Http::fake(['api.pwnedpasswords.com/*' => fn () => Http::response(implode("\n", array_map(
        fn ($senha) => strtoupper(substr(sha1($senha), 5)).':10',
        $GLOBALS['senhasVazadas'],
    )))]);
});

function trocarSenha(string $atual = Pessoas::SENHA, string $nova = 'NovaSenha2026', ?string $confirmacao = null)
{
    return test()->put('/senha', ['senha_atual' => $atual, 'senha' => $nova, 'senha_confirmation' => $confirmacao ?? $nova]);
}

it('troca a senha, avisa e registra na auditoria', function () {
    $dono = Pessoas::dono();
    $this->actingAs($dono);

    trocarSenha()->assertRedirect('/')->assertSessionHas('status');

    expect(Hash::check('NovaSenha2026', $dono->refresh()->password))->toBeTrue()
        ->and(AuditLog::where('action', 'PASSWORD_CHANGED')->where('target_id', $dono->id)->exists())->toBeTrue();
});

it('pede a senha atual certa', function () {
    $this->actingAs(Pessoas::dono());

    trocarSenha('senha-errada-1')->assertSessionHasErrors(['senha_atual' => 'A senha atual não confere.']);
});

it('recusa senha fraca, sem número, diferente da confirmação ou igual à atual', function () {
    $this->actingAs(Pessoas::dono());

    trocarSenha(nova: 'curta1')->assertSessionHasErrors('senha');
    trocarSenha(nova: 'semnumeronenhum')->assertSessionHasErrors('senha');
    trocarSenha(nova: 'NovaSenha2026', confirmacao: 'OutraSenha2026')->assertSessionHasErrors('senha');
    trocarSenha(nova: Pessoas::SENHA)->assertSessionHasErrors('senha');
});

it('explica os erros em português (correção de 17/11/2026: aparecia "validation.confirmed")', function () {
    $this->actingAs(Pessoas::dono());

    trocarSenha(nova: 'NovaSenha2026', confirmacao: 'OutraSenha2026')->assertSessionHasErrors(['senha' => 'As duas senhas não são iguais.']);
    trocarSenha(nova: 'curta1')->assertSessionHasErrors(['senha' => 'A senha precisa ter pelo menos 8 caracteres.']);
    trocarSenha(nova: 'semnumeronenhum')->assertSessionHasErrors(['senha' => 'A senha precisa ter pelo menos um número.']);
    trocarSenha(nova: Pessoas::SENHA)->assertSessionHasErrors(['senha' => 'A senha nova precisa ser diferente da atual.']);
});

it('mostra a lista de requisitos que acompanha a digitação', function () {
    $this->actingAs(Pessoas::dono());

    $this->get('/senha')->assertOk()
        ->assertSee('x-data="senhaNova"', false)
        ->assertSee('De 8 a 64 caracteres')
        ->assertSee('As duas senhas iguais')
        ->assertSee('Mostrar as senhas');
});

it('recusa senha que já vazou na internet', function () {
    $GLOBALS['senhasVazadas'] = ['NovaSenha2026'];
    $this->actingAs(Pessoas::dono());

    trocarSenha()->assertSessionHasErrors('senha');
});

it('depois da senha temporária: a troca libera o painel', function () {
    $dono = Pessoas::dono(['must_change_password' => true]);
    $this->post('/entrar', ['email' => Pessoas::EMAIL_DONO, 'password' => Pessoas::SENHA]);
    $this->get('/')->assertRedirect('/senha');

    trocarSenha()->assertRedirect('/');

    $this->get('/')->assertOk();
    expect($dono->refresh()->must_change_password)->toBeFalse();
});

it('derruba os outros aparelhos: sessões e "lembrar de mim"', function () {
    $dono = Pessoas::dono(['remember_token' => 'lembrete-antigo']);
    DB::table('sessions')->insert([
        'id' => 'sessao-do-outro-celular', 'user_id' => $dono->id, 'payload' => '', 'last_activity' => time(),
    ]);
    $this->actingAs($dono);

    trocarSenha();

    expect(DB::table('sessions')->where('id', 'sessao-do-outro-celular')->exists())->toBeFalse()
        ->and($dono->refresh()->remember_token)->not->toBe('lembrete-antigo');
});

it('quem não entrou não chega na troca de senha', function () {
    $this->get('/senha')->assertRedirect('/entrar');
    $this->put('/senha', [])->assertRedirect('/entrar');
});
