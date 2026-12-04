<?php

namespace App\Http\Controllers\Loja;

use App\Services\Loja\Conferencia;
use App\Services\Loja\Configuracoes;
use App\Services\Loja\Maquininhas;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Configurações: premissas e taxas da maquininha. Só o papel admin; o dono recebe 403. */
class ConfiguracaoController extends Base
{
    public function index(Request $request): View
    {
        self::soAdmin($request);
        $hoje = Dinheiro::hoje();

        return view('loja.configuracoes', [
            'premissas' => DB::table('parametros')->orderBy('chave')->get(),
            'faixas' => Maquininhas::faixas($hoje), 'hoje' => $hoje,
        ]);
    }

    public function premissas(Request $request): RedirectResponse
    {
        self::soAdmin($request);
        $d = $request->validate(['p' => ['required', 'array'], 'p.*' => ['required', 'string', 'max:12']], [], ['p.*' => 'premissa']);

        $novas = [];
        foreach ($d['p'] as $chave => $texto) {
            $v = self::numero($texto);
            if ($v === null) {
                return back()->withInput()->withErrors(['geral' => 'Use só números, por exemplo 17 ou 4,5.']);
            }
            $novas[(string) $chave] = (Configuracoes::UNIDADES[$chave] ?? 'pct') === 'pct' ? $v / 100 : $v;
        }

        return $this->tentar(fn () => Configuracoes::salvarPremissas($novas), 'Premissas salvas.', fn () => redirect()->route('configuracoes'));
    }

    public function taxas(Request $request): RedirectResponse
    {
        self::soAdmin($request);
        $d = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'f' => ['required', 'array', 'max:10'],
            'f.*.debito' => ['required', 'string', 'max:8'], 'f.*.c1' => ['required', 'string', 'max:8'],
            'f.*.c2' => ['nullable', 'string', 'max:8'], 'f.*.c3' => ['required', 'string', 'max:8'],
        ], [], ['desde' => 'vigente desde']);

        $taxas = [];
        foreach (array_values($d['f']) as $f) {
            $linha = [];
            foreach (['debito', 'c1', 'c2', 'c3'] as $k) {
                $v = blank($f[$k] ?? null) ? null : self::numero($f[$k]);
                if ($v === null && ($k !== 'c2' || filled($f[$k] ?? null))) {
                    return back()->withInput()->withErrors(['geral' => 'Use só números nas taxas, por exemplo 1,69.']);
                }
                $linha[$k] = $v === null ? null : $v / 100;
            }
            $taxas[] = $linha;
        }

        return $this->tentar(fn () => Configuracoes::salvarTaxas($d['desde'], $taxas),
            'Taxas salvas, valendo a partir de '.Dinheiro::data($d['desde']).'.', fn () => redirect()->route('configuracoes'));
    }

    /** Conferência dos registros (a mesma do comando loja:conferir), na hora. */
    public function conferencia(Request $request): View
    {
        self::soAdmin($request);
        $verificacoes = Conferencia::rodar();

        return view('loja.conferencia', ['verificacoes' => $verificacoes, 'resumo' => Conferencia::resumo($verificacoes)]);
    }

    private static function soAdmin(Request $request): void
    {
        abort_unless($request->user()?->ehAdmin(), 403);
    }

    /** "4,5" / "17" / "0,045" → float; null se não for número. */
    private static function numero(string $texto): ?float
    {
        $t = str_replace(['%', ' '], '', trim($texto));
        $t = str_contains($t, ',') ? str_replace(['.', ','], ['', '.'], $t) : $t;

        return is_numeric($t) ? (float) $t : null;
    }
}
