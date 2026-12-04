<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SessaoValida;
use App\Models\User;
use App\Services\Auditoria;
use App\Support\Demo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Entrar com e-mail e senha (reserva do Google) e sair. Regras:
 * freio de tentativas, mensagem única para não revelar quem existe, desativado não entra,
 * senha temporária obriga a troca, "lembrar de mim" por 30 dias.
 */
class SessaoController extends Controller
{
    /** Freio por e-mail + IP: 5 erros por minuto. */
    public const LIMITE_POR_EMAIL = 5;

    /** Freio por IP: 20 erros por hora, qualquer e-mail. */
    public const LIMITE_POR_IP = 20;

    public const ERRO_CREDENCIAIS = 'E-mail ou senha incorretos.';

    /** Hash de uma senha que não existe: compara mesmo sem pessoa, para o tempo de resposta não revelar se o e-mail existe. */
    private const HASH_FALSO = '$2y$12$6UDJrd0IP2kFImBSakOtG.JCSGtu0dAl46pa.aLb8DABmEP0dPelG';

    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('inicio');
        }

        return view('auth.entrar', ['senhaLigada' => self::senhaLigada(), 'googleLigado' => self::googleLigado(),
            'demonstracao' => Demo::ligada()]);
    }

    /** O botão do Google só aparece com as chaves do Google Cloud no .env. */
    public static function googleLigado(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::senhaLigada(), 404);

        $dados = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($dados['email']));
        $chaveEmail = 'login:'.hash('sha256', $email).'|'.$request->ip();
        $chaveIp = 'login-ip:'.$request->ip();

        $this->recusarSeFreado($chaveEmail, $chaveIp);

        $pessoa = User::where('email', $email)->first();
        $senhaCerta = Hash::check($dados['password'], $pessoa?->password ?? self::HASH_FALSO);

        if (! $pessoa || ! $senhaCerta) {
            $this->contarErro($chaveEmail, $chaveIp, $request->ip());

            throw ValidationException::withMessages(['email' => self::ERRO_CREDENCIAIS]);
        }

        RateLimiter::clear($chaveEmail);

        // Só depois da senha certa, para não revelar quem existe.
        if (! $pessoa->active) {
            Auditoria::registrar('LOGIN_REFUSED', 'users', $pessoa->getKey(), ['motivo' => 'desativada']);

            throw ValidationException::withMessages(['email' => SessaoValida::ACESSO_ENCERRADO]);
        }

        if (Hash::needsRehash($pessoa->password)) {
            $pessoa->forceFill(['password' => $dados['password']])->save();
        }

        // Senha temporária: entra só para trocar, e sem "lembrar de mim" (o lembrete pularia a troca).
        $temporaria = $pessoa->must_change_password;

        return self::concluirLogin($request, $pessoa, 'LOGIN_PASSWORD', lembrar: ! $temporaria && $request->boolean('lembrar'), trocarSenha: $temporaria);
    }

    /** A entrada com senha só existe quando ligada (config auth.senha_de_reserva / LOGIN_COM_SENHA). */
    public static function senhaLigada(): bool
    {
        return (bool) config('auth.senha_de_reserva');
    }

    /** Último passo de qualquer login (senha ou Google): sessão nova, auditoria, destino. */
    public static function concluirLogin(Request $request, User $pessoa, string $acao, bool $lembrar, bool $trocarSenha = false): RedirectResponse
    {
        Auth::login($pessoa, $lembrar);
        $request->session()->regenerate();
        Auditoria::registrar($acao, 'users', $pessoa->getKey(), ['lembrar' => $lembrar]);

        if ($trocarSenha) {
            $request->session()->put('trocar_senha', true);

            return redirect()->route('senha.form');
        }

        return redirect()->intended(route('inicio'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($pessoa = $request->user()) {
            Auditoria::registrar('LOGOUT', 'users', $pessoa->getKey());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('entrar.form');
    }

    private function recusarSeFreado(string $chaveEmail, string $chaveIp): void
    {
        foreach ([$chaveEmail => self::LIMITE_POR_EMAIL, $chaveIp => self::LIMITE_POR_IP] as $chave => $limite) {
            if (RateLimiter::tooManyAttempts($chave, $limite)) {
                $minutos = max(1, (int) ceil(RateLimiter::availableIn($chave) / 60));

                throw ValidationException::withMessages([
                    'email' => "Muitas tentativas. Aguarde {$minutos} ".($minutos === 1 ? 'minuto' : 'minutos').' e tente de novo.',
                ]);
            }
        }
    }

    private function contarErro(string $chaveEmail, string $chaveIp, ?string $ip): void
    {
        RateLimiter::hit($chaveEmail, 60);
        RateLimiter::hit($chaveIp, 3600);

        // No log, nunca o e-mail nem a senha.
        Log::warning('Login recusado', ['ip' => $ip]);

        // Auditoria só no momento em que o freio liga, não a cada tentativa barrada.
        foreach (['email+ip' => [$chaveEmail, self::LIMITE_POR_EMAIL], 'ip' => [$chaveIp, self::LIMITE_POR_IP]] as $tipo => [$chave, $limite]) {
            if (RateLimiter::attempts($chave) === $limite) {
                Auditoria::registrar('LOGIN_THROTTLED', detalhes: ['freio' => $tipo]);
            }
        }
    }
}
