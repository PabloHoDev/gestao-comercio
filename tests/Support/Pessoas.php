<?php

namespace Tests\Support;

use App\Models\User;

/**
 * Pessoas fictícias para os testes (e-mails no domínio reservado .invalid; nunca os e-mails reais).
 * Senha de todas: "senha-de-teste-1".
 */
final class Pessoas
{
    public const SENHA = 'senha-de-teste-1';

    public const EMAIL_DONO = 'dono@teste.gestao.invalid';

    public const EMAIL_ADMIN = 'equipe@teste.gestao.invalid';

    /** @param  array<string, mixed>  $extra */
    public static function criar(string $email = self::EMAIL_DONO, string $papel = User::PAPEL_DONO, array $extra = []): User
    {
        $pessoa = new User;
        $pessoa->forceFill(array_merge([
            'name' => $papel === User::PAPEL_DONO ? 'Ana Teste' : 'Equipe Teste',
            'email' => $email,
            'role' => $papel,
            'password' => self::SENHA,
        ], $extra))->save();

        return $pessoa->refresh();
    }

    public static function dono(array $extra = []): User
    {
        return self::criar(extra: $extra);
    }

    public static function admin(array $extra = []): User
    {
        return self::criar(self::EMAIL_ADMIN, User::PAPEL_ADMIN, $extra);
    }
}
