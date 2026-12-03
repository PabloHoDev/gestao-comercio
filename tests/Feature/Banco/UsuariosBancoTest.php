<?php

use App\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Autor;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| proteções das pessoas e da auditoria no próprio banco (triggers), pelo usuário do app.
*/

uses(BancoDeTestes::class);

function ultimaAuditoria(string $acao): ?AuditLog
{
    return AuditLog::query()->where('action', $acao)->orderByDesc('id')->first();
}

it('audita a pessoa criada só com o papel (sem nome nem e-mail)', function () {
    $dono = Pessoas::dono();

    $evento = ultimaAuditoria('USER_CREATED');
    expect($evento->target_id)->toBe($dono->id)
        ->and($evento->details)->toBe(['role' => 'dono'])
        ->and(json_encode($evento->getAttributes()))->not->toContain('teste.gestao.invalid')
        ->and(json_encode($evento->getAttributes()))->not->toContain('Ana');
});

it('recusa papel fora de dono/admin', function () {
    expect(fn () => Pessoas::criar('x@teste.gestao.invalid', 'gerente'))
        ->toThrow(QueryException::class, 'Papel inválido');
});

it('recusa nome vazio e e-mail sem @', function () {
    expect(fn () => Pessoas::criar(extra: ['name' => '  ']))->toThrow(QueryException::class, 'O nome não pode ficar vazio');
    expect(fn () => Pessoas::criar('sem-arroba'))->toThrow(QueryException::class, 'E-mail inválido');
});

it('não deixa repetir e-mail, nem com maiúsculas', function () {
    Pessoas::dono();

    expect(fn () => Pessoas::criar(strtoupper(Pessoas::EMAIL_DONO)))->toThrow(QueryException::class);
});

it('ninguém é apagado', function () {
    $dono = Pessoas::dono();

    expect(fn () => DB::table('users')->where('id', $dono->id)->delete())
        ->toThrow(QueryException::class, 'Ninguém é apagado');
});

it('desativar marca a data, reativar limpa, e as duas coisas vão para a auditoria', function () {
    $dono = Pessoas::dono();
    Autor::como(Pessoas::admin()->id);

    DB::table('users')->where('id', $dono->id)->update(['active' => false]);
    expect(DB::table('users')->where('id', $dono->id)->value('deactivated_at'))->not->toBeNull()
        ->and(ultimaAuditoria('USER_DEACTIVATED')->target_id)->toBe($dono->id);

    DB::table('users')->where('id', $dono->id)->update(['active' => true]);
    expect(DB::table('users')->where('id', $dono->id)->value('deactivated_at'))->toBeNull()
        ->and(ultimaAuditoria('USER_REACTIVATED')->target_id)->toBe($dono->id);
});

it('audita troca de papel, de e-mail e o vínculo com o Google', function () {
    $dono = Pessoas::dono();

    DB::table('users')->where('id', $dono->id)->update(['role' => 'admin']);
    DB::table('users')->where('id', $dono->id)->update(['email' => 'outro@teste.gestao.invalid']);
    DB::table('users')->where('id', $dono->id)->update(['google_id' => '1234567890']);

    expect(ultimaAuditoria('USER_ROLE_CHANGED')->details)->toBe(['de' => 'dono', 'para' => 'admin'])
        ->and(ultimaAuditoria('EMAIL_CHANGED')->details)->toBe([])
        ->and(ultimaAuditoria('GOOGLE_LINKED')->details)->toBe(['vinculado' => true]);
});

it('não deixa trocar o id da pessoa', function () {
    $dono = Pessoas::dono();

    expect(fn () => DB::table('users')->where('id', $dono->id)->update(['id' => '00000000-0000-0000-0000-000000000000']))
        ->toThrow(QueryException::class, 'A coluna id não pode mudar');
});

it('grava quem agiu, de onde e o IP', function () {
    $equipe = Pessoas::admin();
    Autor::como($equipe->id, 'web', '203.0.113.7');

    $dono = Pessoas::dono();

    $evento = ultimaAuditoria('USER_CREATED');
    expect($evento->target_id)->toBe($dono->id)
        ->and($evento->actor_id)->toBe($equipe->id)
        ->and($evento->origin)->toBe('web')
        ->and($evento->ip)->toBe('203.0.113.7');
});

it('sem ninguém logado, o autor é o sistema', function () {
    Autor::sistema();
    Pessoas::dono();

    $evento = ultimaAuditoria('USER_CREATED');
    expect($evento->actor_id)->toBeNull()->and($evento->origin)->toBe('sistema');
});

it('a auditoria não pode ser alterada nem apagada', function () {
    Pessoas::dono();
    $id = ultimaAuditoria('USER_CREATED')->id;

    expect(fn () => DB::table('audit_logs')->where('id', $id)->update(['action' => 'LOGOUT']))
        ->toThrow(QueryException::class, 'A auditoria não pode ser alterada');
    expect(fn () => DB::table('audit_logs')->where('id', $id)->delete())
        ->toThrow(QueryException::class, 'A auditoria não pode ser apagada');
    expect(fn () => DB::table('audit_actions')->where('code', 'LOGOUT')->delete())
        ->toThrow(QueryException::class);
});

it('recusa origem de auditoria inventada', function () {
    Autor::como(null, 'hacker');

    expect(fn () => Pessoas::dono())->toThrow(QueryException::class, 'Origem da auditoria inválida');
});
