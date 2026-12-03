<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Campanhas e o que falta para lançar e corrigir pelo celular.
|
| - campanhas + campanha_pecas: preço da campanha por peça, com vigência por data (a campanha acaba sozinha no fim;
|   nada é apagado). A loja cria as campanhas; os dados de demonstração trazem uma de exemplo.
| - vendas.campanha_id: a venda feita na campanha.
| - produtos.ref_site: referência da peça no site da loja (LU-003…), como o pedido chega pelo WhatsApp.
| - lancamentos_caixa.venda_id: custo da entrega (ou outra despesa) ligado à venda, sem contar o dinheiro duas vezes.
| - notas_fiscais.cancelada_em: nota lançada errada sai do estoque e do caixa ("Apagar" na tela = cancelar com motivo).
| - parametros.desconto_promocao: desconto da promoção comum, fora das campanhas.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campanhas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome', 100)->unique();
            $table->date('inicio'); // dia da loja (horário de Brasília)
            $table->date('fim'); // último dia, inclusive
            $table->decimal('desconto_pix', 6, 4); // 0,15 = 15% sobre o preço "de"
            $table->unsignedTinyInteger('parcelas_max')->default(3); // cartão sem juros em todas as peças da campanha
            $table->boolean('leve2_entrega_gratis')->default(false);
            $table->decimal('entrega_gratis_acima', 12, 2)->nullable(); // compra acima disto: entrega grátis
            $table->string('observacao', 1000)->nullable();
            $table->dateTime('encerrada_em')->nullable(); // encerrar antes do fim (com motivo); sem volta
            $table->string('motivo_encerramento', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();
        });

        Schema::create('campanha_pecas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campanha_id')->constrained('campanhas');
            $table->foreignUuid('produto_id')->constrained('produtos');
            $table->decimal('preco_de', 12, 2); // o menor preço que a cliente já viu (riscado nas artes)
            $table->decimal('preco_pix', 12, 2);
            $table->decimal('preco_cartao', 12, 2); // até campanhas.parcelas_max sem juros
            $table->datetimes();

            $table->unique(['campanha_id', 'produto_id']);
        });

        Schema::table('vendas', function (Blueprint $table) {
            $table->foreignUuid('campanha_id')->nullable()->after('observacao')->constrained('campanhas');
        });

        Schema::table('produtos', function (Blueprint $table) {
            $table->string('ref_site', 10)->nullable()->unique()->after('codigo');
        });

        Schema::table('lancamentos_caixa', function (Blueprint $table) {
            $table->foreignUuid('venda_id')->nullable()->after('recebimento_id')->constrained('vendas');
        });

        Schema::table('notas_fiscais', function (Blueprint $table) {
            $table->dateTime('cancelada_em')->nullable()->after('observacao');
            $table->string('motivo_cancelamento', 300)->nullable()->after('cancelada_em');
        });

        $agora = now('UTC')->format('Y-m-d H:i:s');

        DB::table('parametros')->insert([
            'chave' => 'desconto_promocao', 'valor' => 0.05,
            'descricao' => 'Desconto da promoção comum no Pix (fora das campanhas)',
            'created_at' => $agora, 'updated_at' => $agora,
        ]);
    }

    public function down(): void
    {
        Schema::table('notas_fiscais', fn (Blueprint $t) => $t->dropColumn(['cancelada_em', 'motivo_cancelamento']));
        Schema::table('lancamentos_caixa', fn (Blueprint $t) => $t->dropConstrainedForeignId('venda_id'));
        Schema::table('produtos', fn (Blueprint $t) => $t->dropColumn('ref_site'));
        Schema::table('vendas', fn (Blueprint $t) => $t->dropConstrainedForeignId('campanha_id'));
        Schema::dropIfExists('campanha_pecas');
        Schema::dropIfExists('campanhas');
        // A premissa fica: parametros não aceita DELETE.
    }
};
