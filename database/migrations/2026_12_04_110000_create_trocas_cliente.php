<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Troca com a cliente (E4): a peça devolvida volta ao estoque, a nova sai, e a diferença de preço é acertada na hora
| no caixa. A venda original não muda.
|
| - trocas_cliente: a venda, a linha da venda (venda_item_id), a peça devolvida (a da linha), a peça nova, a quantidade,
|   os preços unitários (devolvida = o que a cliente pagou na linha; nova = preço do dia pela regra, na mesma tabela
|   Pix/cartão da linha) e a diferença = quantidade × (nova − devolvida), com sinal: positiva a cliente paga, negativa
|   a loja devolve.
| - lancamentos_caixa.troca_cliente_id: o lançamento da diferença (categorias "Troca com cliente: diferença recebida"
|   e "diferença devolvida"). Diferença zero não gera lançamento.
| - Desfazer = estornar com motivo (o lançamento é estornado junto pelo serviço); depois disso a troca fica congelada.
| - Venda com troca ativa não pode ser apagada (trigger vendas_bu_troca, que roda depois do vendas_bu).
| - Auditoria (LGPD): só ids e quantidade; nada da cliente.
*/
return new class extends Migration
{
    private const ACOES = [
        'TROCA_CLIENTE_LANCADA' => 'Troca com a cliente lançada',
        'TROCA_CLIENTE_ALTERADA' => 'Troca com a cliente alterada',
        'TROCA_CLIENTE_DESFEITA' => 'Troca com a cliente desfeita',
    ];

    public const CATEGORIA_RECEBIDA = '🔄 Troca com cliente: diferença recebida';

    public const CATEGORIA_DEVOLVIDA = '🔄 Troca com cliente: diferença devolvida';

    public function up(): void
    {
        Schema::create('trocas_cliente', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('venda_id')->constrained('vendas');
            $table->foreignUuid('venda_item_id')->constrained('venda_itens');
            $table->foreignUuid('produto_devolvido_id')->constrained('produtos');
            $table->foreignUuid('produto_novo_id')->constrained('produtos');
            $table->unsignedInteger('quantidade');
            $table->decimal('preco_devolvido', 12, 2); // unitário: o que a cliente pagou na linha da venda
            $table->decimal('preco_novo', 12, 2); // unitário: preço do dia pela regra, na mesma tabela da linha
            $table->string('tabela_preco', 6); // pix | cartao (a da linha da venda)
            $table->decimal('diferenca', 12, 2); // quantidade × (novo − devolvido): + a cliente paga, − a loja devolve
            $table->date('data');
            $table->string('observacao', 500)->nullable();
            $table->dateTime('estornado_em')->nullable();
            $table->string('motivo_estorno', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();
        });

        Schema::table('lancamentos_caixa', function (Blueprint $table) {
            $table->foreignUuid('troca_cliente_id')->nullable()->after('venda_id')->constrained('trocas_cliente');
        });

        $agora = now('UTC')->format('Y-m-d H:i:s');
        $ordem = (int) DB::table('categorias_caixa')->max('ordem');
        DB::table('categorias_caixa')->insert([
            ['id' => (string) Str::uuid(), 'nome' => self::CATEGORIA_RECEBIDA, 'tipo' => 'entrada', 'grupo' => 'Troca com cliente',
                'ordem' => $ordem + 1, 'created_at' => $agora, 'updated_at' => $agora],
            ['id' => (string) Str::uuid(), 'nome' => self::CATEGORIA_DEVOLVIDA, 'tipo' => 'saida', 'grupo' => 'Troca com cliente',
                'ordem' => $ordem + 2, 'created_at' => $agora, 'updated_at' => $agora],
        ]);

        DB::table('audit_actions')->insertOrIgnore(
            collect(self::ACOES)->map(fn ($d, $c) => ['code' => $c, 'description' => $d])->values()->all()
        );

        foreach ($this->gatilhos() as $nome => [$momento, $tabela, $corpo]) {
            DB::unprepared("CREATE TRIGGER {$nome} {$momento} ON {$tabela} FOR EACH ROW {$corpo}");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->gatilhos()) as $nome) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
        }
        Schema::table('lancamentos_caixa', fn (Blueprint $t) => $t->dropConstrainedForeignId('troca_cliente_id'));
        Schema::dropIfExists('trocas_cliente');
        // As categorias e as ações de auditoria ficam: o histórico pode citá-las.
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> momento, tabela e corpo (com FOLLOWS quando há) */
    private function gatilhos(): array
    {
        $valida = implode("\n", [
            "IF NEW.quantidade IS NULL OR NEW.quantidade <= 0 THEN {$this->erro('A quantidade da troca precisa ser maior que zero')}; END IF;",
            "IF NEW.preco_devolvido IS NULL OR NEW.preco_devolvido < 0 OR NEW.preco_novo IS NULL OR NEW.preco_novo < 0 THEN
                {$this->erro('Os preços da troca não podem ser negativos')}; END IF;",
            "IF NEW.diferenca IS NULL OR NEW.diferenca <> NEW.quantidade * (NEW.preco_novo - NEW.preco_devolvido) THEN
                {$this->erro('A diferença da troca é quantidade vezes (preço novo menos devolvido)')}; END IF;",
            "IF NEW.tabela_preco IS NULL OR NEW.tabela_preco NOT IN ('pix', 'cartao') THEN {$this->erro('Tabela de preço da troca: pix ou cartao')}; END IF;",
            "IF NEW.produto_devolvido_id = NEW.produto_novo_id THEN {$this->erro('A peça nova é outra, não a mesma que voltou')}; END IF;",
            "IF NEW.data IS NULL THEN {$this->erro('Informe a data da troca')}; END IF;",
        ]);
        $detalhes = "JSON_OBJECT('venda_id', NEW.venda_id, 'produto_devolvido_id', NEW.produto_devolvido_id, 'produto_novo_id', NEW.produto_novo_id, 'quantidade', NEW.quantidade)";

        $g = [];
        $g['trocas_cliente_bi'] = ['BEFORE INSERT', 'trocas_cliente', $this->bloco([
            $valida,
            "IF NEW.estornado_em IS NOT NULL THEN {$this->erro('O registro nasce sem estorno ou cancelamento')}; END IF;",
            "IF (SELECT cancelada_em FROM vendas WHERE id = NEW.venda_id) IS NOT NULL THEN {$this->erro('Venda apagada não recebe troca')}; END IF;",
            "IF NOT EXISTS (SELECT 1 FROM venda_itens WHERE id = NEW.venda_item_id AND venda_id = NEW.venda_id AND produto_id = NEW.produto_devolvido_id) THEN
                {$this->erro('A peça devolvida precisa ser desta venda')}; END IF;",
            'SET NEW.criado_por = COALESCE(NEW.criado_por, @app_user_id);',
        ])];
        $g['trocas_cliente_bu'] = ['BEFORE UPDATE', 'trocas_cliente', $this->bloco([
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;",
            "IF OLD.estornado_em IS NOT NULL THEN {$this->erro('Registro estornado ou cancelado não pode ser alterado')}; END IF;",
            "IF NEW.venda_id <> OLD.venda_id OR NEW.venda_item_id <> OLD.venda_item_id OR NEW.produto_devolvido_id <> OLD.produto_devolvido_id
                OR NEW.produto_novo_id <> OLD.produto_novo_id OR NEW.quantidade <> OLD.quantidade OR NEW.preco_devolvido <> OLD.preco_devolvido
                OR NEW.preco_novo <> OLD.preco_novo OR NEW.tabela_preco <> OLD.tabela_preco OR NEW.diferenca <> OLD.diferenca OR NEW.data <> OLD.data THEN
                {$this->erro('A troca não muda: desfaça e lance de novo')}; END IF;",
            "IF NEW.estornado_em IS NOT NULL THEN
                SET NEW.estornado_em = UTC_TIMESTAMP();
                {$this->texto('NEW.motivo_estorno', 'Informe o motivo do estorno ou cancelamento')}
             END IF;",
        ])];
        $g['trocas_cliente_bd'] = ['BEFORE DELETE', 'trocas_cliente', $this->bloco([$this->erro('Ninguém é apagado: desfaça a troca').';'])];
        $g['trocas_cliente_ai'] = ['AFTER INSERT', 'trocas_cliente', $this->bloco([$this->audita('TROCA_CLIENTE_LANCADA', $detalhes)])];
        $g['trocas_cliente_au'] = ['AFTER UPDATE', 'trocas_cliente', $this->bloco([
            "IF OLD.estornado_em IS NULL AND NEW.estornado_em IS NOT NULL THEN {$this->audita('TROCA_CLIENTE_DESFEITA', $detalhes)}
             ELSE {$this->audita('TROCA_CLIENTE_ALTERADA', $detalhes)} END IF;",
        ])];

        // Segundo BEFORE UPDATE da venda (MySQL 5.7 aceita vários, em ordem): venda com troca ativa não é apagada.
        $g['vendas_bu_troca'] = ['BEFORE UPDATE', 'vendas', 'FOLLOWS vendas_bu '.$this->bloco([
            "IF OLD.cancelada_em IS NULL AND NEW.cancelada_em IS NOT NULL
                AND EXISTS (SELECT 1 FROM trocas_cliente WHERE venda_id = NEW.id AND estornado_em IS NULL) THEN
                {$this->erro('Venda com troca ativa: desfaça a troca antes de apagar a venda')}; END IF;",
        ])];

        return $g;
    }

    /** @param  list<string>  $linhas */
    private function bloco(array $linhas): string
    {
        return "BEGIN\n".implode("\n", $linhas)."\nEND";
    }

    private function erro(string $mensagem): string
    {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensagem}'";
    }

    /** Quem, quando, origem e IP vêm do trigger audit_logs_bi. */
    private function audita(string $acao, string $detalhes): string
    {
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', 'trocas_cliente', NEW.id, {$detalhes});";
    }

    private function texto(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR TRIM({$campo}) = '' THEN {$this->erro($mensagem)}; END IF;";
    }
};
