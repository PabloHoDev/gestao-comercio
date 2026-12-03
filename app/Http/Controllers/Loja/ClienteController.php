<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\Cliente;
use App\Services\Loja\Clientes;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Clientes: números, filtros (situação e relacionamento), busca, ficha editável e "Cobrar no WhatsApp". */
class ClienteController extends Base
{
    public function index(Request $request): View
    {
        $todas = Clientes::lista(Dinheiro::hoje());
        $situacao = array_key_exists($s = (string) $request->query('situacao'), Clientes::SITUACOES) ? $s : '';
        $relacao = array_key_exists($r = (string) $request->query('tipo'), Clientes::RELACOES) ? $r : '';
        $busca = trim((string) $request->query('q'));
        $palavras = $busca === '' ? [] : preg_split('/\s+/', Str::ascii(mb_strtolower($busca)));

        $achadas = $todas->filter(function ($c) use ($palavras) {
            $texto = Str::ascii(mb_strtolower($c->nome.' '.preg_replace('/\D/', '', (string) $c->cliente->whatsapp)));

            return collect($palavras)->every(fn ($p) => str_contains($texto, $p));
        });

        return view('loja.clientes.index', [
            'todas' => $todas,
            'achadas' => $achadas,
            'lista' => $achadas->filter(fn ($c) => (! $situacao || $c->situacao === $situacao) && (! $relacao || $c->relacao === $relacao))->values(),
            'situacao' => $situacao, 'relacao' => $relacao, 'busca' => $busca,
        ]);
    }

    public function show(Cliente $cliente): View
    {
        return view('loja.clientes.show', ['c' => Clientes::ficha($cliente, Dinheiro::hoje()), 'hoje' => Dinheiro::hoje()]);
    }

    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'whatsapp' => ['nullable', 'string', 'max:25'],
            'cliente_desde' => ['nullable', 'date_format:Y-m-d'],
            'preferencias' => ['nullable', 'string', 'max:500'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ], [], ['cliente_desde' => 'cliente desde', 'preferencias' => 'preferências', 'observacoes' => 'observações']);

        return $this->tentar(fn () => Clientes::atualizar($cliente, $d), 'Ficha salva.', fn () => redirect()->route('clientes.show', $cliente));
    }
}
