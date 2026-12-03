<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SessaoValida;
use App\Models\User;
use App\Services\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Entrar com o Google (Socialite, fluxo pelo servidor: nenhum script do Google na página, a CSP continua rígida).
 * Só entra quem já está cadastrado e ativo, com e-mail verificado pelo Google. Nada é criado aqui
 * (sem cadastro automático). O google_id é gravado no 1º acesso e conferido nos seguintes.
 */
class GoogleController extends Controller
{
    public const SEM_ACESSO = 'Este e-mail não tem acesso ao painel.';

    public const FALHOU = 'Não foi possível entrar com o Google. Tente de novo.';

    public const NAO_CONFIGURADO = 'A entrada com o Google ainda não foi configurada. Fale com quem administra o sistema.';

    /** POST (com CSRF): manda para a escolha de conta do Google. Pelo Google, sempre "lembrar de mim" (uso no celular). */
    public function redirecionar(): RedirectResponse
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()->route('entrar.form')->withErrors(['email' => self::NAO_CONFIGURADO]);
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function retorno(Request $request): RedirectResponse
    {
        // A pessoa fechou a escolha de conta ou negou o acesso.
        if ($request->filled('error')) {
            return redirect()->route('entrar.form')->withErrors(['email' => self::FALHOU]);
        }

        try {
            $conta = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::warning('Retorno do Google recusado', ['erro' => $e::class]); // sem dado pessoal

            return redirect()->route('entrar.form')->withErrors(['email' => self::FALHOU]);
        }

        $email = Str::lower(trim((string) $conta->getEmail()));
        $verificado = filter_var($conta->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $pessoa = $email !== '' ? User::where('email', $email)->first() : null;

        if (! $verificado || $pessoa === null) {
            return $this->recusar(null, 'sem_acesso', self::SEM_ACESSO);
        }

        if (! $pessoa->active) {
            return $this->recusar($pessoa, 'desativada', SessaoValida::ACESSO_ENCERRADO);
        }

        // O e-mail é o mesmo, mas a conta do Google é outra (ex.: e-mail reaproveitado): não entra.
        if ($pessoa->google_id !== null && $pessoa->google_id !== (string) $conta->getId()) {
            return $this->recusar($pessoa, 'google_diferente', self::SEM_ACESSO);
        }

        if ($pessoa->google_id === null) {
            $pessoa->forceFill(['google_id' => (string) $conta->getId()])->save();
        }

        return SessaoController::concluirLogin($request, $pessoa, 'LOGIN_GOOGLE', lembrar: true);
    }

    private function recusar(?User $pessoa, string $motivo, string $mensagem): RedirectResponse
    {
        Auditoria::registrar('LOGIN_REFUSED', $pessoa ? 'users' : null, $pessoa?->getKey(), ['motivo' => $motivo, 'via' => 'google']);

        return redirect()->route('entrar.form')->withErrors(['email' => $mensagem]);
    }
}
