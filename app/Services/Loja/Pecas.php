<?php

namespace App\Services\Loja;

use App\Models\Loja\Produto;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Editar a peça: descrição, tipo, referência do site (LU-000, única; prefixo em config/loja.php), preço manual no Pix
 * (vazio = volta ao sugerido pelo markup) e observação. O código não muda (liga a peça às notas e às vendas).
 * O preço manual vale para vendas novas; o preço de cada venda já feita fica gravado nela. O banco audita.
 */
final class Pecas
{
    public static function editar(Produto $peca, array $d): void
    {
        $descricao = trim(preg_replace('/\s+/', ' ', (string) ($d['descricao'] ?? '')));
        if ($descricao === '') {
            throw new Recusa('A descrição da peça não pode ficar vazia.');
        }
        if (! array_key_exists($d['tipo'] ?? '', Notas::TIPOS)) {
            throw new Recusa('Escolha o tipo da peça.');
        }
        $ref = filled($d['ref_site'] ?? null) ? mb_strtoupper(trim($d['ref_site'])) : null;
        if ($ref !== null) {
            $prefixo = config('loja.prefixo_ref');
            if (! preg_match('/^'.preg_quote($prefixo, '/').'-\d{3,4}$/', $ref)) {
                throw new Recusa("A referência do site é no formato {$prefixo}-000 (ex.: {$prefixo}-012).");
            }
            if (DB::table('produtos')->where('ref_site', $ref)->where('id', '<>', $peca->id)->exists()) {
                throw new Recusa("A referência {$ref} já está em outra peça.");
            }
        }
        $preco = filled($d['preco_pix'] ?? null) ? Dinheiro::centavos($d['preco_pix']) : null;
        if (filled($d['preco_pix'] ?? null) && (! $preco || $preco <= 0)) {
            throw new Recusa('Preço inválido. Use, por exemplo, 89,90 (ou deixe vazio para o preço sugerido).');
        }

        try {
            $peca->forceFill([
                'descricao' => $descricao, 'tipo' => $d['tipo'], 'ref_site' => $ref,
                'preco_pix_manual' => $preco === null ? null : Dinheiro::decimal($preco),
                'observacao' => filled($d['observacao'] ?? null) ? trim($d['observacao']) : null,
            ])->save();
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
