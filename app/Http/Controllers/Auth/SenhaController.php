<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auditoria;
use App\Services\Sessoes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Trocar a senha de reserva. Obrigatório para quem entrou com a senha temporária; depois disso,
 * disponível a qualquer momento. Pede a senha atual; os outros aparelhos saem na hora.
 */
class SenhaController extends Controller
{
    public function edit(Request $request): View
    {
        abort_unless(SessaoController::senhaLigada() || $request->session()->get('trocar_senha'), 404);

        return view('auth.trocar-senha', ['obrigatoria' => (bool) $request->session()->get('trocar_senha')]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(SessaoController::senhaLigada() || $request->session()->get('trocar_senha'), 404);

        $pessoa = $request->user();

        $dados = $request->validate([
            'senha_atual' => ['required', 'string', 'current_password'],
            'senha' => ['required', 'string', 'confirmed', 'different:senha_atual', Password::defaults()],
        ], [
            'senha_atual.current_password' => 'A senha atual não confere.',
            'senha.different' => 'A senha nova precisa ser diferente da atual.',
        ]);

        // Token de lembrete novo: os "lembrar de mim" dos outros aparelhos deixam de valer.
        $pessoa->forceFill([
            'password' => $dados['senha'],
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        // Este aparelho, se estava lembrado, continua lembrado (com o token novo).
        if ($request->cookies->has(Auth::guard()->getRecallerName())) {
            Auth::login($pessoa, true);
        }

        $request->session()->forget('trocar_senha');
        $request->session()->regenerate();
        Sessoes::encerrarTodas($pessoa, exceto: $request->session()->getId());
        Auditoria::registrar('PASSWORD_CHANGED', 'users', $pessoa->getKey());

        return redirect()->route('inicio')->with('status', 'Senha alterada. Os outros aparelhos foram desconectados.');
    }
}
