<?php

namespace App\Services\Loja;

use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Metas e lucro, em centavos:
 * - meta automática = média dos até 3 meses anteriores com venda × (1 + meta_crescimento), para cima em R$ 50;
 *   o dono pode definir a meta de um mês (com motivo) e voltar ao automático (metas_mensais.ativa = false);
 * - lucro da venda = valor × (1 − despesas) − custo das peças; venda com peça sem código usa a margem média do
 *   estoque (o lucro fica "aproximado"); reinvestir = lucro × % reinvestido.
 */
final class Metas
{
    public const ARREDONDA = 5000; // R$ 50

    /**
     * Um mês com meta, vendido, lucro e situação.
     *
     * @param  Collection<int, object>  $meses  de Painel::meses()
     */
    public static function doMes(string $mes, Collection $meses, ?string $hoje = null): object
    {
        $hoje ??= Dinheiro::hoje();
        $i = $meses->search(fn ($m) => $m->mes === $mes);
        $linha = $i === false ? (object) ['mes' => $mes, 'vendido' => 0, 'vendas' => 0, 'recebido' => 0] : $meses[$i];
        $anteriores = $i === false ? $meses->filter(fn ($m) => $m->mes < $mes)->values() : $meses->slice(0, $i)->values();

        $auto = self::automatica($anteriores);
        $definida = DB::table('metas_mensais')->where('mes', $mes.'-01')->where('ativa', true)->first();
        $meta = $definida ? self::c($definida->valor) : $auto;
        $lucro = self::lucro($mes);
        $atual = $mes === substr($hoje, 0, 7);
        $futuro = $mes > substr($hoje, 0, 7);
        $prog = $meta ? $linha->vendido / $meta : 0;
        $fimDoMes = CarbonImmutable::parse($hoje)->endOfMonth();

        [$situacao, $tom] = match (true) {
            ! $meta => ['Sem base ainda', 'neutro'],
            $futuro => ['Ainda não começou', 'neutro'],
            $prog >= 1 => ['Meta batida', 'ok'],
            $atual => ['Faltam '.Dinheiro::reais(max(0, $meta - $linha->vendido), true), 'atencao'],
            default => ['Fechou em '.number_format($prog * 100, 0, ',', '.').'%', 'ruim'],
        };

        return (object) [
            'mes' => $mes, 'vendido' => $linha->vendido, 'vendas' => $linha->vendas, 'recebido' => $linha->recebido,
            'meta' => $meta, 'automatica' => $auto, 'definida' => $definida, 'progresso' => $prog,
            'falta' => max(0, $meta - $linha->vendido), 'dias' => $atual ? (int) CarbonImmutable::parse($hoje)->diffInDays($fimDoMes) + 1 : 0,
            'situacao' => $situacao, 'tom' => $tom, 'atual' => $atual, 'futuro' => $futuro,
            'lucro' => $lucro['lucro'], 'aproximado' => $lucro['aproximado'],
            'margem' => $linha->vendido ? $lucro['lucro'] / $linha->vendido : $lucro['margem_estoque'],
            'reinvestir' => (int) round($lucro['lucro'] * Precos::premissa('reinvestir')),
            'ticket' => $linha->vendas ? intdiv($linha->vendido, $linha->vendas) : 0,
        ];
    }

    /** @param  Collection<int, object>  $anteriores  meses antes do escolhido, em ordem */
    public static function automatica(Collection $anteriores): int
    {
        $base = $anteriores->slice(-3)->filter(fn ($m) => $m->vendido > 0);
        if ($base->isEmpty()) {
            return 0;
        }
        $media = $base->avg('vendido') * (1 + Precos::premissa('meta_crescimento'));

        return (int) (ceil($media / self::ARREDONDA) * self::ARREDONDA);
    }

    /** @return array{lucro: int, aproximado: bool, margem_estoque: float} */
    public static function lucro(string $mes): array
    {
        $d = Precos::premissa('despesas_sem_cartao');
        $margem = self::margemDoEstoque();
        $vendas = DB::table('vendas')->whereNull('cancelada_em')->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes])->get(['id', 'valor']);
        $itens = DB::table('venda_itens')->whereIn('venda_id', $vendas->pluck('id'))->get(['venda_id', 'produto_id', 'quantidade'])->groupBy('venda_id');
        $custos = Estoque::custos($itens->flatten()->pluck('produto_id')->filter()->unique()->values()->all());

        $lucro = 0.0;
        $aproximado = false;
        foreach ($vendas as $v) {
            $valor = self::c($v->valor);
            $lista = $itens[$v->id] ?? collect();
            if ($lista->isNotEmpty() && $lista->every(fn ($i) => $i->produto_id && isset($custos[$i->produto_id]))) {
                $lucro += $valor * (1 - $d) - $lista->sum(fn ($i) => $custos[$i->produto_id] * $i->quantidade);
            } else {
                $lucro += $valor * $margem;
                $aproximado = true;
            }
        }

        return ['lucro' => (int) round($lucro), 'aproximado' => $aproximado, 'margem_estoque' => $margem];
    }

    /** Margem líquida média das peças disponíveis pelo preço do Pix (despesas sem a folga de cartão). */
    public static function margemDoEstoque(): float
    {
        $d = Precos::premissa('despesas_sem_cartao');
        $venda = 0;
        $lucro = 0;
        foreach (Estoque::pecas()->where('saldo', '>', 0) as $p) {
            $pix = $p->preco_pix_manual !== null ? (int) round($p->preco_pix_manual * 100) : Precos::sugerido($p->custo);
            $venda += $p->saldo * $pix;
            $lucro += $p->saldo * ($pix * (1 - $d) - $p->custo);
        }

        return $venda ? $lucro / $venda : 0.0;
    }

    /** O dono define a meta de um mês (atual ou futuro), com motivo. */
    public static function definir(string $mes, int $valor, ?string $motivo): void
    {
        self::exigirMesAberto($mes);
        if ($valor <= 0) {
            throw new Recusa('A meta precisa ser maior que zero.');
        }
        try {
            $dia = $mes.'-01';
            $existe = DB::table('metas_mensais')->where('mes', $dia)->first();
            $dados = ['valor' => Dinheiro::decimal($valor), 'motivo' => filled($motivo) ? trim($motivo) : null, 'ativa' => true, 'updated_at' => now()];
            if ($existe) {
                DB::table('metas_mensais')->where('id', $existe->id)->update($dados);
            } else {
                DB::table('metas_mensais')->insert($dados + ['id' => (string) Str::uuid(), 'mes' => $dia, 'created_at' => now()]);
            }
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    public static function voltarAutomatica(string $mes): void
    {
        self::exigirMesAberto($mes);
        DB::table('metas_mensais')->where('mes', $mes.'-01')->update(['ativa' => false, 'updated_at' => now()]);
    }

    /** Investimento do dono (notas pagas por ele) e quanto o lucro acumulado já devolveu. */
    public static function investimentoDaDona(Collection $meses): array
    {
        $investido = self::c(DB::table('notas_fiscais')->whereNull('cancelada_em')->where('paga_por', 'dono')->sum('valor'));
        $lucro = $meses->sum(fn ($m) => self::lucro($m->mes)['lucro']);

        return ['investido' => $investido, 'lucro' => $lucro, 'devolvido' => $investido ? min(1, max(0, $lucro / $investido)) : 0];
    }

    /** Mês que já passou fica com a meta que tinha: nem nova meta, nem volta ao automático. */
    private static function exigirMesAberto(string $mes): void
    {
        if ($mes < substr(Dinheiro::hoje(), 0, 7)) {
            throw new Recusa('Mês que já passou fica com a meta que tinha.');
        }
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
