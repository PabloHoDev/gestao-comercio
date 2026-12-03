<?php

namespace App\Services\Loja;

use App\Support\Dinheiro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Situação das vendas e o que falta receber, em centavos.
 * Cada recebimento (não estornado) paga a parcela dele; recebimento da venda sem parcela vai para as parcelas em
 * aberto, da mais antiga para a mais nova. Parcela vencida com saldo = atrasada. Venda cancelada não entra.
 */
final class Recebiveis
{
    public const QUITADA = 'quitada';

    public const ATRASADA = 'atrasada';

    public const EM_DIA = 'em_dia';

    /**
     * @param  list<string>|null  $vendaIds  null = todas as vendas não canceladas
     * @return Collection<string, object> por venda_id: valor, recebido, falta, situacao, atraso (centavos),
     *                                    proxima (parcela em aberto mais antiga) e parcelas[] (numero, valor, vencimento, pagador, pago, falta, situacao)
     */
    public static function vendas(?array $vendaIds = null, ?string $hoje = null): Collection
    {
        $hoje ??= Dinheiro::hoje();

        $vendas = DB::table('vendas')->whereNull('cancelada_em')
            ->when($vendaIds !== null, fn ($q) => $q->whereIn('id', $vendaIds))
            ->get(['id', 'valor']);
        $ids = $vendas->pluck('id')->all();
        if ($ids === []) {
            return collect();
        }

        $parcelas = DB::table('parcelas')->whereIn('venda_id', $ids)->orderBy('numero')->get()->groupBy('venda_id');
        $recebimentos = DB::table('recebimentos')->whereNull('estornado_em')->whereIn('venda_id', $ids)
            ->orderBy('data')->orderBy('created_at')->get(['venda_id', 'parcela_id', 'valor'])->groupBy('venda_id');

        return $vendas->mapWithKeys(function ($v) use ($parcelas, $recebimentos, $hoje) {
            $lista = ($parcelas[$v->id] ?? collect())->map(fn ($p) => (object) [
                'id' => $p->id, 'numero' => (int) $p->numero, 'valor' => self::c($p->valor), 'vencimento' => $p->vencimento,
                'pagador' => $p->pagador, 'pago' => 0,
            ])->keyBy('id');

            $solto = 0;
            $recebido = 0;
            foreach ($recebimentos[$v->id] ?? [] as $r) {
                $valor = self::c($r->valor);
                $recebido += $valor;
                if ($r->parcela_id && isset($lista[$r->parcela_id])) {
                    $lista[$r->parcela_id]->pago += $valor;
                } else {
                    $solto += $valor;
                }
            }
            // O que sobrou (sem parcela, ou pago a mais numa parcela) cobre as parcelas em aberto, da mais antiga.
            foreach ($lista as $p) {
                $excesso = max(0, $p->pago - $p->valor);
                $p->pago -= $excesso;
                $solto += $excesso;
            }
            foreach ($lista as $p) {
                $usa = min($solto, $p->valor - $p->pago);
                $p->pago += $usa;
                $solto -= $usa;
            }

            $atraso = 0;
            foreach ($lista as $p) {
                $p->falta = $p->valor - $p->pago;
                $p->situacao = match (true) {
                    $p->falta <= 0 => 'paga',
                    $p->vencimento < $hoje => 'atrasada',
                    $p->vencimento === $hoje => 'vence_hoje',
                    default => 'aberta',
                };
                if ($p->situacao === 'atrasada') {
                    $atraso += $p->falta;
                }
            }

            $valor = self::c($v->valor);
            $falta = max(0, $valor - $recebido);

            return [$v->id => (object) [
                'valor' => $valor,
                'recebido' => $recebido,
                'falta' => $falta,
                'atraso' => $atraso,
                'situacao' => $falta <= 0 ? self::QUITADA : ($atraso > 0 ? self::ATRASADA : self::EM_DIA),
                'proxima' => $lista->first(fn ($p) => $p->falta > 0),
                'parcelas' => $lista->values()->all(),
            ]];
        });
    }

    /**
     * Parcelas com saldo a receber, das atrasadas para as futuras.
     *
     * @return Collection<int, object> venda_id, parcela (objeto de vendas()), situacao
     */
    public static function emAberto(?string $hoje = null): Collection
    {
        return self::vendas(null, $hoje)
            ->flatMap(fn ($s, $vendaId) => collect($s->parcelas)->filter(fn ($p) => $p->falta > 0)
                ->map(fn ($p) => (object) ['venda_id' => $vendaId, 'parcela' => $p]))
            ->sortBy(fn ($x) => $x->parcela->vencimento.'-'.str_pad((string) $x->parcela->numero, 2, '0', STR_PAD_LEFT))
            ->values();
    }

    private static function c(string|float|int $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
