<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auditoria;
use App\Services\Sessoes;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Recuperação da senha de reserva enquanto o app não envia e-mail: gera uma senha temporária nova
 * (troca obrigatória no próximo uso) e derruba as sessões e os "lembrar de mim" da pessoa.
 * Roda por cron temporária, como o loja:criar-usuario.
 */
class NovaSenhaTemporaria extends Command
{
    protected $signature = 'loja:nova-senha-temporaria {email : E-mail de acesso}';

    protected $description = 'Gera uma senha temporária nova para a pessoa (troca obrigatória no próximo uso)';

    public function handle(): int
    {
        $pessoa = User::query()->where('email', Str::lower(trim($this->argument('email'))))->first();

        if ($pessoa === null || ! $pessoa->active) {
            $this->error('Nenhuma pessoa ativa com esse e-mail. Nada foi alterado.');

            return self::FAILURE;
        }

        $senha = Str::password(16, symbols: false);

        $pessoa->forceFill([
            'password' => $senha,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        Sessoes::encerrarTodas($pessoa);
        Auditoria::registrar('PASSWORD_CHANGED', 'users', $pessoa->getKey(), ['temporaria' => true]);

        $this->info('Senha temporária gerada; as sessões da pessoa foram encerradas.');
        $this->line("Senha temporária: {$senha}");
        $this->line('Agora: 1) exclua a cron; 2) apague este arquivo; 3) entre com essa senha e troque.');

        return self::SUCCESS;
    }
}
