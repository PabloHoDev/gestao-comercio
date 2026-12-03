<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| triggers das campanhas e cancelamento de nota fiscal (mesmo modelo da A4: validar, autor, auditar, anti-DELETE).
| A auditoria nunca leva dado de cliente (só ids, datas e situação).
| Nota cancelada: fica congelada (sem volta) e não recebe itens; o estoque e o caixa deixam de contar a nota.
*/
return new class extends Migration
{
    private const ACOES = [
        'CAMPANHA_CRIADA' => 'Campanha criada',
        'CAMPANHA_ALTERADA' => 'Campanha alterada',
        'CAMPANHA_ENCERRADA' => 'Campanha encerrada',
        'CAMPANHA_PECA_ALTERADA' => 'Preço de peça da campanha alterado',
        'NOTA_CANCELADA' => 'Nota fiscal cancelada',
    ];

    public function up(): void
    {
        DB::table('audit_actions')->insertOrIgnore(
            collect(self::ACOES)->map(fn ($d, $c) => ['code' => $c, 'description' => $d])->values()->all()
        );

        // A4 criou estes três; voltam com o cancelamento da nota.
        foreach (['notas_fiscais_bu', 'notas_fiscais_au', 'nota_itens_bi'] as $nome) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
        }

        foreach ($this->gatilhos() as $nome => [$momento, $tabela, $corpo]) {
            DB::unprepared("CREATE TRIGGER {$nome} {$momento} ON {$tabela} FOR EACH ROW BEGIN\n{$corpo}\nEND");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->gatilhos()) as $nome) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
        }
        // Sem recriar as versões antigas de notas_fiscais_bu/au e nota_itens_bi: rodar a A4 de novo para voltar.
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function gatilhos(): array
    {
        $g = [];

        // ---------------------------------------------------------------- campanhas
        $valida = implode("\n", [
            $this->texto('NEW.nome', 'O nome da campanha não pode ficar vazio'),
            "IF NEW.inicio IS NULL OR NEW.fim IS NULL OR NEW.fim < NEW.inicio THEN {$this->erro('A campanha termina depois de começar')}; END IF;",
            "IF NEW.desconto_pix IS NULL OR NEW.desconto_pix < 0 OR NEW.desconto_pix >= 1 THEN {$this->erro('Desconto da campanha fora de 0% a 100%')}; END IF;",
            "IF NEW.parcelas_max NOT BETWEEN 1 AND 6 THEN {$this->erro('Campanha: de 1 a 6 parcelas no cartão')}; END IF;",
            "IF NEW.entrega_gratis_acima IS NOT NULL AND NEW.entrega_gratis_acima < 0 THEN {$this->erro('Valor da entrega grátis inválido')}; END IF;",
        ]);
        $detalhes = "JSON_OBJECT('inicio', NEW.inicio, 'fim', NEW.fim)";

        $g['campanhas_bi'] = ['BEFORE INSERT', 'campanhas', implode("\n", [
            $valida,
            "IF NEW.encerrada_em IS NOT NULL THEN {$this->erro('A campanha nasce sem encerramento')}; END IF;",
            'SET NEW.criado_por = COALESCE(NEW.criado_por, @app_user_id);',
        ])];
        $g['campanhas_bu'] = ['BEFORE UPDATE', 'campanhas', implode("\n", [
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;",
            "IF OLD.encerrada_em IS NOT NULL THEN {$this->erro('Campanha encerrada não pode ser alterada')}; END IF;",
            "IF NEW.encerrada_em IS NOT NULL THEN
                SET NEW.encerrada_em = UTC_TIMESTAMP();
                {$this->texto('NEW.motivo_encerramento', 'Informe o motivo do encerramento')}
             END IF;",
            $valida,
        ])];
        $g['campanhas_bd'] = ['BEFORE DELETE', 'campanhas', $this->erro('Ninguém é apagado: a campanha termina pela data ou é encerrada').';'];
        $g['campanhas_ai'] = ['AFTER INSERT', 'campanhas', $this->audita('CAMPANHA_CRIADA', 'campanhas', $detalhes)];
        $g['campanhas_au'] = ['AFTER UPDATE', 'campanhas', "IF OLD.encerrada_em IS NULL AND NEW.encerrada_em IS NOT NULL THEN
            {$this->audita('CAMPANHA_ENCERRADA', 'campanhas', $detalhes)}
            ELSE {$this->audita('CAMPANHA_ALTERADA', 'campanhas', $detalhes)} END IF;"];

        $validaPeca = implode("\n", [
            "IF NEW.preco_de IS NULL OR NEW.preco_de <= 0 OR NEW.preco_pix IS NULL OR NEW.preco_pix <= 0
                OR NEW.preco_cartao IS NULL OR NEW.preco_cartao <= 0 THEN {$this->erro('Os preços da campanha precisam ser maiores que zero')}; END IF;",
            "IF NEW.preco_pix > NEW.preco_de THEN {$this->erro('O Pix da campanha não pode passar do preço de')}; END IF;",
            "IF (SELECT encerrada_em FROM campanhas WHERE id = NEW.campanha_id) IS NOT NULL THEN {$this->erro('Campanha encerrada não muda')}; END IF;",
        ]);
        $g['campanha_pecas_bi'] = ['BEFORE INSERT', 'campanha_pecas', $validaPeca];
        $g['campanha_pecas_bu'] = ['BEFORE UPDATE', 'campanha_pecas', implode("\n", [
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NEW.campanha_id <> OLD.campanha_id OR NEW.produto_id <> OLD.produto_id THEN {$this->erro('A peça não troca de campanha')}; END IF;",
            $validaPeca,
        ])];
        $g['campanha_pecas_bd'] = ['BEFORE DELETE', 'campanha_pecas', $this->erro('Ninguém é apagado: a peça fica no histórico da campanha').';'];
        $g['campanha_pecas_au'] = ['AFTER UPDATE', 'campanha_pecas',
            $this->audita('CAMPANHA_PECA_ALTERADA', 'campanha_pecas', "JSON_OBJECT('campanha_id', NEW.campanha_id, 'produto_id', NEW.produto_id)")];

        // ---------------------------------------------------------------- nota fiscal com cancelamento
        $g['notas_fiscais_bu'] = ['BEFORE UPDATE', 'notas_fiscais', implode("\n", [
            "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
            "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;",
            "IF OLD.cancelada_em IS NOT NULL THEN {$this->erro('Registro estornado ou cancelado não pode ser alterado')}; END IF;",
            "IF NEW.cancelada_em IS NOT NULL THEN
                SET NEW.cancelada_em = UTC_TIMESTAMP();
                {$this->texto('NEW.motivo_cancelamento', 'Informe o motivo do estorno ou cancelamento')}
             END IF;",
            $this->texto('NEW.numero', 'O número da nota não pode ficar vazio'),
            "IF NEW.valor IS NULL OR NEW.valor < 0 THEN {$this->erro('O valor da nota não pode ser negativo')}; END IF;",
            "IF NEW.paga_por IS NULL OR NEW.paga_por NOT IN ('dono', 'loja') THEN {$this->erro('Quem pagou a nota: dono ou loja')}; END IF;",
        ])];
        $g['notas_fiscais_au'] = ['AFTER UPDATE', 'notas_fiscais', "IF OLD.cancelada_em IS NULL AND NEW.cancelada_em IS NOT NULL THEN
            {$this->audita('NOTA_CANCELADA', 'notas_fiscais', 'JSON_OBJECT()')}
            ELSE {$this->audita('NOTA_ALTERADA', 'notas_fiscais', 'JSON_OBJECT()')} END IF;"];
        $g['nota_itens_bi'] = ['BEFORE INSERT', 'nota_itens', implode("\n", [
            "IF NEW.quantidade IS NULL OR NEW.quantidade <= 0 THEN {$this->erro('A quantidade da nota precisa ser maior que zero')}; END IF;",
            "IF NEW.custo_unitario IS NULL OR NEW.custo_unitario < 0 THEN {$this->erro('O custo da peça não pode ser negativo')}; END IF;",
            "IF NEW.desconto < 0 OR NEW.desconto > NEW.quantidade * NEW.custo_unitario THEN {$this->erro('Desconto da linha inválido')}; END IF;",
            "IF (SELECT cancelada_em FROM notas_fiscais WHERE id = NEW.nota_fiscal_id) IS NOT NULL THEN {$this->erro('Nota cancelada não recebe peças')}; END IF;",
        ])];

        return $g;
    }

    private function erro(string $mensagem): string
    {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensagem}'";
    }

    private function audita(string $acao, string $tabela, string $detalhes): string
    {
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', '{$tabela}', NEW.id, {$detalhes});";
    }

    private function texto(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR TRIM({$campo}) = '' THEN {$this->erro($mensagem)}; END IF;";
    }
};
