<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Demo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** "Entrar na demonstração": só existe com LOJA_DEMO=true; entra na pessoa fictícia criada pelo demo:recriar. */
class DemonstracaoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless(Demo::ligada(), 404);

        $pessoa = User::query()->where('email', Demo::EMAIL)->where('active', true)->first();
        if (! $pessoa) {
            throw ValidationException::withMessages(['email' => 'A demonstração está sendo preparada. Tente de novo em alguns minutos.']);
        }

        return SessaoController::concluirLogin($request, $pessoa, 'LOGIN_DEMO', lembrar: false);
    }
}
