<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| pessoas que entram no painel (dono e admin) e a auditoria.
| Validação, datas automáticas, auditoria e anti-DELETE ficam nos triggers (migration seguinte).
| Regra da auditoria: details NUNCA leva nome, e-mail, senha ou valor — só ids, papéis e status (LGPD).
*/
return new class extends Migration
{
    /** Ações auditadas. As próximas etapas acrescentam as delas por migration nova. */
    private const ACOES = [
        'USER_CREATED' => 'Pessoa cadastrada no painel',
        'USER_ROLE_CHANGED' => 'Papel da pessoa alterado',
        'USER_DEACTIVATED' => 'Pessoa desativada (perde o acesso)',
        'USER_REACTIVATED' => 'Pessoa reativada',
        'EMAIL_CHANGED' => 'E-mail de acesso alterado',
        'GOOGLE_LINKED' => 'Conta do Google vinculada à pessoa',
        'LOGIN_GOOGLE' => 'Entrou com o Google',
        'LOGIN_PASSWORD' => 'Entrou com e-mail e senha',
        'LOGIN_REFUSED' => 'Entrada recusada',
        'LOGIN_THROTTLED' => 'Freio de tentativas de entrada acionado',
        'LOGOUT' => 'Saiu do painel',
        'PASSWORD_CHANGED' => 'Senha alterada',
    ];

    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('email', 254)->unique(); // utf8mb4_unicode_ci: único sem diferenciar maiúsculas
            $table->string('google_id', 64)->nullable()->unique(); // gravado no 1º acesso pelo Google
            $table->string('role', 10); // dono | admin — nunca vem de formulário
            $table->string('password');
            $table->boolean('must_change_password')->default(false); // senha temporária: troca obrigatória
            $table->string('remember_token', 100)->nullable(); // "lembrar de mim" (30 dias)
            $table->boolean('active')->default(true);
            $table->dateTime('deactivated_at')->nullable();
            $table->datetimes();
        });

        Schema::create('audit_actions', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('description', 200);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id(); // exceção ao UUID : a sequência mostra a ordem dos eventos
            $table->dateTime('occurred_at')->useCurrent();
            $table->foreignUuid('actor_id')->nullable()->constrained('users'); // @app_user_id; vazio = sistema
            $table->string('origin', 10)->default('sistema'); // web | cron | console | sistema
            $table->string('ip', 45)->nullable();
            $table->string('action', 40);
            $table->string('target_table', 64)->nullable();
            $table->uuid('target_id')->nullable();
            $table->json('details');

            $table->foreign('action')->references('code')->on('audit_actions');
            $table->index('occurred_at');
        });

        DB::table('audit_actions')->insert(
            collect(self::ACOES)->map(fn ($descricao, $codigo) => ['code' => $codigo, 'description' => $descricao])->values()->all()
        );

        // A tabela de sessões nasceu com user_id numérico; as pessoas têm UUID.
        Schema::table('sessions', function (Blueprint $table) {
            $table->uuid('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('audit_actions');
        Schema::dropIfExists('users');
    }
};
