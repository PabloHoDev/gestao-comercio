<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fornecedores: cadastro completo de quem fornece para a loja (peças, embalagens, serviços…).
|
| - cnpj ("00.000.000/0000-00"), whatsapp ("(11) 9 9999-9999"), email, site (site ou @instagram) e cidade: opcionais;
|   a tela mostra o que falta preencher. Dados de empresa (não de cliente): podem ir para o Git.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->string('cnpj', 18)->nullable()->after('tipo');
            $table->string('whatsapp', 20)->nullable()->after('cnpj');
            $table->string('email', 150)->nullable()->after('whatsapp');
            $table->string('site', 150)->nullable()->after('email');
            $table->string('cidade', 100)->nullable()->after('site');
        });

    }

    public function down(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->dropColumn(['cnpj', 'whatsapp', 'email', 'site', 'cidade']);
        });
    }
};
