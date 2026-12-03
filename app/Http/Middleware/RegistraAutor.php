<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diz ao banco quem está agindo em cada requisição: os triggers de auditoria leem as variáveis
 *
 * @app_user_id (quem), @app_origem (de onde) e @app_ip. Sem login, o autor fica vazio.
 * Vale porque as conexões persistentes estão desligadas: a variável morre com a requisição.
 */
class RegistraAutor
{
    public function handle(Request $request, Closure $next): Response
    {
        DB::statement('SET @app_user_id = ?, @app_origem = ?, @app_ip = ?', [
            $request->user()?->getKey(),
            'web',
            $request->ip(),
        ]);

        return $next($request);
    }
}
