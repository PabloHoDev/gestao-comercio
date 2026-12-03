<?php

namespace App\Http\Controllers\Loja;

use App\Services\Loja\Busca;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Busca geral: clientes, vendas, peças, fornecedores, lançamentos do caixa e recebimentos (lupa ou atalho "/" e Ctrl+K). */
class BuscaController extends Base
{
    public function __invoke(Request $request): View
    {
        $q = mb_substr(trim((string) $request->query('q')), 0, 80);

        return view('loja.busca', ['q' => $q, 'grupos' => Busca::procurar($q)]);
    }
}
