<?php

namespace App\Services\Loja;

use App\Models\Loja\Fornecedor;
use App\Support\Dinheiro;
use DOMDocument;
use DOMXPath;

/**
 * Importar nota pelo XML da NF-e (E5): lê o XML e devolve os dados para a tela de conferência da nota.
 * Nada é gravado aqui: quem lança confere (código, tipo, preço) e lança pelo formulário de sempre (Notas::lancar).
 * O XML não é guardado.
 *
 * - Código da peça = cProd (código do fornecedor), editável na conferência.
 * - Fornecedor: pelo CNPJ do emitente; senão pelo nome; novo = cadastrado no lançamento com nome e CNPJ.
 * - Custo unitário = vUnCom em centavos; desconto da linha = vDesc. Valor da nota = vNF (frete e impostos inclusos).
 * - Segurança: sem DOCTYPE (barra entidades externas e "bomba" de entidades) e sem acesso à rede.
 */
final class NotaXml
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';

    /** Valor do XML (sempre ponto decimal, sem milhar, até 10 casas) → centavos. Vazio ou inválido = null. */
    public static function centavos(string $valor): ?int
    {
        return preg_match('/^-?\d+(\.\d+)?$/', $valor) ? (int) round(((float) $valor) * 100) : null;
    }

    /**
     * @return array{fornecedor: string, cnpj: ?string, numero: string, emissao: string, valor: int,
     *     itens: list<array{codigo: string, descricao: string, quantidade: int, custo: int, desconto: int}>, avisos: list<string>}
     */
    public static function ler(string $xml): array
    {
        if (trim($xml) === '' || preg_match('/<!DOCTYPE/i', $xml)) {
            throw new Recusa('Este arquivo não é um XML de NF-e válido.');
        }

        $doc = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (! $ok || $doc->doctype !== null) {
            throw new Recusa('Este arquivo não é um XML de NF-e válido.');
        }

        $x = new DOMXPath($doc);
        $x->registerNamespace('n', self::NS);
        $inf = $x->query('//n:infNFe')->item(0) ?? throw new Recusa('Este arquivo não é um XML de NF-e (falta a parte infNFe).');
        $txt = fn (string $caminho, $base = null) => trim((string) $x->evaluate("string({$caminho})", $base ?? $inf));

        $numero = $txt('n:ide/n:nNF');
        $emissao = substr($txt('n:ide/n:dhEmi') ?: $txt('n:ide/n:dEmi'), 0, 10);
        $nome = preg_replace('/\s+/', ' ', $txt('n:emit/n:xNome'));
        if ($numero === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $emissao) || $nome === '') {
            throw new Recusa('O XML não traz o número, a data de emissão ou o emitente da nota.');
        }

        $avisos = [];
        if ($txt('n:ide/n:mod') !== '55') {
            $avisos[] = 'Este XML não é de NF-e modelo 55. Confira se é mesmo a nota do fornecedor.';
        }

        $cnpj = Fornecedores::cnpj($txt('n:emit/n:CNPJ'));
        $fornecedor = ($cnpj ? Fornecedor::query()->where('cnpj', $cnpj)->first() : null)
            ?? Fornecedor::query()->where('nome', $nome)->first();
        if ($fornecedor && $fornecedor->nome !== $nome) {
            $avisos[] = "Fornecedor achado pelo CNPJ: {$fornecedor->nome} (na nota: {$nome}).";
        }
        if (! $fornecedor) {
            $avisos[] = "Fornecedor novo: {$nome} será cadastrado ao lançar.";
        }

        $itens = [];
        $soma = 0;
        foreach ($x->query('n:det', $inf) as $det) {
            $linha = $det->attributes?->getNamedItem('nItem')?->nodeValue ?? (string) (count($itens) + 1);
            $qtd = (float) $txt('n:prod/n:qCom', $det);
            if ($qtd < 1 || abs($qtd - round($qtd)) > 0.0001) {
                throw new Recusa("Linha {$linha} do XML: quantidade {$txt('n:prod/n:qCom', $det)} não é um número inteiro de peças.");
            }
            $qtd = (int) round($qtd);
            $custo = self::centavos($txt('n:prod/n:vUnCom', $det)) ?? 0;
            $desconto = self::centavos($txt('n:prod/n:vDesc', $det)) ?? 0;
            $vProd = self::centavos($txt('n:prod/n:vProd', $det)) ?? 0;
            $codigo = mb_substr($txt('n:prod/n:cProd', $det), 0, 30);
            if ($qtd * $custo !== $vProd) {
                $avisos[] = "Peça {$codigo}: {$qtd} × ".Dinheiro::reais($custo, true).' dá '.Dinheiro::reais($qtd * $custo, true)
                    .', a nota diz '.Dinheiro::reais($vProd, true).' (arredondamento do preço unitário).';
            }
            $soma += $qtd * $custo - $desconto;
            $itens[] = ['codigo' => $codigo, 'descricao' => mb_substr(preg_replace('/\s+/', ' ', $txt('n:prod/n:xProd', $det)), 0, 200),
                'quantidade' => $qtd, 'custo' => $custo, 'desconto' => $desconto];
        }
        if ($itens === []) {
            throw new Recusa('O XML não traz nenhuma peça.');
        }
        if (count($itens) > 100) {
            throw new Recusa('A nota tem mais de 100 peças. Lance em partes ou fale com o administrador.');
        }

        $valor = self::centavos($txt('n:total/n:ICMSTot/n:vNF')) ?? $soma;
        if ($valor !== $soma) {
            $avisos[] = 'Valor da nota '.Dinheiro::reais($valor, true).', peças somam '.Dinheiro::reais($soma, true)
                .' (a diferença costuma ser frete ou imposto).';
        }

        return ['fornecedor' => $fornecedor?->nome ?? $nome, 'cnpj' => $cnpj, 'numero' => $numero, 'emissao' => $emissao,
            'valor' => $valor, 'itens' => $itens, 'avisos' => $avisos];
    }
}
