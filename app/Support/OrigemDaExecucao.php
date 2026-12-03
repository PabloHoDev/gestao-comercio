<?php

namespace App\Support;

use Illuminate\Database\Events\ConnectionEstablished;

/**
 * Origem gravada na auditoria quando o app roda fora da web:
 * "cron" para as tarefas agendadas, "console" para os demais comandos (deploy, artisan à mão).
 */
final class OrigemDaExecucao
{
    private static bool $marcando = false;

    /** @param  list<string>  $argv */
    public static function doConsole(array $argv): string
    {
        return in_array($argv[1] ?? null, ['schedule:run', 'schedule:work', 'schedule:test'], true) ? 'cron' : 'console';
    }

    /**
     * Ouvinte do ConnectionEstablished: marca a origem na conexão recém-criada.
     *
     * A trava evita um laço: se a conexão falha (ex.: senha errada), o Laravel tenta reconectar,
     * a reconexão dispara o evento de novo e, sem trava, o ouvinte repetiria a consulta para sempre
     * até estourar a memória, sem mostrar o erro (incidente de 14/10/2026: deploy parado em
     * manutenção sem mensagem). Com a trava, o erro verdadeiro ("Access denied…") sobe normalmente.
     */
    public static function ouvinte(string $origem): \Closure
    {
        return function (ConnectionEstablished $evento) use ($origem) {
            if (self::$marcando) {
                return;
            }

            self::$marcando = true;

            try {
                $evento->connection->statement('SET @app_origem = ?', [$origem]);
            } finally {
                self::$marcando = false;
            }
        };
    }
}
