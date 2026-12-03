<?php

namespace App\Http\Controllers\Loja;

use App\Services\Loja\Maquininhas;
use App\Services\Loja\Painel;
use App\Support\Dinheiro;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Maquininhas: faixa do mês, vendas no cartão, mês a mês, taxas por faixa, como a loja cobra e simulador. */
class MaquininhaController extends Base
{
    public function __invoke(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $meses = Painel::meses($hoje)->pluck('mes');
        $mes = $meses->contains($m = (string) $request->query('mes')) ? $m : substr($hoje, 0, 7);
        $valor = Dinheiro::centavos((string) $request->query('valor'));
        $valor = $valor && $valor > 0 && $valor <= 10000000 ? $valor : 10000;
        $dados = Maquininhas::doMes($mes, $hoje);

        return view('loja.maquininhas', [
            'hoje' => $hoje, 'mes' => $mes, 'meses' => $meses, 'm' => $dados,
            'historico' => Maquininhas::historico($meses->all())->reverse()->values(),
            'valor' => $valor, 'simulacao' => Maquininhas::simular($valor, $dados->faixa),
        ]);
    }
}
