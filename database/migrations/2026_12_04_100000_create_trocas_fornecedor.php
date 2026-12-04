<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Troca com o fornecedor (E3): uma peça de uma nota volta ao fornecedor e outra entra no lugar dela, ligada à mesma
| nota, sem mexer no caixa.
|
| - trocas_fornecedor: a nota, a peça que saiu (estava na nota), a peça que entrou, a quantidade e o custo unitário
|   da peça que entrou, que é o custo líquido da que voltou (troca de igual valor). A nota e as linhas dela não mudam.
| - O estoque conta a troca: a peça que saiu perde as unidades, a que entrou ganha (com o custo da troca).
| - Desfazer = estornar com motivo (a peça devolvida volta, a nova sai); depois disso a troca fica congelada.
| - Nota com troca ativa não pode ser apagada (trigger notas_fiscais_bu_troca, que roda depois do notas_fiscais_bu).
| - Auditoria (LGPD): só ids e quantidade.
*/
return new class extends Migration
{
    private const ACOES = [
        'TROCA_FORNECEDOR_LANCADA' => 'Troca com o fornecedor lançada',
        'TROCA_FORNECEDOR_ALTERADA' => 'Troca com o fornecedor alterada',
        'TROCA_FORNECEDOR_DESFEITA' => 'Troca com o fornecedor desfeita',
    ];

    public function up(): void
    {
        Schema::create('trocas_fornecedor', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nota_fiscal_id')->constrained('notas_fiscais');
            $table->foreignUuid('produto_saiu_id')->constrained('produtos'); // voltou ao fornecedor (estava na nota)
            $table->foreignUuid('produto_entrou_id')->constrained('produtos'); // entrou no lugar
            $table->unsignedInteger('quantidade');
            $table->decimal('custo_unitario', 12, 2); // custo líquido da peça que voltou
            $table->date('data');
            $table->string('observacao', 500)->nullable();
            $table->dateTime('estornado_em')->nullable();
            $table->string('motivo_estorno', 300)->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users');
            $table->datetimes();
        });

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
        Schema::dropIfExists('trocas_fornecedor');
        // As ações de auditoria ficam: o histórico pode citar trocas já lançadas.
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> momento, tabela e corpo (com FOLLOWS quando há) */
    private function gatilhos(): array
    {
        $valida = implode("\n", [
            "IF NEW.quantidade IS NULL OR NEW.quantidade <= 0 THEN {$this->erro('A quantidade da troca precisa ser maior que zero')}; END IF;",
            "IF NEW.custo_unitario IS NULL OR NEW.custo_unitario < 0 THEN {$this->erro('O custo da troca não pode ser negativo')}; END IF;",
            "IF NEW.produto_saiu_id = NEW.produto_entrou_id THEN {$this->erro('A peça que entra é outra, não a mesma que volta')}; END IF;",
            "IF NEW.data IS NULL THEN {$this->erro('Informe a data da troca')}; END IF;",
        ]);
        $detalhes = "JSON_OBJECT('nota_fiscal_id', NEW.nota_fiscal_id, 'produto_saiu_id', NEW.produto_saiu_id, 'produto_entrou_id', NEW.produto_entrou_id, 'quantidade', NEW.quantidade)";

        $g = [];
        $g['trocas_fornecedor_bi'] = ['BEFORE INSERT', 'trocas_fornecedor', $this->bloco([
            $valida,
            "IF NEW.estornado_em IS NOT NULL THEN {$this->erro('O registro nasce sem estorno ou cancelamento')}; END IF;",
            "IF (SELECT cancelada_em FROM notas_fiscais WHERE id = NEW.nota_fiscal_id) IS NOT NULL THEN {$this->erro('Nota apagada não recebe troca')}; END IF;",
            "IF NOT EXISTS (SELECT 1 FROM nota_itens WHERE nota_fiscal_id = NEW.nota_fiscal_id AND produto_id = NEW.produto_saiu_id) THEN
                {$this->erro('A peça que volta precisa ser desta nota')}; END IF;",
            'SET NEW.criado_por = COALESCE(NEW.criado_por, @app_user_id);',
        ])];
        $g['trocas_fornecedor_bu'] = ['BEFORE UPDATE', 'trocas_fornecedor', $this->bloco([
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;",
            "IF OLD.estornado_em IS NOT NULL THEN {$this->erro('Registro estornado ou cancelado não pode ser alterado')}; END IF;",
            "IF NEW.nota_fiscal_id <> OLD.nota_fiscal_id OR NEW.produto_saiu_id <> OLD.produto_saiu_id OR NEW.produto_entrou_id <> OLD.produto_entrou_id
                OR NEW.quantidade <> OLD.quantidade OR NEW.custo_unitario <> OLD.custo_unitario OR NEW.data <> OLD.data THEN
                {$this->erro('A troca não muda: desfaça e lance de novo')}; END IF;",
            "IF NEW.estornado_em IS NOT NULL THEN
                SET NEW.estornado_em = UTC_TIMESTAMP();
                {$this->texto('NEW.motivo_estorno', 'Informe o motivo do estorno ou cancelamento')}
             END IF;",
        ])];
        $g['trocas_fornecedor_bd'] = ['BEFORE DELETE', 'trocas_fornecedor', $this->bloco([$this->erro('Ninguém é apagado: desfaça a troca').';'])];
        $g['trocas_fornecedor_ai'] = ['AFTER INSERT', 'trocas_fornecedor', $this->bloco([$this->audita('TROCA_FORNECEDOR_LANCADA', $detalhes)])];
        $g['trocas_fornecedor_au'] = ['AFTER UPDATE', 'trocas_fornecedor', $this->bloco([
            "IF OLD.estornado_em IS NULL AND NEW.estornado_em IS NOT NULL THEN {$this->audita('TROCA_FORNECEDOR_DESFEITA', $detalhes)}
             ELSE {$this->audita('TROCA_FORNECEDOR_ALTERADA', $detalhes)} END IF;",
        ])];

        // Segundo BEFORE UPDATE da nota (MySQL 5.7 aceita vários, em ordem): nota com troca ativa não é apagada.
        $g['notas_fiscais_bu_troca'] = ['BEFORE UPDATE', 'notas_fiscais', 'FOLLOWS notas_fiscais_bu '.$this->bloco([
            "IF OLD.cancelada_em IS NULL AND NEW.cancelada_em IS NOT NULL
                AND EXISTS (SELECT 1 FROM trocas_fornecedor WHERE nota_fiscal_id = NEW.id AND estornado_em IS NULL) THEN
                {$this->erro('Nota com troca ativa: desfaça a troca antes de apagar a nota')}; END IF;",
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
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', 'trocas_fornecedor', NEW.id, {$detalhes});";
    }

    private function texto(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR TRIM({$campo}) = '' THEN {$this->erro($mensagem)}; END IF;";
    }
};
