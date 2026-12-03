<?php

namespace App\Services\Loja;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Estoque por código: entrou pelas notas (não canceladas) − ajustes (não estornados) − itens de vendas
 * não canceladas. A quantidade da nota nunca muda; corrigir = ajuste, cancelar a venda ou cancelar a nota.
 */
final class Estoque
{
    public const PARADA_DIAS = 60;

    /**
     * Uma linha por peça: id, codigo, ref_site, foto, descricao, tipo, preco_pix_manual, entrou, ajustes, vendidas, saldo,
     * custo (centavos, custo unitário líquido da última nota).
     *
     * @return Collection<string, object>
     */
    public static function pecas(?array $ids = null): Collection
    {
        $entradas = DB::table('nota_itens as i')->join('notas_fiscais as n', 'n.id', '=', 'i.nota_fiscal_id')
            ->whereNull('n.cancelada_em')->groupBy('i.produto_id')
            ->select('i.produto_id', DB::raw('SUM(i.quantidade) as q'));
        $ajustes = DB::table('ajustes_estoque')->whereNull('estornado_em')->groupBy('produto_id')
            ->select('produto_id', DB::raw('SUM(quantidade) as q'));
        $vendidas = DB::table('venda_itens as vi')->join('vendas as v', 'v.id', '=', 'vi.venda_id')
            ->whereNull('v.cancelada_em')->whereNotNull('vi.produto_id')->groupBy('vi.produto_id')
            ->select('vi.produto_id', DB::raw('SUM(vi.quantidade) as q'));

        $linhas = DB::table('produtos as p')
            ->leftJoinSub($entradas, 'e', 'e.produto_id', '=', 'p.id')
            ->leftJoinSub($ajustes, 'a', 'a.produto_id', '=', 'p.id')
            ->leftJoinSub($vendidas, 's', 's.produto_id', '=', 'p.id')
            ->when($ids !== null, fn ($q) => $q->whereIn('p.id', $ids))
            ->orderBy('p.descricao')
            ->get(['p.id', 'p.codigo', 'p.ref_site', 'p.foto', 'p.descricao', 'p.tipo', 'p.preco_pix_manual', 'p.observacao',
                DB::raw('COALESCE(e.q, 0) as entrou'), DB::raw('COALESCE(a.q, 0) as ajustes'), DB::raw('COALESCE(s.q, 0) as vendidas')]);

        $custos = self::custos($linhas->pluck('id')->all());

        return $linhas->map(function ($l) use ($custos) {
            $l->entrou = (int) $l->entrou;
            $l->ajustes = (int) $l->ajustes;
            $l->vendidas = (int) $l->vendidas;
            $l->saldo = $l->entrou - $l->ajustes - $l->vendidas;
            $l->custo = $custos[$l->id] ?? 0;

            return $l;
        })->keyBy('id');
    }

    /**
     * Dias sem movimento de cada peça com saldo: desde a última venda dela ou, sem venda, desde a última nota em que
     * entrou. "Parada" = PARADA_DIAS ou mais.
     *
     * @return array<string, int> produto_id => dias
     */
    public static function diasParada(string $hoje): array
    {
        $entrada = DB::table('nota_itens as i')->join('notas_fiscais as n', 'n.id', '=', 'i.nota_fiscal_id')->whereNull('n.cancelada_em')
            ->groupBy('i.produto_id')->select('i.produto_id', DB::raw('MAX(n.emissao) as d'))->pluck('d', 'produto_id');
        $venda = DB::table('venda_itens as vi')->join('vendas as v', 'v.id', '=', 'vi.venda_id')->whereNull('v.cancelada_em')
            ->whereNotNull('vi.produto_id')->groupBy('vi.produto_id')->select('vi.produto_id', DB::raw('MAX(v.data_compra) as d'))->pluck('d', 'produto_id');
        $dia = CarbonImmutable::parse($hoje);

        $dias = [];
        foreach (self::pecas()->where('saldo', '>', 0) as $p) {
            $ref = max((string) ($entrada[$p->id] ?? ''), (string) ($venda[$p->id] ?? ''));
            if ($ref !== '') {
                $dias[$p->id] = max(0, (int) CarbonImmutable::parse($ref)->diffInDays($dia));
            }
        }

        return $dias;
    }

    public static function saldo(string $produtoId): int
    {
        return self::pecas([$produtoId])->first()?->saldo ?? 0;
    }

    /**
     * Custo unitário líquido da nota mais recente de cada peça: (quantidade × unitário − desconto) ÷ quantidade.
     *
     * @param  list<string>  $ids
     * @return array<string, int> centavos
     */
    public static function custos(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $itens = DB::table('nota_itens as i')->join('notas_fiscais as n', 'n.id', '=', 'i.nota_fiscal_id')
            ->whereNull('n.cancelada_em')->whereIn('i.produto_id', $ids)
            ->orderBy('n.emissao')->orderBy('i.created_at')
            ->get(['i.produto_id', 'i.quantidade', 'i.custo_unitario', 'i.desconto']);

        $custos = [];
        foreach ($itens as $i) { // a última nota vence
            $total = (int) round($i->quantidade * $i->custo_unitario * 100) - (int) round($i->desconto * 100);
            $custos[$i->produto_id] = (int) round($total / max(1, $i->quantidade));
        }

        return $custos;
    }
}
