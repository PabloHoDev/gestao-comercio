<?php

namespace App\Services\Loja;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saldo de cada conta, em centavos:
 * saldo inicial + recebimentos na conta + entradas − saídas ± transferências. Só o que está pago e não estornado.
 * Nota fiscal paga pelo dono é investimento dele e não sai do caixa (só entra o lançamento que a loja fizer).
 */
final class Caixa
{
    /** @return Collection<int, object> id, nome, tipo, mistura_pf, saldo */
    public static function saldos(?string $ate = null): Collection
    {
        $contas = DB::table('contas')->where('ativa', true)->orderBy('ordem')->get(['id', 'nome', 'tipo', 'mistura_pf', 'saldo_inicial']);

        $recebido = DB::table('recebimentos')->whereNull('estornado_em')->when($ate, fn ($q) => $q->where('data', '<=', $ate))
            ->groupBy('conta_id')->select('conta_id', DB::raw('SUM(valor) as total'))->pluck('total', 'conta_id');

        $lanc = DB::table('lancamentos_caixa as l')->join('categorias_caixa as c', 'c.id', '=', 'l.categoria_id')
            ->whereNull('l.estornado_em')->where('l.situacao', 'pago')->when($ate, fn ($q) => $q->where('l.data', '<=', $ate))
            ->get(['l.conta_id', 'l.conta_destino_id', 'l.valor', 'c.tipo']);

        $mov = [];
        foreach ($lanc as $l) {
            $v = (int) round($l->valor * 100);
            match ($l->tipo) {
                'entrada' => $mov[$l->conta_id] = ($mov[$l->conta_id] ?? 0) + $v,
                'saida' => $mov[$l->conta_id] = ($mov[$l->conta_id] ?? 0) - $v,
                default => [$mov[$l->conta_id] = ($mov[$l->conta_id] ?? 0) - $v, $mov[$l->conta_destino_id] = ($mov[$l->conta_destino_id] ?? 0) + $v],
            };
        }

        return $contas->map(function ($c) use ($recebido, $mov) {
            $c->saldo = (int) round($c->saldo_inicial * 100) + (int) round(((float) ($recebido[$c->id] ?? 0)) * 100) + ($mov[$c->id] ?? 0);
            $c->mistura_pf = (bool) $c->mistura_pf;

            return $c;
        });
    }
}
