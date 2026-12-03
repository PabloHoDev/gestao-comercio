<?php

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\Recusa;
use App\Support\Dinheiro;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Base das telas da loja: recusa da regra volta para o formulário com a mensagem; sucesso mostra o aviso verde. */
abstract class Base extends Controller
{
    /** @param  Closure(): mixed  $acao  @param  Closure(mixed): RedirectResponse  $depois */
    protected function tentar(Closure $acao, string $ok, Closure $depois): RedirectResponse
    {
        try {
            $resultado = $acao();
        } catch (Recusa $e) {
            return back()->withInput()->withErrors(['geral' => $e->getMessage()]);
        }

        return $depois($resultado)->with('status', $ok);
    }

    protected static function centavos(?string $valor): ?int
    {
        return Dinheiro::centavos($valor);
    }

    /** Regra de validação: valor em reais do jeito que se digita ("89,90", "1.234,56"). */
    protected static function valor(bool $obrigatorio = true): array
    {
        return [$obrigatorio ? 'required' : 'nullable', 'string', 'max:20', function ($campo, $v, $falha) {
            if ($v !== null && $v !== '' && (Dinheiro::centavos($v) === null || Dinheiro::centavos($v) < 0)) {
                $falha('Valor inválido. Use, por exemplo, 89,90.');
            }
        }];
    }
}
