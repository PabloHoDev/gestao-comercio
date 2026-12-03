<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\Campanha;
use App\Models\Loja\Venda;
use App\Services\Loja\Caixa;
use App\Services\Loja\Metas;
use App\Services\Loja\Painel;
use App\Support\Dinheiro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Visão geral (protótipo "Como está a loja"): posição de hoje (patrimônio, a receber), o mês escolhido (vendido,
 * recebido, meta), esta semana (entra e sai), gráfico mês a mês, patrimônio, formas de pagamento e o que mais vende.
 */
class InicioController extends Base
{
    public function __invoke(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $meses = Painel::meses($hoje);
        $previsao = Painel::previsao($hoje);
        $futuros = $previsao->meses->pluck('mes')->filter(fn ($m) => $m > substr($hoje, 0, 7))->values();
        $mes = (string) $request->query('mes');
        $mes = $meses->contains('mes', $mes) || $futuros->contains($mes) ? $mes : substr($hoje, 0, 7);
        $futuro = $futuros->contains($mes);
        $i = $meses->search(fn ($m) => $m->mes === $mes);
        $anterior = $i > 0 ? $meses[$i - 1] : null;
        $formas = $request->query('formas') === 'recebido' ? 'recebido' : 'vendido';
        $campanha = Campanha::vigente($hoje);
        $semana = Painel::semana($hoje);

        return view('loja.inicio', [
            'vendasSemana' => Venda::query()->with('cliente')
                ->whereIn('id', $semana['entra']->pluck('venda_id')->unique())->get()->keyBy('id'),
            'hoje' => $hoje,
            'meses' => $meses,
            'mes' => $mes,
            'linha' => $futuro ? (object) ['mes' => $mes, 'vendido' => 0, 'vendas' => 0, 'recebido' => 0] : $meses[$i],
            'futuros' => $futuros, 'futuro' => $futuro, 'previsao' => $previsao,
            'previstoMes' => $previsao->meses->firstWhere('mes', $mes),
            'vendasPrevisao' => Venda::query()->with('cliente')->whereIn('id', $previsao->meses->flatMap->itens->pluck('venda_id')->unique())->get()->keyBy('id'),
            'anterior' => $anterior,
            'nomeAnterior' => $anterior ? Painel::nomeMes($anterior->mes, true) : null,
            'meta' => Metas::doMes($mes, $meses, $hoje),
            'patrimonio' => Painel::patrimonio($hoje),
            'semana' => $semana,
            'formas' => Painel::formas($mes, $formas),
            'visaoFormas' => $formas,
            'tipos' => Painel::tipos(),
            'campanha' => $campanha,
            'campanhaQtd' => $campanha ? DB::table('vendas')->whereNull('cancelada_em')->where('campanha_id', $campanha->id)->count() : 0,
            'campanhaTotal' => $campanha ? (int) round(((float) DB::table('vendas')->whereNull('cancelada_em')->where('campanha_id', $campanha->id)->sum('valor')) * 100) : 0,
            'contas' => Caixa::saldos(),
            'vendasSemPeca' => Venda::query()->with('cliente')->whereNull('cancelada_em')->semPeca()->orderBy('numero')->get(),
        ]);
    }
}
