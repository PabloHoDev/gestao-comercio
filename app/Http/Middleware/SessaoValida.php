<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confere a cada clique de quem está logado:
 * - pessoa desativada sai na hora ("Seu acesso foi encerrado."), lido do banco agora;
 * - quem entrou com a senha temporária só navega depois de trocá-la.
 */
class SessaoValida
{
    public const ACESSO_ENCERRADO = 'Seu acesso foi encerrado.';

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = Auth::user();

        if ($pessoa === null) {
            return $next($request);
        }

        $ativa = DB::table('users')->where('id', $pessoa->getKey())->where('active', true)->exists();

        if (! $ativa) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('entrar.form')->withErrors(['email' => self::ACESSO_ENCERRADO]);
        }

        if ($request->session()->get('trocar_senha') && ! $request->routeIs('senha.*', 'sair')) {
            return redirect()->route('senha.form');
        }

        return $next($request);
    }
}
