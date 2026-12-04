<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Peça avulsa (E2): entrada de peça sem nota fiscal, registrada como uma nota interna da loja.
|
| - notas_fiscais.avulsa: 1 = nota interna, numerada pelo sistema (AV-001, AV-002…, uma sequência para a loja inteira);
|   0 = nota fiscal do fornecedor. Não muda depois de lançada.
| - O resto é igual à nota fiscal: as peças entram por nota_itens (mesmo estoque e custo), o caixa e o "Apagar" também.
| - Os triggers garantem: avulsa sempre com número AV-<algarismos>, nota fiscal nunca com número AV-…, número de
|   avulsa nunca repetido (nem de avulsa cancelada) e o tipo da nota nunca troca. A auditoria de criação diz se é avulsa.
| - Refaz notas_fiscais_bi/bu/ai (da A4 e das campanhas) com essas regras; o down volta às versões anteriores.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notas_fiscais', function (Blueprint $table) {
            $table->boolean('avulsa')->default(false)->after('numero');
            // A trava da numeração (SELECT … FOR UPDATE nas avulsas) usa este índice.
            $table->index(['avulsa', 'numero']);
        });

        $this->recriar($this->gatilhos(comAvulsa: true));
    }

    public function down(): void
    {
        $this->recriar($this->gatilhos(comAvulsa: false));

        Schema::table('notas_fiscais', function (Blueprint $table) {
            $table->dropIndex(['avulsa', 'numero']);
            $table->dropColumn('avulsa');
        });
    }

    /** @param  array<string, array{0: string, 1: string, 2: string}>  $gatilhos */
    private function recriar(array $gatilhos): void
    {
        foreach ($gatilhos as $nome => [$momento, $tabela, $corpo]) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
            DB::unprepared("CREATE TRIGGER {$nome} {$momento} ON {$tabela} FOR EACH ROW BEGIN\n{$corpo}\nEND");
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function gatilhos(bool $comAvulsa): array
    {
        $valida = [
            $this->texto('NEW.numero', 'O número da nota não pode ficar vazio'),
            "IF NEW.valor IS NULL OR NEW.valor < 0 THEN {$this->erro('O valor da nota não pode ser negativo')}; END IF;",
            "IF NEW.paga_por IS NULL OR NEW.paga_por NOT IN ('dono', 'loja') THEN {$this->erro('Quem pagou a nota: dono ou loja')}; END IF;",
        ];
        if ($comAvulsa) {
            $valida[] = "IF NEW.avulsa = 1 AND NEW.numero NOT REGEXP '^AV-[0-9]{3,}$' THEN {$this->erro('Peça avulsa: o número é AV- seguido de algarismos')}; END IF;";
            $valida[] = "IF NEW.avulsa = 0 AND UPPER(NEW.numero) LIKE 'AV-%' THEN {$this->erro('Número AV- é só da peça avulsa')}; END IF;";
        }

        $bi = [...$valida, 'SET NEW.criado_por = COALESCE(NEW.criado_por, @app_user_id);'];
        if ($comAvulsa) {
            $bi[] = "IF NEW.cancelada_em IS NOT NULL THEN {$this->erro('O registro nasce sem estorno ou cancelamento')}; END IF;";
            $bi[] = "IF NEW.avulsa = 1 AND EXISTS (SELECT 1 FROM notas_fiscais WHERE avulsa = 1 AND numero = NEW.numero) THEN
                {$this->erro('Este número de peça avulsa já foi usado')}; END IF;";
        }

        $bu = [
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;",
            "IF OLD.cancelada_em IS NOT NULL THEN {$this->erro('Registro estornado ou cancelado não pode ser alterado')}; END IF;",
            "IF NEW.cancelada_em IS NOT NULL THEN
                SET NEW.cancelada_em = UTC_TIMESTAMP();
                {$this->texto('NEW.motivo_cancelamento', 'Informe o motivo do estorno ou cancelamento')}
             END IF;",
        ];
        if ($comAvulsa) {
            $bu[] = "IF NEW.avulsa <> OLD.avulsa THEN {$this->erro('A nota não troca entre fiscal e avulsa')}; END IF;";
            $bu[] = "IF OLD.avulsa = 1 AND NEW.numero <> OLD.numero THEN {$this->erro('O número da peça avulsa não muda')}; END IF;";
        }
        $bu = [...$bu, ...$valida];

        $detalhes = $comAvulsa ? "JSON_OBJECT('avulsa', NEW.avulsa)" : 'JSON_OBJECT()';

        return [
            'notas_fiscais_bi' => ['BEFORE INSERT', 'notas_fiscais', implode("\n", $bi)],
            'notas_fiscais_bu' => ['BEFORE UPDATE', 'notas_fiscais', implode("\n", $bu)],
            'notas_fiscais_ai' => ['AFTER INSERT', 'notas_fiscais', $this->audita('NOTA_LANCADA', $detalhes)],
        ];
    }

    private function erro(string $mensagem): string
    {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensagem}'";
    }

    /** Quem, quando, origem e IP vêm do trigger audit_logs_bi. */
    private function audita(string $acao, string $detalhes): string
    {
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', 'notas_fiscais', NEW.id, {$detalhes});";
    }

    private function texto(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR TRIM({$campo}) = '' THEN {$this->erro($mensagem)}; END IF;";
    }
};
