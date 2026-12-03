<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| os comandos rodados por cron temporária (sem SSH): criar pessoa e nova senha temporária.
*/

uses(BancoDeTestes::class);

it('cria a pessoa com senha temporária e troca obrigatória', function () {
    $this->artisan('loja:criar-usuario', ['email' => ' Dono@Teste.Gestao.invalid ', 'nome' => 'Ana Teste', 'papel' => 'dono'])
        ->expectsOutputToContain('Senha temporária:')
        ->assertSuccessful();

    $dono = User::where('email', Pessoas::EMAIL_DONO)->first();
    expect($dono->role)->toBe('dono')
        ->and($dono->must_change_password)->toBeTrue()
        ->and($dono->active)->toBeTrue();
});

it('não cria duas vezes o mesmo e-mail (cron esquecida)', function () {
    Pessoas::dono();

    $this->artisan('loja:criar-usuario', ['email' => Pessoas::EMAIL_DONO, 'nome' => 'Outra', 'papel' => 'dono'])
        ->expectsOutputToContain('Já existe')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

it('recusa papel inventado e e-mail inválido', function () {
    $this->artisan('loja:criar-usuario', ['email' => 'x@teste.gestao.invalid', 'nome' => 'X', 'papel' => 'gerente'])->assertFailed();
    $this->artisan('loja:criar-usuario', ['email' => 'sem-arroba', 'nome' => 'X', 'papel' => 'dono'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('nova senha temporária: troca a senha, obriga a troca e derruba sessões e lembretes', function () {
    $dono = Pessoas::dono(['remember_token' => 'lembrete-antigo']);
    DB::table('sessions')->insert(['id' => 'sessao-antiga', 'user_id' => $dono->id, 'payload' => '', 'last_activity' => time()]);

    $this->artisan('loja:nova-senha-temporaria', ['email' => Pessoas::EMAIL_DONO])
        ->expectsOutputToContain('Senha temporária:')
        ->assertSuccessful();

    $dono->refresh();
    expect(Hash::check(Pessoas::SENHA, $dono->password))->toBeFalse()
        ->and($dono->must_change_password)->toBeTrue()
        ->and($dono->remember_token)->not->toBe('lembrete-antigo')
        ->and(DB::table('sessions')->where('user_id', $dono->id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'PASSWORD_CHANGED')->where('target_id', $dono->id)->first()->details)->toBe(['temporaria' => true]);
});

it('nova senha temporária: e-mail desconhecido ou pessoa desativada não muda nada', function () {
    Pessoas::dono(['active' => false]);

    $this->artisan('loja:nova-senha-temporaria', ['email' => Pessoas::EMAIL_DONO])->assertFailed();
    $this->artisan('loja:nova-senha-temporaria', ['email' => 'ninguem@teste.gestao.invalid'])->assertFailed();
});
