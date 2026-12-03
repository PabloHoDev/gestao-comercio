<?php

namespace App\Http\Controllers\Loja;

use App\Services\Loja\Metas;
use App\Services\Loja\Painel;
use App\Services\Loja\Precos;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Metas e lucro: meta do mês (automática ou definida pelo dono, inclusive para os próximos meses), lucro e mês a mês. */
class MetasController extends Base
{
    public function index(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $meses = Painel::meses($hoje);
        $proximos = collect([1, 2])->map(fn ($n) => CarbonImmutable::parse($hoje)->startOfMonth()->addMonths($n)->format('Y-m'));
        $opcoes = $meses->pluck('mes')->concat($proximos);
        $mes = (string) $request->query('mes');
        $mes = $opcoes->contains($mes) ? $mes : substr($hoje, 0, 7);

        return view('loja.metas', [
            'hoje' => $hoje, 'mes' => $mes, 'opcoes' => $opcoes,
            'meta' => Metas::doMes($mes, $meses, $hoje),
            'serie' => $meses->map(fn ($m) => Metas::doMes($m->mes, $meses, $hoje))->reverse()->values(),
            'premissas' => [
                'Despesas sobre a venda (sem cartão)' => Precos::premissa('despesas_sem_cartao'),
                'Parte do lucro reinvestida' => Precos::premissa('reinvestir'),
                'Crescimento da meta ao mês' => Precos::premissa('meta_crescimento'),
                'Acréscimo no cartão' => Precos::premissa('acrescimo_cartao'),
            ],
            'margemEstoque' => Metas::margemDoEstoque(),
        ]);
    }

    public function definir(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'mes' => ['required', 'date_format:Y-m'],
            'valor' => self::valor(),
            'motivo' => ['nullable', 'string', 'max:300'],
        ], [], ['valor' => 'meta', 'motivo' => 'motivo']);

        if ($d['mes'] < substr(Dinheiro::hoje(), 0, 7)) {
            return back()->withErrors(['geral' => 'Mês que já passou fica com a meta que tinha.']);
        }

        return $this->tentar(fn () => Metas::definir($d['mes'], self::centavos($d['valor']), $d['motivo'] ?? null),
            'Meta de '.Painel::nomeMes($d['mes']).' definida.', fn () => redirect()->route('metas.index', ['mes' => $d['mes']]));
    }

    public function automatica(Request $request): RedirectResponse
    {
        $d = $request->validate(['mes' => ['required', 'date_format:Y-m']]);
        Metas::voltarAutomatica($d['mes']);

        return redirect()->route('metas.index', ['mes' => $d['mes']])->with('status', 'A meta voltou para a automática.');
    }
}
