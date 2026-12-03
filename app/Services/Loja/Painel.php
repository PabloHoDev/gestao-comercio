<?php

namespace App\Services\Loja;

use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Números dos dashboards, em centavos.:
 * vendido = data da venda (competência); recebido, entradas e saídas = data em que o dinheiro entrou ou saiu (caixa).
 * Venda cancelada, recebimento e lançamento estornados não contam.
 */
final class Painel
{
    /**
     * Mês a mês, do 1º mês com movimento até o mês de hoje.
     *
     * @return Collection<int, object{mes: string, vendido: int, vendas: int, recebido: int, entradas: int, saidas: int}>
     */
    public static function meses(?string $hoje = null): Collection
    {
        $hoje ??= Dinheiro::hoje();
        $mes = fn (string $col) => DB::raw("DATE_FORMAT({$col}, '%Y-%m') as m");

        $vendas = DB::table('vendas')->whereNull('cancelada_em')->groupBy('m')
            ->get([$mes('data_compra'), DB::raw('SUM(valor) as v'), DB::raw('COUNT(*) as n')])->keyBy('m');
        $receb = DB::table('recebimentos')->whereNull('estornado_em')->groupBy('m')
            ->get([$mes('data'), DB::raw('SUM(valor) as v')])->keyBy('m');
        $caixa = DB::table('lancamentos_caixa as l')->join('categorias_caixa as c', 'c.id', '=', 'l.categoria_id')
            ->whereNull('l.estornado_em')->where('l.situacao', 'pago')->whereIn('c.tipo', ['entrada', 'saida'])
            ->groupBy('m', 'c.tipo')->get([$mes('l.data'), 'c.tipo', DB::raw('SUM(l.valor) as v')]);

        $todos = collect([$vendas->keys(), $receb->keys(), $caixa->pluck('m')])->flatten()->filter()->push(substr($hoje, 0, 7));
        $inicio = CarbonImmutable::parse($todos->min().'-01');
        $fim = CarbonImmutable::parse(substr($hoje, 0, 7).'-01');

        $lista = collect();
        for ($m = $inicio; $m <= $fim; $m = $m->addMonth()) {
            $k = $m->format('Y-m');
            $c = fn (string $tipo) => self::c($caixa->first(fn ($x) => $x->m === $k && $x->tipo === $tipo)?->v ?? 0);
            $lista->push((object) [
                'mes' => $k,
                'vendido' => self::c($vendas[$k]->v ?? 0),
                'vendas' => (int) ($vendas[$k]->n ?? 0),
                'recebido' => self::c($receb[$k]->v ?? 0),
                'entradas' => $c('entrada'),
                'saidas' => $c('saida'),
            ]);
        }

        return $lista;
    }

    /**
     * Patrimônio de hoje: estoque pelo custo + a receber + dinheiro nas contas (sem a conta pessoal 🚩).
     *
     * @return array{estoque: int, estoque_venda: int, pecas: int, receber: int, atraso: int, caixa: int, total: int}
     */
    public static function patrimonio(?string $hoje = null): array
    {
        $hoje ??= Dinheiro::hoje();
        $estoque = 0;
        $venda = 0;
        $pecas = 0;
        foreach (Estoque::pecas()->where('saldo', '>', 0) as $p) {
            $estoque += $p->saldo * $p->custo;
            $pix = $p->preco_pix_manual !== null ? (int) round($p->preco_pix_manual * 100) : Precos::sugerido($p->custo);
            $venda += $p->saldo * $pix;
            $pecas += $p->saldo;
        }
        $receber = Recebiveis::vendas(null, $hoje);
        $caixa = Caixa::saldos()->reject(fn ($c) => $c->mistura_pf)->sum('saldo');

        return [
            'estoque' => $estoque, 'estoque_venda' => $venda, 'pecas' => $pecas,
            'receber' => $receber->sum('falta'), 'atraso' => $receber->sum('atraso'),
            'caixa' => $caixa, 'total' => $estoque + $receber->sum('falta') + max(0, $caixa),
        ];
    }

    /**
     * Formas de pagamento do mês: como as clientes pagaram (vendido) ou o que entrou (recebido).
     *
     * @return Collection<int, object{nome: string, valor: int}>
     */
    public static function formas(string $mes, string $visao = 'vendido'): Collection
    {
        if ($visao === 'recebido') {
            $linhas = DB::table('recebimentos')->whereNull('estornado_em')->whereRaw("DATE_FORMAT(data, '%Y-%m') = ?", [$mes])
                ->groupBy('forma')->get(['forma', DB::raw('SUM(valor) as v')]);
            $nomes = Recebimentos::FORMAS;
        } else {
            $linhas = DB::table('vendas')->whereNull('cancelada_em')->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes])
                ->groupBy('forma')->get(['forma', DB::raw('SUM(valor) as v')]);
            $nomes = Vendas::FORMAS;
        }

        return $linhas->map(fn ($l) => (object) ['nome' => $nomes[$l->forma] ?? $l->forma, 'valor' => self::c($l->v)])
            ->sortByDesc('valor')->values();
    }

    /**
     * O que mais vende, por tipo de peça (vendas com a peça ligada + ajustes "vendida sem registro").
     *
     * @return Collection<int, object{tipo: string, vendidas: int, disponiveis: int}>
     */
    public static function tipos(): Collection
    {
        $vendidas = DB::table('venda_itens as i')->join('vendas as v', 'v.id', '=', 'i.venda_id')->join('produtos as p', 'p.id', '=', 'i.produto_id')
            ->whereNull('v.cancelada_em')->groupBy('p.tipo')->select('p.tipo', DB::raw('SUM(i.quantidade) as q'))->pluck('q', 'tipo');
        $semRegistro = DB::table('ajustes_estoque as a')->join('produtos as p', 'p.id', '=', 'a.produto_id')
            ->whereNull('a.estornado_em')->where('a.motivo', 'vendida_sem_registro')->groupBy('p.tipo')
            ->select('p.tipo', DB::raw('SUM(a.quantidade) as q'))->pluck('q', 'tipo');
        $saldo = Estoque::pecas()->groupBy('tipo')->map(fn ($g) => $g->sum(fn ($p) => max(0, $p->saldo)));

        return collect(Notas::TIPOS)->map(fn ($nome, $tipo) => (object) [
            'tipo' => $nome,
            'vendidas' => (int) ($vendidas[$tipo] ?? 0) + (int) ($semRegistro[$tipo] ?? 0),
            'disponiveis' => (int) ($saldo[$tipo] ?? 0),
        ])->filter(fn ($t) => $t->vendidas > 0 || $t->disponiveis > 0)
            ->sortBy([['vendidas', 'desc'], ['disponiveis', 'desc']])->values();
    }

    /**
     * Esta semana: parcelas que vencem em até 7 dias (atrasadas primeiro) e contas a pagar em até 7 dias.
     *
     * @return array{entra: Collection, sai: Collection}
     */
    public static function semana(?string $hoje = null): array
    {
        $hoje ??= Dinheiro::hoje();
        $limite = CarbonImmutable::parse($hoje)->addDays(7)->toDateString();

        $entra = Recebiveis::emAberto($hoje)->filter(fn ($x) => $x->parcela->vencimento <= $limite)->values();
        $sai = DB::table('lancamentos_caixa')->whereNull('estornado_em')->where('situacao', 'a_pagar')
            ->where('data', '<=', $limite)->orderBy('data')->get(['id', 'data', 'descricao', 'valor']);

        return ['entra' => $entra, 'sai' => $sai];
    }

    /**
     * Previsão do que vai entrar: parcelas em aberto (cliente e maquininha) por mês de vencimento, a partir
     * de hoje; o que já venceu e não foi pago fica em "atraso". Só o que já foi vendido (não estima vendas futuras).
     *
     * @return object{atraso: object{valor: int, n: int}, meses: Collection<int, object{mes: string, valor: int, n: int, maquininha: int, itens: Collection}>}
     */
    public static function previsao(?string $hoje = null): object
    {
        $hoje ??= Dinheiro::hoje();
        $aberto = Recebiveis::emAberto($hoje);
        $atraso = $aberto->filter(fn ($x) => $x->parcela->vencimento < $hoje);

        return (object) [
            'atraso' => (object) ['valor' => $atraso->sum(fn ($x) => $x->parcela->falta), 'n' => $atraso->count()],
            'meses' => $aberto->filter(fn ($x) => $x->parcela->vencimento >= $hoje)
                ->groupBy(fn ($x) => substr($x->parcela->vencimento, 0, 7))->sortKeys()
                ->map(fn ($g, $mes) => (object) [
                    'mes' => $mes, 'valor' => $g->sum(fn ($x) => $x->parcela->falta), 'n' => $g->count(),
                    'maquininha' => $g->filter(fn ($x) => $x->parcela->pagador === 'maquininha')->sum(fn ($x) => $x->parcela->falta),
                    'itens' => $g->values(),
                ])->values(),
        ];
    }

    /** "▲ 12% em relação a out" / sem base. */
    public static function variacao(int $atual, ?int $anterior, ?string $nomeAnterior): array
    {
        if ($nomeAnterior === null) {
            return ['Primeiro mês registrado', ''];
        }
        if (! $anterior) {
            return ["Sem base em {$nomeAnterior} para comparar", ''];
        }
        $v = ($atual - $anterior) / $anterior;
        $seta = $v > 0 ? '▲ ' : ($v < 0 ? '▼ ' : '');

        return [$seta.number_format(abs($v) * 100, 0, ',', '.')."% em relação a {$nomeAnterior}", $v > 0 ? 'sobe' : ($v < 0 ? 'desce' : '')];
    }

    public static function nomeMes(string $mes, bool $curto = false): string
    {
        $d = CarbonImmutable::parse($mes.'-01')->locale('pt_BR');

        return $curto ? rtrim($d->translatedFormat('M'), '.') : ucfirst($d->translatedFormat('F \d\e Y'));
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
