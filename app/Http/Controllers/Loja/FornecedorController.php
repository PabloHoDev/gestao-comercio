<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\Fornecedor;
use App\Services\Loja\Fornecedores;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Fornecedores: lista (com o que falta preencher), ficha editável com notas e pagamentos, e "+ Fornecedor". */
class FornecedorController extends Base
{
    public function index(): View
    {
        return view('loja.fornecedores.index', ['lista' => Fornecedores::lista()]);
    }

    public function create(): View
    {
        return view('loja.fornecedores.form', ['f' => new Fornecedor(['tipo' => 'pecas']), 'linha' => null, 'historico' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(Fornecedores::regras(), [], self::nomes());

        return $this->tentar(fn () => Fornecedores::salvar(null, $d), 'Fornecedor cadastrado.',
            fn ($f) => redirect()->route('fornecedores.show', $f));
    }

    public function show(Fornecedor $fornecedor): View
    {
        return view('loja.fornecedores.form', [
            'f' => $fornecedor,
            'linha' => Fornecedores::lista()->first(fn ($x) => $x->fornecedor->id === $fornecedor->id),
            'historico' => Fornecedores::historico($fornecedor),
        ]);
    }

    public function update(Request $request, Fornecedor $fornecedor): RedirectResponse
    {
        $d = $request->validate(Fornecedores::regras($fornecedor), [], self::nomes());

        return $this->tentar(fn () => Fornecedores::salvar($fornecedor, $d), 'Dados do fornecedor salvos.',
            fn () => redirect()->route('fornecedores.show', $fornecedor));
    }

    private static function nomes(): array
    {
        return ['site' => 'site ou Instagram', 'observacao' => 'observação', 'email' => 'e-mail'];
    }
}
