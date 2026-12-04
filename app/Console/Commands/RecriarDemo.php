<?php

namespace App\Console\Commands;

use App\Services\Demo\DadosDeDemonstracao;
use Illuminate\Console\Command;

/**
 * Apaga o banco e grava a loja fictícia de demonstração (seis meses até hoje).
 *
 * Duas travas: só roda com LOJA_DEMO=true no .env, e com APP_ENV=production pede --force.
 * As pessoas também são apagadas; a da demonstração volta junto (entrada pelo botão "Entrar na demonstração").
 * Agendado toda madrugada às 04:00 quando LOJA_DEMO=true (routes/console.php).
 */
class RecriarDemo extends Command
{
    protected $signature = 'demo:recriar {--force : Roda mesmo com APP_ENV=production (o ambiente da demonstração no ar)}';

    protected $description = 'Apaga o banco e grava os dados fictícios de demonstração (só com LOJA_DEMO=true)';

    public function handle(): int
    {
        if (! config('loja.demo')) {
            $this->error('Desligado: este comando apaga o banco. Ele só roda com LOJA_DEMO=true no .env, no ambiente da demonstração.');

            return self::FAILURE;
        }
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error('APP_ENV=production: confirme com --force que este é o banco da demonstração.');

            return self::FAILURE;
        }

        $this->info('Recriando as tabelas (usuário das migrations)…');
        $codigo = $this->call('migrate:fresh', ['--database' => 'migra', '--force' => true]);
        if ($codigo !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->info('Gravando a loja de demonstração…');
        $resumo = DadosDeDemonstracao::semear();
        $this->table(['Tabela', 'Registros'], collect($resumo)->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->info('Pronto. Entre pelo botão "Entrar na demonstração" (as outras pessoas foram apagadas junto).');

        return self::SUCCESS;
    }
}
