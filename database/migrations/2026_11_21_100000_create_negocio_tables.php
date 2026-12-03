<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| tabelas da loja: cadastros, estoque, vendas, recebimentos e caixa. Validação, autoria, auditoria e anti-DELETE ficam nos triggers (migration seguinte).
|
| Decisões que moldam o desenho:
| - Toda venda gera parcelas que somam o valor dela. "A receber" = parcelas − recebimentos, para qualquer forma:
|   à vista = 1 parcela no dia; crediário = n parcelas mensais da cliente; cartão = 1 parcela da MAQUININHA no
|   próximo dia útil (a maquininha paga a loja de uma vez; as parcelas do cartão são da cliente com o banco dela).
| - Estoque por código: entrou pelas notas (nota_itens) − ajustes (devolução, perda…) − itens vendidos.
|   A quantidade da nota nunca muda depois.
| - Ninguém é apagado: venda é cancelada, recebimento/lançamento/ajuste é estornado (com motivo), meta é desativada.
*/
return new class extends Migration
{
    public function up(): void
    {
        // ------------------------------------------------------------ cadastros
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome', 150)->unique();
            $table->string('tipo', 20)->default('pecas'); // pecas | embalagens | servicos | impostos | maquininha | outros
            $table->string('contato', 150)->nullable(); // nunca chave Pix de CPF (LGPD)
            $table->string('observacao', 500)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome', 150); // igual ao do Pix; sem unique (pode haver xará), o app avisa
            $table->string('whatsapp', 20)->nullable();
            $table->date('cliente_desde')->nullable();
            $table->string('preferencias', 500)->nullable();
            $table->string('observacoes', 1000)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->index('nome');
        });

        Schema::create('contas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome', 60)->unique();
            $table->string('tipo', 12); // loja | maquininha | dinheiro | pessoal
            $table->decimal('saldo_inicial', 12, 2)->default(0);
            $table->date('saldo_inicial_em')->nullable();
            $table->boolean('mistura_pf')->default(false); // 🚩 conta pessoal usada pela loja
            $table->boolean('ativa')->default(true);
            $table->unsignedTinyInteger('ordem')->default(0);
            $table->datetimes();
        });

        Schema::create('categorias_caixa', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nome', 80)->unique();
            $table->string('tipo', 13); // entrada | saida | transferencia
            $table->string('grupo', 40);
            $table->boolean('ativa')->default(true);
            $table->unsignedTinyInteger('ordem')->default(0);
            $table->datetimes();
        });

        Schema::create('parametros', function (Blueprint $table) {
            $table->string('chave', 40)->primary();
            $table->decimal('valor', 12, 4);
            $table->string('descricao', 200);
            $table->datetimes();
        });

        Schema::create('maquininha_faixas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('maquininha', 60);
            $table->decimal('faturamento_ate', 12, 2)->nullable(); // vazio = acima da faixa anterior
            $table->decimal('debito', 6, 4);
            $table->decimal('credito_1x', 6, 4);
            $table->decimal('credito_2x', 6, 4)->nullable(); // vazio = estimado pela taxa do 3x
            $table->decimal('credito_3x', 6, 4);
            $table->date('vigente_desde');
            $table->datetimes();
        });

        Schema::create('metas_mensais', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('mes')->unique(); // sempre o dia 1
            $table->decimal('valor', 12, 2);
            $table->string('motivo', 300)->nullable();
            $table->boolean('ativa')->default(true); // false = voltou à meta automática
            $table->foreignUuid('definido_por')->nullable()->constrained('users');
            $table->datetimes();
        });

        // ------------------------------------------------------------ estoque
        Schema::create('notas_fiscais', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('numero', 30);
            $table->foreignUuid('fornecedor_id')->constrained('fornecedores');
            $table->date('emissao');
            $table->decimal('valor', 12, 2);
            $table->string('forma_pagamento', 60)->nullable();
            $table->string('paga_por', 5)->default('loja'); // dono (investimento, fora do caixa) | loja
            $table->string('observacao', 500)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->unique(['fornecedor_id', 'numero']);
        });

        Schema::create('produtos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 30)->unique();
            $table->string('descricao', 200);
            $table->string('tipo', 12); // brincos | colares | pulseiras | conjuntos | aneis | pingentes | ...
            $table->decimal('preco_pix_manual', 12, 2)->nullable(); // vazio = preço sugerido pelo markup
            $table->string('observacao', 500)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->index('descricao');
        });

        Schema::create('nota_itens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nota_fiscal_id')->constrained('notas_fiscais');
            $table->foreignUuid('produto_id')->constrained('produtos');
            $table->unsignedInteger('quantidade'); // o que veio na nota; nunca muda depois
            $table->decimal('custo_unitario', 12, 2);
            $table->decimal('desconto', 12, 2)->default(0); // desconto da nota rateado na linha
            $table->datetimes();

            $table->unique(['nota_fiscal_id', 'produto_id']);
        });

        Schema::create('ajustes_estoque', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('produto_id')->constrained('produtos');
            $table->unsignedInteger('quantidade'); // saída do estoque
            $table->string('motivo', 22); // vendida_sem_registro | devolucao | perda | brinde
            $table->date('data');
            $table->foreignUuid('nota_fiscal_id')->nullable()->constrained('notas_fiscais'); // nota da devolução
            $table->string('observacao', 500)->nullable();
            $table->dateTime('estornado_em')->nullable();
            $table->string('motivo_estorno', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();
        });

        // ------------------------------------------------------------ vendas
        Schema::create('vendas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('numero')->unique(); // V001, V002… (mostrado com 3 dígitos)
            $table->foreignUuid('cliente_id')->constrained('clientes');
            $table->date('data_compra');
            $table->decimal('valor_bruto', 12, 2); // soma dos itens (ou digitado, venda sem peça)
            $table->decimal('desconto', 12, 2)->default(0);
            $table->decimal('valor', 12, 2); // = bruto − desconto: o que a cliente paga
            $table->string('forma', 17); // pix | dinheiro | debito | credito_vista | credito_parcelado | crediario
            $table->unsignedTinyInteger('parcelas'); // da cliente (no cartão, só informação)
            $table->date('primeiro_vencimento')->nullable(); // crediário
            $table->string('observacao', 1000)->nullable();
            $table->dateTime('cancelada_em')->nullable();
            $table->string('motivo_cancelamento', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->index('data_compra');
        });

        Schema::create('venda_itens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('venda_id')->constrained('vendas');
            $table->foreignUuid('produto_id')->nullable()->constrained('produtos'); // vazio = venda sem peça ligada
            $table->string('descricao', 200)->nullable(); // obrigatória quando não há peça
            $table->unsignedInteger('quantidade')->default(1);
            $table->decimal('preco_unitario', 12, 2); // preço praticado, gravado na venda
            $table->string('tabela_preco', 6); // pix | cartao
            $table->datetimes();
        });

        Schema::create('parcelas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('venda_id')->constrained('vendas');
            $table->unsignedTinyInteger('numero');
            $table->decimal('valor', 12, 2);
            $table->date('vencimento');
            $table->string('pagador', 10); // cliente | maquininha
            $table->datetimes();

            $table->unique(['venda_id', 'numero']);
            $table->index('vencimento');
        });

        Schema::create('recebimentos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('data'); // dia em que o dinheiro entrou
            $table->foreignUuid('cliente_id')->nullable()->constrained('clientes');
            $table->foreignUuid('venda_id')->nullable()->constrained('vendas'); // vazio = sem venda ligada (alerta)
            $table->foreignUuid('parcela_id')->nullable()->constrained('parcelas');
            $table->decimal('valor', 12, 2); // bruto; a taxa da maquininha vai como despesa no caixa
            $table->string('forma', 18); // pix | dinheiro | debito | credito | repasse_maquininha | outro
            $table->foreignUuid('conta_id')->constrained('contas');
            $table->string('observacao', 500)->nullable();
            $table->dateTime('estornado_em')->nullable();
            $table->string('motivo_estorno', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->index('data');
        });

        // ------------------------------------------------------------ caixa
        Schema::create('lancamentos_caixa', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('data'); // pago: dia do pagamento · a pagar: vencimento
            $table->string('descricao', 200);
            $table->foreignUuid('categoria_id')->constrained('categorias_caixa');
            $table->decimal('valor', 12, 2);
            $table->string('situacao', 7)->default('pago'); // pago | a_pagar
            $table->foreignUuid('conta_id')->nullable()->constrained('contas'); // obrigatória quando pago
            $table->foreignUuid('conta_destino_id')->nullable()->constrained('contas'); // só transferência
            $table->string('forma', 13)->nullable(); // pix | dinheiro | debito | credito | boleto | transferencia | outro
            $table->foreignUuid('fornecedor_id')->nullable()->constrained('fornecedores');
            $table->foreignUuid('nota_fiscal_id')->nullable()->constrained('notas_fiscais');
            $table->foreignUuid('recebimento_id')->nullable()->constrained('recebimentos'); // taxa do repasse
            $table->string('observacao', 500)->nullable();
            $table->dateTime('estornado_em')->nullable();
            $table->string('motivo_estorno', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();

            $table->index('data');
        });

        $this->dadosIniciais();
    }

    public function down(): void
    {
        foreach ([
            'lancamentos_caixa', 'recebimentos', 'parcelas', 'venda_itens', 'vendas',
            'ajustes_estoque', 'nota_itens', 'produtos', 'notas_fiscais',
            'metas_mensais', 'maquininha_faixas', 'parametros', 'categorias_caixa', 'contas', 'clientes', 'fornecedores',
        ] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    /** Contas, categorias, premissas e taxas de uma maquininha de exemplo. Valores de demonstração: a loja ajusta em Configurações. */
    private function dadosIniciais(): void
    {
        $agora = now('UTC')->format('Y-m-d H:i:s');
        $com = fn (array $linhas) => array_map(fn ($l) => $l + ['created_at' => $agora, 'updated_at' => $agora], $linhas);
        $uuid = fn () => (string) Str::uuid();

        DB::table('contas')->insert($com([
            ['id' => $uuid(), 'nome' => 'Conta da loja', 'tipo' => 'loja', 'mistura_pf' => false, 'ordem' => 1],
            ['id' => $uuid(), 'nome' => 'Maquininha', 'tipo' => 'maquininha', 'mistura_pf' => false, 'ordem' => 2],
            ['id' => $uuid(), 'nome' => 'Dinheiro em caixa', 'tipo' => 'dinheiro', 'mistura_pf' => false, 'ordem' => 3],
            ['id' => $uuid(), 'nome' => 'Conta pessoal', 'tipo' => 'pessoal', 'mistura_pf' => true, 'ordem' => 4],
        ]));

        $categorias = [
            ['➕ Aporte do dono', 'entrada', 'Aporte do dono'],
            ['💰 Outras entradas (não é venda)', 'entrada', 'Outras entradas'],
            ['📦 Compra de mercadoria (NF)', 'saida', 'Compra de mercadoria'],
            ['🎁 Embalagens e brindes', 'saida', 'Despesas variáveis'],
            ['💳 Taxas da maquininha', 'saida', 'Despesas variáveis'],
            ['🚚 Frete e entregas', 'saida', 'Despesas variáveis'],
            ['📣 Divulgação e anúncios', 'saida', 'Despesas variáveis'],
            ['🧾 Impostos (DAS / MEI)', 'saida', 'Impostos'],
            ['🏢 Despesas fixas', 'saida', 'Despesas fixas'],
            ['🔧 Outras despesas', 'saida', 'Despesas fixas'],
            ['👤 Retirada do dono', 'saida', 'Retirada do dono'],
            ['↩️ Reembolso ao dono', 'saida', 'Reembolso ao dono'],
            ['🔁 Transferência entre contas', 'transferencia', 'Transferência'],
        ];
        DB::table('categorias_caixa')->insert($com(array_map(
            fn ($c, $i) => ['id' => $uuid(), 'nome' => $c[0], 'tipo' => $c[1], 'grupo' => $c[2], 'ordem' => $i + 1],
            $categorias, array_keys($categorias)
        )));

        DB::table('parametros')->insert($com([
            ['chave' => 'acrescimo_cartao', 'valor' => 0.12, 'descricao' => 'Acréscimo no cartão de crédito e no crediário sobre o preço do Pix'],
            ['chave' => 'despesas_sem_cartao', 'valor' => 0.16, 'descricao' => 'Despesas sobre a venda sem a folga de cartão (lucro estimado)'],
            ['chave' => 'folga_cartao', 'valor' => 0.04, 'descricao' => 'Folga para taxa de cartão no markup'],
            ['chave' => 'impostos', 'valor' => 0.06, 'descricao' => 'Impostos sobre a venda (markup)'],
            ['chave' => 'operacao', 'valor' => 0.08, 'descricao' => 'Custo de operação sobre a venda (markup)'],
            ['chave' => 'garantia_trocas', 'valor' => 0.02, 'descricao' => 'Garantia e trocas sobre a venda (markup)'],
            ['chave' => 'lucro_ate_60', 'valor' => 0.30, 'descricao' => 'Lucro desejado: peça de custo até R$ 60,00'],
            ['chave' => 'lucro_ate_100', 'valor' => 0.25, 'descricao' => 'Lucro desejado: peça de custo de R$ 60,01 a R$ 100,00'],
            ['chave' => 'lucro_acima_100', 'valor' => 0.20, 'descricao' => 'Lucro desejado: peça de custo acima de R$ 100,00'],
            ['chave' => 'arredondamento', 'valor' => 10, 'descricao' => 'Preço sugerido: múltiplo de R$ 10 terminando em ,90'],
            ['chave' => 'reinvestir', 'valor' => 0.60, 'descricao' => 'Parte do lucro reinvestida em peças'],
            ['chave' => 'meta_crescimento', 'valor' => 0.08, 'descricao' => 'Meta de crescimento das vendas ao mês'],
            ['chave' => 'margem_alerta', 'valor' => 0.15, 'descricao' => 'Margem bruta abaixo disto acende o alerta vermelho'],
            ['chave' => 'repasse_dias_uteis', 'valor' => 1, 'descricao' => 'Dias úteis até a maquininha pagar a loja'],
        ]));

        // Maquininha de exemplo: taxas inventadas, no formato de faixas por faturamento do mês.
        $maquininha = 'Maquininha Exemplo';
        DB::table('maquininha_faixas')->insert($com(array_map(fn ($f) => [
            'id' => $uuid(), 'maquininha' => $maquininha, 'faturamento_ate' => $f[0], 'debito' => $f[1],
            'credito_1x' => $f[2], 'credito_2x' => $f[3], 'credito_3x' => $f[4], 'vigente_desde' => '2026-01-01',
        ], [
            [3000, 0.0159, 0.0349, 0.0899, 0.1049],
            [6000, 0.0139, 0.0319, null, 0.0849],
            [10000, 0.0129, 0.0299, null, 0.0749],
            [30000, 0.0119, 0.0289, null, 0.0649],
            [null, 0.0109, 0.0279, null, 0.0599],
        ])));
    }
};
