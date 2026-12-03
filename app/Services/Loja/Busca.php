<?php

namespace App\Services\Loja;

use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;

/**
 * Busca geral: clientes, vendas, peças, fornecedores, lançamentos do caixa e recebimentos, em grupos.
 * O LIKE do MySQL (utf8mb4_unicode_ci) já ignora acento e maiúscula; cada palavra precisa aparecer.
 * Cada resultado leva à tela já filtrada. Nada é gravado (nem em log) com o que foi procurado.
 */
final class Busca
{
    public const LIMITE = 8;

    /** @return array<string, list<object{titulo: string, detalhe: string, url: string}>> grupos sem resultado ficam de fora */
    public static function procurar(string $q): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $q));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $palavras = array_slice(explode(' ', $q), 0, 5);
        $todas = function ($query, array $colunas) use ($palavras) {
            foreach ($palavras as $p) {
                $like = '%'.addcslashes($p, '%_\\').'%';
                $query->where(fn ($w) => collect($colunas)->each(fn ($c) => $w->orWhere($c, 'like', $like)));
            }

            return $query;
        };
        $numero = preg_match('/^v?0*(\d{1,6})$/i', $q, $m) ? (int) $m[1] : null;
        $soDigitos = preg_replace('/\D/', '', $q);

        $grupos = [];

        $grupos['Clientes'] = $todas(DB::table('clientes'), ['nome', 'whatsapp'])
            ->when(strlen($soDigitos) >= 4, fn ($x) => $x->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(whatsapp, '(', ''), ')', ''), ' ', ''), '-', ''), '+', '') LIKE ?", ['%'.$soDigitos.'%']))
            ->orderBy('nome')->limit(self::LIMITE)->get(['id', 'nome', 'whatsapp'])
            ->map(fn ($c) => (object) ['titulo' => $c->nome, 'detalhe' => $c->whatsapp ?: 'Sem WhatsApp', 'url' => route('clientes.show', $c->id)])->all();

        $vendas = DB::table('vendas as v')->join('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->where(function ($w) use ($todas, $numero) {
                $w->where(fn ($x) => $todas($x, ['c.nome']))
                    ->orWhereExists(fn ($e) => $todas($e->from('venda_itens as i')->leftJoin('produtos as p', 'p.id', '=', 'i.produto_id')
                        ->whereColumn('i.venda_id', 'v.id'), ['i.descricao', 'p.descricao', 'p.codigo']));
                if ($numero !== null) {
                    $w->orWhere('v.numero', $numero);
                }
            })
            ->orderByDesc('v.data_compra')->limit(self::LIMITE)->get(['v.id', 'v.numero', 'v.data_compra', 'v.valor', 'v.forma', 'v.cancelada_em', 'c.nome']);
        $grupos['Vendas'] = $vendas->map(fn ($v) => (object) [
            'titulo' => 'V'.str_pad((string) $v->numero, 3, '0', STR_PAD_LEFT).' · '.$v->nome,
            'detalhe' => Dinheiro::data($v->data_compra).' · '.Dinheiro::reais($v->valor).' · '.(Vendas::FORMAS[$v->forma] ?? $v->forma).($v->cancelada_em ? ' · apagada' : ''),
            'url' => route('vendas.show', $v->id),
        ])->all();

        $grupos['Peças'] = $todas(DB::table('produtos'), ['codigo', 'descricao', 'ref_site'])->orderBy('descricao')->limit(self::LIMITE)
            ->get(['id', 'codigo', 'descricao', 'tipo'])
            ->map(fn ($p) => (object) ['titulo' => $p->descricao, 'detalhe' => $p->codigo.' · '.(Notas::TIPOS[$p->tipo] ?? $p->tipo),
                'url' => route('estoque.index', ['ver' => 'todas', 'q' => $p->codigo])])->all();

        $grupos['Fornecedores'] = $todas(DB::table('fornecedores'), ['nome', 'cnpj', 'cidade'])->orderBy('nome')->limit(self::LIMITE)->get(['id', 'nome', 'tipo', 'cidade'])
            ->map(fn ($f) => (object) ['titulo' => $f->nome, 'detalhe' => (Fornecedores::TIPOS[$f->tipo] ?? $f->tipo).($f->cidade ? ' · '.$f->cidade : ''),
                'url' => route('fornecedores.show', $f->id)])->all();

        $grupos['Lançamentos do caixa'] = $todas(DB::table('lancamentos_caixa as l')->leftJoin('fornecedores as f', 'f.id', '=', 'l.fornecedor_id'),
            ['l.descricao', 'f.nome'])->whereNull('l.estornado_em')->orderByDesc('l.data')->limit(self::LIMITE)
            ->get(['l.data', 'l.descricao', 'l.valor', 'l.situacao', 'f.nome as fornecedor'])
            ->map(fn ($l) => (object) ['titulo' => $l->descricao,
                'detalhe' => Dinheiro::data($l->data).' · '.Dinheiro::reais($l->valor).($l->fornecedor ? ' · '.$l->fornecedor : '').($l->situacao === 'a_pagar' ? ' · a pagar' : ''),
                'url' => route('caixa.index', ['mes' => substr($l->data, 0, 7)])])->all();

        $grupos['Recebimentos'] = $todas(DB::table('recebimentos as r')->join('vendas as v', 'v.id', '=', 'r.venda_id')->join('clientes as c', 'c.id', '=', 'v.cliente_id'),
            ['c.nome', 'r.observacao'])->whereNull('r.estornado_em')->orderByDesc('r.data')->limit(self::LIMITE)
            ->get(['r.data', 'r.valor', 'r.forma', 'v.id as venda_id', 'v.numero', 'c.nome'])
            ->map(fn ($r) => (object) ['titulo' => $r->nome.' · V'.str_pad((string) $r->numero, 3, '0', STR_PAD_LEFT),
                'detalhe' => Dinheiro::data($r->data).' · '.Dinheiro::reais($r->valor).' · '.(Recebimentos::FORMAS[$r->forma] ?? $r->forma),
                'url' => route('vendas.show', $r->venda_id)])->all();

        return array_filter($grupos);
    }
}
