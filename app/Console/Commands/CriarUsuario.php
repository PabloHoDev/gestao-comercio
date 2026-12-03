<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria uma pessoa do painel (dono ou admin) com senha temporária. Sem cadastro aberto: é o único jeito.
 *
 * Sem SSH, roda por uma cron temporária que grava a saída num arquivo da pasta pessoal (fora da web):
 * a senha temporária aparece UMA vez lá. Depois: excluir a cron, apagar o arquivo, entrar e trocar a senha.
 * Recusa e-mail que já existe: uma cron esquecida não cria nada de novo.
 */
class CriarUsuario extends Command
{
    protected $signature = 'loja:criar-usuario
        {email : E-mail de acesso (o mesmo da conta do Google)}
        {nome : Nome (entre aspas)}
        {papel : dono ou admin}';

    protected $description = 'Cria uma pessoa do painel com senha temporária (troca obrigatória no 1º uso)';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $nome = trim($this->argument('nome'));
        $papel = Str::lower(trim($this->argument('papel')));

        $validacao = Validator::make(['email' => $email, 'nome' => $nome, 'papel' => $papel], [
            'email' => ['required', 'email', 'max:254'],
            'nome' => ['required', 'string', 'max:150'],
            'papel' => ['required', 'in:'.User::PAPEL_DONO.','.User::PAPEL_ADMIN],
        ]);

        if ($validacao->fails()) {
            $this->error('Dados inválidos: '.implode(' ', $validacao->errors()->all()));

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Já existe uma pessoa com esse e-mail. Nada foi criado (exclua a cron).');

            return self::FAILURE;
        }

        $senha = Str::password(16, symbols: false);

        (new User)->forceFill([
            'name' => $nome,
            'email' => $email,
            'role' => $papel,
            'password' => $senha,
            'must_change_password' => true,
        ])->save();

        $this->info("Pessoa criada ({$papel}).");
        $this->line("E-mail: {$email}");
        $this->line("Senha temporária: {$senha}");
        $this->line('Agora: 1) exclua a cron; 2) apague este arquivo; 3) entre com o Google ou com a senha (e troque a senha).');

        return self::SUCCESS;
    }
}
