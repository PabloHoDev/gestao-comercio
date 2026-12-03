<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| foto da peça.
|
| - produtos.foto: nome do arquivo enviado pelo app (gerado pelo servidor, ex.: "0193….webp"), guardado fora da
|   pasta pública (storage/app/private/pecas) e servido só para quem está logado. Vazio = usa a foto do site da loja
|   pela referência (resources/fotos-site/lu-xxx-1.webp), se houver. Trocar a foto grava o nome novo (auditado como
|   alteração da peça); o arquivo antigo fica guardado.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produtos', function (Blueprint $table) {
            $table->string('foto', 60)->nullable()->after('ref_site');
        });
    }

    public function down(): void
    {
        Schema::table('produtos', function (Blueprint $table) {
            $table->dropColumn('foto');
        });
    }
};
