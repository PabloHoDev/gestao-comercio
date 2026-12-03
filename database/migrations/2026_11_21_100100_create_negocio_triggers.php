<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| triggers das tabelas da loja (mesmo modelo da A3).
| Só proteção: validar, preencher o autor (@app_user_id), auditar e impedir DELETE. Cálculos ficam nos serviços PHP.
| Nome: <tabela>_<b|a><i|u|d>.
| Auditoria (LGPD): details nunca leva nome, contato, observação ou valor de cliente; só ids, números e situação.
| Estorno e cancelamento não voltam atrás, e o registro estornado/cancelado fica congelado.
*/
return new class extends Migration
{
    private const ACOES = [
        'FORNECEDOR_CRIADO' => 'Fornecedor cadastrado',
        'FORNECEDOR_ALTERADO' => 'Fornecedor alterado',
        'CLIENTE_CRIADA' => 'Cliente cadastrada',
        'CLIENTE_ALTERADA' => 'Cliente alterada',
        'CONTA_CRIADA' => 'Conta cadastrada',
        'CONTA_ALTERADA' => 'Conta alterada',
        'CATEGORIA_CRIADA' => 'Categoria do caixa cadastrada',
        'CATEGORIA_ALTERADA' => 'Categoria do caixa alterada',
        'PARAMETRO_ALTERADO' => 'Premissa alterada',
        'TAXA_MAQUININHA_CRIADA' => 'Faixa de taxa da maquininha cadastrada',
        'TAXA_MAQUININHA_ALTERADA' => 'Faixa de taxa da maquininha alterada',
        'META_DEFINIDA' => 'Meta do mês definida',
        'META_ALTERADA' => 'Meta do mês alterada',
        'NOTA_LANCADA' => 'Nota fiscal lançada',
        'NOTA_ALTERADA' => 'Nota fiscal alterada',
        'NOTA_ITEM_ALTERADO' => 'Item de nota fiscal alterado',
        'PRODUTO_CRIADO' => 'Peça cadastrada',
        'PRODUTO_ALTERADO' => 'Peça alterada',
        'AJUSTE_ESTOQUE_LANCADO' => 'Ajuste de estoque lançado',
        'AJUSTE_ESTOQUE_ALTERADO' => 'Ajuste de estoque alterado',
        'AJUSTE_ESTOQUE_ESTORNADO' => 'Ajuste de estoque estornado',
        'VENDA_REGISTRADA' => 'Venda registrada',
        'VENDA_ALTERADA' => 'Venda alterada',
        'VENDA_CANCELADA' => 'Venda cancelada',
        'VENDA_ITEM_ALTERADO' => 'Item de venda alterado',
        'PARCELA_ALTERADA' => 'Parcela alterada',
        'RECEBIMENTO_LANCADO' => 'Recebimento lançado',
        'RECEBIMENTO_ALTERADO' => 'Recebimento alterado',
        'RECEBIMENTO_ESTORNADO' => 'Recebimento estornado',
        'LANCAMENTO_CRIADO' => 'Lançamento do caixa criado',
        'LANCAMENTO_ALTERADO' => 'Lançamento do caixa alterado',
        'LANCAMENTO_ESTORNADO' => 'Lançamento do caixa estornado',
    ];

    private const TIPOS_FORNECEDOR = ['pecas', 'embalagens', 'servicos', 'impostos', 'maquininha', 'outros'];

    private const TIPOS_PECA = ['brincos', 'colares', 'pulseiras', 'conjuntos', 'aneis', 'pingentes',
        'tornozeleiras', 'correntes', 'piercings', 'bolsas', 'outros'];

    private const FORMAS_VENDA = ['pix', 'dinheiro', 'debito', 'credito_vista', 'credito_parcelado', 'crediario'];

    private const FORMAS_RECEBIMENTO = ['pix', 'dinheiro', 'debito', 'credito', 'repasse_maquininha', 'outro'];

    private const FORMAS_LANCAMENTO = ['pix', 'dinheiro', 'debito', 'credito', 'boleto', 'transferencia', 'outro'];

    public function up(): void
    {
        DB::table('audit_actions')->insertOrIgnore(
            collect(self::ACOES)->map(fn ($d, $c) => ['code' => $c, 'description' => $d])->values()->all()
        );

        foreach ($this->gatilhos() as $nome => [$momento, $tabela, $corpo]) {
            DB::unprepared("CREATE TRIGGER {$nome} {$momento} ON {$tabela} FOR EACH ROW BEGIN\n{$corpo}\nEND");
        }
    }

    public function down(): void
    {
        // As ações da auditoria ficam (audit_actions não aceita DELETE); o up usa insertOrIgnore.
        foreach (array_keys($this->gatilhos()) as $nome) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function gatilhos(): array
    {
        $g = [];

        // ---------------------------------------------------------------- cadastros
        $this->tabela($g, 'fornecedores', 'FORNECEDOR', 'Ninguém é apagado: o fornecedor fica no histórico', implode("\n", [
            $this->texto('NEW.nome', 'O nome do fornecedor não pode ficar vazio'),
            $this->umDe('NEW.tipo', self::TIPOS_FORNECEDOR, 'Tipo de fornecedor inválido'),
        ]), autor: true, criado: 'FORNECEDOR_CRIADO');

        $this->tabela($g, 'clientes', 'CLIENTE', 'Ninguém é apagado: a cliente fica no histórico',
            $this->texto('NEW.nome', 'O nome da cliente não pode ficar vazio'),
            autor: true, criado: 'CLIENTE_CRIADA', alterado: 'CLIENTE_ALTERADA');

        $this->tabela($g, 'contas', 'CONTA', 'Ninguém é apagado: desative a conta', implode("\n", [
            $this->texto('NEW.nome', 'O nome da conta não pode ficar vazio'),
            $this->umDe('NEW.tipo', ['loja', 'maquininha', 'dinheiro', 'pessoal'], 'Tipo de conta inválido'),
        ]), criado: 'CONTA_CRIADA', alterado: 'CONTA_ALTERADA');

        $this->tabela($g, 'categorias_caixa', 'CATEGORIA', 'Ninguém é apagado: desative a categoria', implode("\n", [
            $this->texto('NEW.nome', 'O nome da categoria não pode ficar vazio'),
            $this->texto('NEW.grupo', 'O grupo da categoria não pode ficar vazio'),
            $this->umDe('NEW.tipo', ['entrada', 'saida', 'transferencia'], 'Tipo de categoria inválido'),
        ]), criado: 'CATEGORIA_CRIADA', alterado: 'CATEGORIA_ALTERADA');

        // parametros: chave textual (sem uuid); a auditoria leva o de/para (premissa não é dado de cliente).
        $g['parametros_bi'] = ['BEFORE INSERT', 'parametros', $this->naoNegativo('NEW.valor', 'A premissa não pode ser negativa')];
        $g['parametros_bu'] = ['BEFORE UPDATE', 'parametros', implode("\n", [
            "IF NEW.chave <> OLD.chave THEN {$this->erro('A chave da premissa não pode mudar')}; END IF;",
            $this->naoNegativo('NEW.valor', 'A premissa não pode ser negativa'),
        ])];
        $g['parametros_bd'] = ['BEFORE DELETE', 'parametros', $this->erro('Ninguém é apagado: as premissas ficam').';'];
        $g['parametros_au'] = ['AFTER UPDATE', 'parametros', "IF NEW.valor <> OLD.valor THEN
            INSERT INTO audit_logs (action, target_table, target_id, details)
            VALUES ('PARAMETRO_ALTERADO', 'parametros', NULL, JSON_OBJECT('chave', NEW.chave, 'de', OLD.valor, 'para', NEW.valor));
            END IF;"];

        $this->tabela($g, 'maquininha_faixas', 'TAXA_MAQUININHA', 'Ninguém é apagado: cadastre uma faixa nova com a data de vigência', implode("\n", [
            $this->texto('NEW.maquininha', 'O nome da maquininha não pode ficar vazio'),
            $this->percentual('NEW.debito'),
            $this->percentual('NEW.credito_1x'),
            "IF NEW.credito_2x IS NOT NULL THEN {$this->percentual('NEW.credito_2x')} END IF;",
            $this->percentual('NEW.credito_3x'),
        ]), criado: 'TAXA_MAQUININHA_CRIADA', alterado: 'TAXA_MAQUININHA_ALTERADA');

        $this->tabela($g, 'metas_mensais', 'META', 'Ninguém é apagado: volte ao automático desativando a meta', implode("\n", [
            "IF NEW.mes IS NULL OR DAY(NEW.mes) <> 1 THEN {$this->erro('O mês da meta é sempre o dia 1')}; END IF;",
            $this->positivo('NEW.valor', 'A meta precisa ser maior que zero'),
            'SET NEW.definido_por = COALESCE(@app_user_id, NEW.definido_por);',
        ]), criado: 'META_DEFINIDA', alterado: 'META_ALTERADA', detalhes: "JSON_OBJECT('mes', NEW.mes, 'ativa', NEW.ativa)");

        // ---------------------------------------------------------------- estoque
        $this->tabela($g, 'notas_fiscais', 'NOTA', 'Ninguém é apagado: corrija a nota com um ajuste', implode("\n", [
            $this->texto('NEW.numero', 'O número da nota não pode ficar vazio'),
            $this->naoNegativo('NEW.valor', 'O valor da nota não pode ser negativo'),
            $this->umDe('NEW.paga_por', ['dono', 'loja'], 'Quem pagou a nota: dono ou loja'),
        ]), autor: true, criado: 'NOTA_LANCADA', alterado: 'NOTA_ALTERADA');

        $this->tabela($g, 'produtos', 'PRODUTO', 'Ninguém é apagado: a peça fica no histórico', implode("\n", [
            $this->texto('NEW.codigo', 'O código da peça não pode ficar vazio'),
            $this->texto('NEW.descricao', 'A descrição da peça não pode ficar vazia'),
            $this->umDe('NEW.tipo', self::TIPOS_PECA, 'Tipo de peça inválido'),
            "IF NEW.preco_pix_manual IS NOT NULL AND NEW.preco_pix_manual <= 0 THEN {$this->erro('O preço da peça precisa ser maior que zero')}; END IF;",
        ]), autor: true, criado: 'PRODUTO_CRIADO', detalhes: "JSON_OBJECT('codigo', NEW.codigo)");

        $this->tabela($g, 'nota_itens', 'NOTA_ITEM', 'Ninguém é apagado: devolução e correção são ajustes de estoque', implode("\n", [
            $this->positivo('NEW.quantidade', 'A quantidade da nota precisa ser maior que zero'),
            $this->naoNegativo('NEW.custo_unitario', 'O custo da peça não pode ser negativo'),
            "IF NEW.desconto < 0 OR NEW.desconto > NEW.quantidade * NEW.custo_unitario THEN {$this->erro('Desconto da linha inválido')}; END IF;",
        ]), criado: null);

        $this->tabela($g, 'ajustes_estoque', 'AJUSTE_ESTOQUE', 'Ninguém é apagado: estorne o ajuste', implode("\n", [
            $this->positivo('NEW.quantidade', 'A quantidade do ajuste precisa ser maior que zero'),
            $this->umDe('NEW.motivo', ['vendida_sem_registro', 'devolucao', 'perda', 'brinde'], 'Motivo do ajuste inválido'),
        ]), autor: true, criado: 'AJUSTE_ESTOQUE_LANCADO', estorno: 'estornado_em', motivoEstorno: 'motivo_estorno',
            detalhes: "JSON_OBJECT('produto_id', NEW.produto_id, 'motivo', NEW.motivo, 'quantidade', NEW.quantidade)");

        // ---------------------------------------------------------------- vendas
        $this->tabela($g, 'vendas', 'VENDA', 'Ninguém é apagado: cancele a venda', implode("\n", [
            $this->positivo('NEW.numero', 'Número da venda inválido'),
            $this->umDe('NEW.forma', self::FORMAS_VENDA, 'Forma de pagamento da venda inválida'),
            $this->naoNegativo('NEW.valor_bruto', 'O valor da venda não pode ser negativo'),
            "IF NEW.desconto < 0 OR NEW.desconto > NEW.valor_bruto THEN {$this->erro('Desconto da venda inválido')}; END IF;",
            "IF NEW.valor <> NEW.valor_bruto - NEW.desconto THEN {$this->erro('O valor da venda tem que ser o bruto menos o desconto')}; END IF;",
            $this->positivo('NEW.valor', 'O valor da venda precisa ser maior que zero'),
            "IF NEW.forma = 'crediario' THEN
                IF NEW.parcelas NOT BETWEEN 1 AND 6 THEN {$this->erro('Crediário: de 1 a 6 parcelas')}; END IF;
                IF NEW.primeiro_vencimento IS NULL THEN {$this->erro('Crediário precisa do 1º vencimento')}; END IF;
             ELSEIF NEW.forma = 'credito_parcelado' THEN
                IF NEW.parcelas NOT BETWEEN 2 AND 3 THEN {$this->erro('Cartão parcelado: 2 ou 3 vezes')}; END IF;
             ELSEIF NEW.parcelas <> 1 THEN {$this->erro('Venda à vista tem 1 parcela')}; END IF;",
        ]), autor: true, criado: 'VENDA_REGISTRADA', alterado: 'VENDA_ALTERADA', estorno: 'cancelada_em', motivoEstorno: 'motivo_cancelamento',
            detalhes: "JSON_OBJECT('numero', NEW.numero, 'forma', NEW.forma)", estornado: 'VENDA_CANCELADA',
            imutavel: ['numero' => 'O número da venda não pode mudar']);

        $vendaCancelada = fn (string $o) => "IF (SELECT cancelada_em FROM vendas WHERE id = NEW.venda_id) IS NOT NULL THEN {$this->erro($o)}; END IF;";

        $this->tabela($g, 'venda_itens', 'VENDA_ITEM', 'Ninguém é apagado: cancele a venda', implode("\n", [
            $this->positivo('NEW.quantidade', 'A quantidade do item precisa ser maior que zero'),
            $this->naoNegativo('NEW.preco_unitario', 'O preço do item não pode ser negativo'),
            $this->umDe('NEW.tabela_preco', ['pix', 'cartao'], 'Tabela de preço inválida (pix ou cartao)'),
            "IF NEW.produto_id IS NULL THEN {$this->texto('NEW.descricao', 'Item sem peça precisa de descrição')} END IF;",
            $vendaCancelada('Venda cancelada não muda'),
        ]), criado: null, imutavel: ['venda_id' => 'O item não troca de venda']);

        $this->tabela($g, 'parcelas', 'PARCELA', 'Ninguém é apagado: cancele a venda', implode("\n", [
            $this->positivo('NEW.numero', 'Número da parcela inválido'),
            $this->positivo('NEW.valor', 'O valor da parcela precisa ser maior que zero'),
            $this->umDe('NEW.pagador', ['cliente', 'maquininha'], 'Quem paga a parcela: cliente ou maquininha'),
            $vendaCancelada('Venda cancelada não muda'),
        ]), criado: null, alterado: 'PARCELA_ALTERADA', detalhes: "JSON_OBJECT('venda_id', NEW.venda_id, 'numero', NEW.numero)",
            imutavel: ['venda_id' => 'A parcela não troca de venda']);

        $this->tabela($g, 'recebimentos', 'RECEBIMENTO', 'Ninguém é apagado: estorne o recebimento', implode("\n", [
            $this->positivo('NEW.valor', 'O valor recebido precisa ser maior que zero'),
            $this->umDe('NEW.forma', self::FORMAS_RECEBIMENTO, 'Forma do recebimento inválida'),
            "IF NEW.parcela_id IS NOT NULL THEN
                IF NEW.venda_id IS NULL THEN SET NEW.venda_id = (SELECT venda_id FROM parcelas WHERE id = NEW.parcela_id); END IF;
                IF NOT EXISTS (SELECT 1 FROM parcelas WHERE id = NEW.parcela_id AND venda_id = NEW.venda_id) THEN
                    {$this->erro('A parcela não é desta venda')}; END IF;
             END IF;",
            "IF NEW.venda_id IS NOT NULL THEN
                IF NEW.cliente_id IS NULL THEN SET NEW.cliente_id = (SELECT cliente_id FROM vendas WHERE id = NEW.venda_id); END IF;
                IF NOT EXISTS (SELECT 1 FROM vendas WHERE id = NEW.venda_id AND cliente_id = NEW.cliente_id) THEN
                    {$this->erro('A venda não é desta cliente')}; END IF;
             END IF;",
        ]), autor: true, criado: 'RECEBIMENTO_LANCADO', estorno: 'estornado_em', motivoEstorno: 'motivo_estorno',
            detalhes: "JSON_OBJECT('venda_id', NEW.venda_id, 'parcela_id', NEW.parcela_id, 'forma', NEW.forma)",
            soNaCriacao: $vendaCancelada('Venda cancelada não recebe pagamento'));

        // ---------------------------------------------------------------- caixa
        $this->tabela($g, 'lancamentos_caixa', 'LANCAMENTO', 'Ninguém é apagado: estorne o lançamento', implode("\n", [
            $this->texto('NEW.descricao', 'A descrição do lançamento não pode ficar vazia'),
            $this->positivo('NEW.valor', 'O valor do lançamento precisa ser maior que zero'),
            $this->umDe('NEW.situacao', ['pago', 'a_pagar'], 'Situação do lançamento: pago ou a pagar'),
            "IF NEW.forma IS NOT NULL THEN {$this->umDe('NEW.forma', self::FORMAS_LANCAMENTO, 'Forma do lançamento inválida')} END IF;",
            "IF NEW.situacao = 'pago' AND NEW.conta_id IS NULL THEN {$this->erro('Lançamento pago precisa da conta')}; END IF;",
            "IF (SELECT tipo FROM categorias_caixa WHERE id = NEW.categoria_id) = 'transferencia' THEN
                IF NEW.conta_id IS NULL OR NEW.conta_destino_id IS NULL OR NEW.conta_destino_id = NEW.conta_id THEN
                    {$this->erro('Transferência precisa de conta de origem e de destino diferentes')}; END IF;
                IF NEW.situacao <> 'pago' THEN {$this->erro('Transferência é sempre paga')}; END IF;
             ELSEIF NEW.conta_destino_id IS NOT NULL THEN {$this->erro('Só a transferência tem conta de destino')}; END IF;",
        ]), autor: true, criado: 'LANCAMENTO_CRIADO', estorno: 'estornado_em', motivoEstorno: 'motivo_estorno',
            detalhes: "JSON_OBJECT('categoria_id', NEW.categoria_id, 'situacao', NEW.situacao)");

        return $g;
    }

    /**
     * Monta os 5 triggers de uma tabela com uuid: bi, bu, bd, ai, au.
     *
     * @param  array<string, array{0: string, 1: string, 2: string}>  $g
     * @param  array<string, string>  $imutavel  coluna => mensagem
     */
    private function tabela(
        array &$g, string $tabela, string $prefixo, string $antiDelete, string $valida,
        bool $autor = false, ?string $criado = '', ?string $alterado = null, ?string $estorno = null,
        ?string $motivoEstorno = null, string $detalhes = 'JSON_OBJECT()', ?string $estornado = null,
        array $imutavel = [], string $soNaCriacao = '',
    ): void {
        $alterado ??= "{$prefixo}_ALTERADO";
        $estornado ??= "{$prefixo}_ESTORNADO";

        $bi = [$valida, $soNaCriacao];
        $bu = ["IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;"];
        foreach ($imutavel as $coluna => $mensagem) {
            $bu[] = "IF NOT (NEW.{$coluna} <=> OLD.{$coluna}) THEN {$this->erro($mensagem)}; END IF;";
        }
        if ($autor) {
            $bi[] = 'SET NEW.criado_por = COALESCE(NEW.criado_por, @app_user_id);';
            $bu[] = "IF NOT (NEW.criado_por <=> OLD.criado_por) THEN {$this->erro('Quem registrou não pode mudar')}; END IF;";
        }
        if ($estorno) {
            $bi[] = "IF NEW.{$estorno} IS NOT NULL THEN {$this->erro('O registro nasce sem estorno ou cancelamento')}; END IF;";
            $bu[] = "IF OLD.{$estorno} IS NOT NULL THEN {$this->erro('Registro estornado ou cancelado não pode ser alterado')}; END IF;";
            $bu[] = "IF NEW.{$estorno} IS NOT NULL THEN
                SET NEW.{$estorno} = UTC_TIMESTAMP();
                {$this->texto("NEW.{$motivoEstorno}", 'Informe o motivo do estorno ou cancelamento')}
             END IF;";
        }
        $bu[] = $valida;

        $g["{$tabela}_bi"] = ['BEFORE INSERT', $tabela, implode("\n", array_filter($bi))];
        $g["{$tabela}_bu"] = ['BEFORE UPDATE', $tabela, implode("\n", $bu)];
        $g["{$tabela}_bd"] = ['BEFORE DELETE', $tabela, $this->erro($antiDelete).';'];

        if ($criado) {
            $g["{$tabela}_ai"] = ['AFTER INSERT', $tabela, $this->audita($criado, $tabela, $detalhes)];
        }
        $g["{$tabela}_au"] = ['AFTER UPDATE', $tabela, $estorno
            ? "IF OLD.{$estorno} IS NULL AND NEW.{$estorno} IS NOT NULL THEN {$this->audita($estornado, $tabela, $detalhes)}
               ELSE {$this->audita($alterado, $tabela, $detalhes)} END IF;"
            : $this->audita($alterado, $tabela, $detalhes)];
    }

    private function erro(string $mensagem): string
    {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensagem}'";
    }

    /** Quem, quando, origem e IP vêm do trigger audit_logs_bi. */
    private function audita(string $acao, string $tabela, string $detalhes): string
    {
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', '{$tabela}', NEW.id, {$detalhes});";
    }

    private function texto(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR TRIM({$campo}) = '' THEN {$this->erro($mensagem)}; END IF;";
    }

    private function positivo(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR {$campo} <= 0 THEN {$this->erro($mensagem)}; END IF;";
    }

    private function naoNegativo(string $campo, string $mensagem): string
    {
        return "IF {$campo} IS NULL OR {$campo} < 0 THEN {$this->erro($mensagem)}; END IF;";
    }

    private function percentual(string $campo): string
    {
        return "IF {$campo} IS NULL OR {$campo} < 0 OR {$campo} >= 1 THEN {$this->erro('Taxa da maquininha fora de 0% a 100%')}; END IF;";
    }

    /** @param  list<string>  $opcoes */
    private function umDe(string $campo, array $opcoes, string $mensagem): string
    {
        $lista = implode(', ', array_map(fn ($o) => "'{$o}'", $opcoes));

        return "IF {$campo} IS NULL OR {$campo} NOT IN ({$lista}) THEN {$this->erro($mensagem)}; END IF;";
    }
};
