<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Define quem está agindo (@app_user_id, @app_origem, @app_ip).
 * Os triggers de auditoria leem estas variáveis da conexão do app.
 */
final class Autor
{
    public static function como(?string $pessoa, string $origem = 'web', ?string $ip = null): void
    {
        DB::statement('SET @app_user_id = ?, @app_origem = ?, @app_ip = ?', [$pessoa, $origem, $ip]);
    }

    /** Ação do servidor sem ninguém logado: autor vazio = "sistema". */
    public static function sistema(): void
    {
        DB::statement('SET @app_user_id = NULL, @app_origem = NULL, @app_ip = NULL');
    }
}
