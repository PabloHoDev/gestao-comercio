<?php

namespace App\Providers;

use App\Support\OrigemDaExecucao;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** "Lembrar de mim": 30 dias. */
    public const LEMBRAR_MINUTOS = 30 * 24 * 60;

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Senha de reserva: 8 a 64 caracteres, letras e números, recusa senha vazada (consulta anônima ao
        // Have I Been Pwned; se o serviço cair, não trava). Sem exigir símbolos, sem troca periódica.
        Password::defaults(fn () => Password::min(8)->max(64)->letters()->numbers()->uncompromised());

        $guarda = Auth::guard('web');
        if ($guarda instanceof SessionGuard) {
            $guarda->setRememberDuration(self::LEMBRAR_MINUTOS);
        }

        // O autor muda no meio da requisição em que a pessoa entra ou sai (o RegistraAutor já rodou).
        Event::listen(Login::class, fn (Login $evento) => DB::statement('SET @app_user_id = ?', [$evento->user->getAuthIdentifier()]));
        Event::listen(Logout::class, fn () => DB::statement('SET @app_user_id = NULL'));

        // Fora da web (comandos, cron), a auditoria registra a origem; na web quem faz isso é o RegistraAutor.
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            Event::listen(ConnectionEstablished::class, OrigemDaExecucao::ouvinte(OrigemDaExecucao::doConsole($_SERVER['argv'] ?? [])));
        }
    }
}
