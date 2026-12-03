<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dados fictícios da loja para os testes (nunca nomes ou contatos reais de clientes).
 * Grava direto nas tabelas, pelo usuário do app, para exercitar os triggers.
 */
final class Loja
{
    /** @param  array<string, mixed>  $dados */
    public static function grava(string $tabela, array $dados): string
    {
        $id = $dados['id'] ?? (string) Str::uuid();
        $agora = now('UTC')->format('Y-m-d H:i:s');
        DB::table($tabela)->insert(['id' => $id, 'created_at' => $agora, 'updated_at' => $agora] + $dados);

        return $id;
    }

    public static function conta(string $nome = 'Conta da loja'): string
    {
        return DB::table('contas')->where('nome', $nome)->value('id');
    }

    public static function categoria(string $comeco): string
    {
        return DB::table('categorias_caixa')->where('nome', 'like', "%{$comeco}%")->value('id');
    }

    /** Reaproveita o fornecedor de mesmo nome (o nome é único). */
    public static function fornecedor(array $extra = []): string
    {
        $dados = $extra + ['nome' => 'Fornecedor Teste', 'tipo' => 'pecas'];

        return DB::table('fornecedores')->where('nome', $dados['nome'])->value('id') ?? self::grava('fornecedores', $dados);
    }

    public static function cliente(array $extra = []): string
    {
        return self::grava('clientes', $extra + ['nome' => 'Cliente Exemplo A']);
    }

    public static function produto(array $extra = []): string
    {
        return self::grava('produtos', $extra + ['codigo' => '000001', 'descricao' => 'COLAR TESTE', 'tipo' => 'colares']);
    }

    /** A campanha de exemplo (dezembro de 2026), criada uma vez por teste. */
    public static function campanha(): string
    {
        return DB::table('campanhas')->where('nome', 'Campanha de exemplo')->value('id') ?? self::grava('campanhas', [
            'nome' => 'Campanha de exemplo', 'inicio' => '2026-12-01', 'fim' => '2026-12-31', 'desconto_pix' => 0.15,
            'parcelas_max' => 3, 'leve2_entrega_gratis' => true, 'entrega_gratis_acima' => 150,
        ]);
    }

    public static function nota(?string $fornecedor = null, array $extra = []): string
    {
        return self::grava('notas_fiscais', $extra + [
            'numero' => '000123', 'fornecedor_id' => $fornecedor ?? self::fornecedor(),
            'emissao' => '2026-11-01', 'valor' => 100, 'paga_por' => 'dono',
        ]);
    }

    public static function venda(?string $cliente = null, array $extra = []): string
    {
        return self::grava('vendas', $extra + [
            'numero' => 1, 'cliente_id' => $cliente ?? self::cliente(), 'data_compra' => '2026-11-20',
            'valor_bruto' => 110, 'desconto' => 0, 'valor' => 110, 'forma' => 'pix', 'parcelas' => 1,
        ]);
    }

    public static function parcela(string $venda, array $extra = []): string
    {
        return self::grava('parcelas', $extra + [
            'venda_id' => $venda, 'numero' => 1, 'valor' => 110, 'vencimento' => '2026-11-20', 'pagador' => 'cliente',
        ]);
    }

    public static function recebimento(array $extra = []): string
    {
        return self::grava('recebimentos', $extra + [
            'data' => '2026-11-20', 'valor' => 110, 'forma' => 'pix', 'conta_id' => self::conta(),
        ]);
    }

    public static function lancamento(array $extra = []): string
    {
        return self::grava('lancamentos_caixa', $extra + [
            'data' => '2026-11-20', 'descricao' => 'Caixinhas', 'categoria_id' => self::categoria('Embalagens'),
            'valor' => 50, 'situacao' => 'pago', 'conta_id' => self::conta(),
        ]);
    }
}
