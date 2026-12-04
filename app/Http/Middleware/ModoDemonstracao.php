<?php

namespace App\Http\Middleware;

use App\Support\Demo;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Na demonstração (LOJA_DEMO=true): recusa as rotas de Demo::BLOQUEADAS com um aviso e limita as gravações por IP.
 * Fora dela, não faz nada.
 */
class ModoDemonstracao
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Demo::ligada()) {
            return $next($request);
        }

        $acao = Demo::BLOQUEADAS[$request->route()?->getName() ?? ''] ?? null;
        if ($acao !== null) {
            $aviso = ['geral' => "Na demonstração não dá para {$acao}. O resto do app está liberado."];

            return $request->isMethodSafe() ? redirect()->route('inicio')->withErrors($aviso) : back()->withErrors($aviso);
        }
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $chave = 'demo-gravacoes:'.$request->ip();
        if (RateLimiter::tooManyAttempts($chave, Demo::GRAVACOES_POR_MINUTO)) {
            return back()->withInput()->withErrors(['geral' => 'Muitas gravações seguidas na demonstração. Espere um minuto e tente de novo.']);
        }
        RateLimiter::hit($chave, 60);

        return $next($request);
    }
}
