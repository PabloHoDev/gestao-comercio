<?php

namespace App\Services\Loja;

use DomainException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Regra da loja que impede a operação. A mensagem vai direto para a tela (português, sem dado de cliente).
 * Os triggers do banco recusam com SQLSTATE 45000; esta classe traduz essa recusa para a mesma mensagem.
 */
final class Recusa extends DomainException
{
    /** Erro do trigger (45000) vira Recusa com a mensagem dele; outro erro segue como está. */
    public static function doBanco(Throwable $e): Throwable
    {
        if ($e instanceof QueryException && ($e->errorInfo[0] ?? null) === '45000') {
            return new self((string) ($e->errorInfo[2] ?? 'O banco recusou a operação.'), previous: $e);
        }

        return $e;
    }
}
