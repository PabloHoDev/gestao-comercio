<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Modo demonstração (G3): a entrada pelo botão "Entrar na demonstração" é auditada como as outras entradas.
*/

return new class extends Migration
{
    public function up(): void
    {
        DB::table('audit_actions')->insertOrIgnore([['code' => 'LOGIN_DEMO', 'description' => 'Entrou na demonstração']]);
    }

    public function down(): void
    {
        // A ação fica: audit_actions não aceita DELETE e o histórico pode citá-la.
    }
};
