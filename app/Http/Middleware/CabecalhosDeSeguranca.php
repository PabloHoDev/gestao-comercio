<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em toda resposta (nada carregado de site externo).
 * Fontes, CSS e JS saem do próprio app (Vite). Em desenvolvimento, libera só o servidor do Vite.
 * O login com o Google (etapa A3) é por redirecionamento no servidor: não precisa liberar script do Google.
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        $vite = app()->isLocal() && Vite::isRunningHot()
            ? ' '.rtrim(file_get_contents(public_path('hot')), "/\n").' ws://localhost:5173 ws://127.0.0.1:5173'
            : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'".$vite,
            "style-src 'self'".$vite,
            "img-src 'self' data:",
            "font-src 'self'".$vite,
            "connect-src 'self'".$vite,
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);

        $resposta->headers->set('Content-Security-Policy', $csp);
        $resposta->headers->set('X-Content-Type-Options', 'nosniff');
        $resposta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $resposta->headers->set('X-Frame-Options', 'DENY');
        $resposta->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS: depois da 1ª visita com cadeado, o navegador nunca mais abre o app sem HTTPS (1 ano).
        if ($request->isSecure()) {
            $resposta->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $resposta;
    }
}
