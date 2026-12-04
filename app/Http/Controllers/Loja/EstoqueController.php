<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\AjusteEstoque;
use App\Models\Loja\Campanha;
use App\Models\Loja\Conta;
use App\Models\Loja\Fornecedor;
use App\Models\Loja\NotaFiscal;
use App\Models\Loja\Produto;
use App\Models\Loja\TrocaFornecedor;
use App\Services\Loja\Estoque;
use App\Services\Loja\Fotos;
use App\Services\Loja\Notas;
use App\Services\Loja\NotaXml;
use App\Services\Loja\Pecas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Estoque: peças com saldo e preços, notas fiscais e peças avulsas (lançar e "Apagar") e ajustes (vendida sem registro, devolução…). */
class EstoqueController extends Base
{
    public function index(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $campanha = Campanha::vigente($hoje);
        $filtro = in_array($request->query('ver'), ['disponiveis', 'paradas', 'sem_foto', 'sem_saldo', 'todas'], true) ? $request->query('ver') : 'disponiveis';
        $parada = Estoque::diasParada($hoje);
        $busca = Str::lower(Str::ascii(trim((string) $request->query('q'))));

        $todas = Estoque::pecas()->each(fn ($p) => $p->foto_url = Fotos::url($p));
        $tipo = array_key_exists($t = (string) $request->query('tipo'), Notas::TIPOS) ? $t : '';
        $passa = fn ($p, string $f) => match ($f) {
            'disponiveis' => $p->saldo > 0, 'sem_saldo' => $p->saldo <= 0,
            'paradas' => ($parada[$p->id] ?? 0) >= Estoque::PARADA_DIAS,
            'sem_foto' => $p->saldo > 0 && ! $p->foto_url, default => true,
        };
        $acha = fn ($p) => $busca === '' || str_contains(Str::lower(Str::ascii($p->codigo.' '.$p->ref_site.' '.$p->descricao)), $busca);
        $url = fn (array $muda) => route('estoque.index', array_filter(array_merge(['ver' => $filtro, 'tipo' => $tipo, 'q' => $request->query('q')], $muda)));
        $achadas = $todas->filter($acha);
        $filtros = collect(['disponiveis' => 'Disponíveis', 'paradas' => 'Paradas 60+ dias', 'sem_foto' => 'Sem foto', 'sem_saldo' => 'Sem unidade', 'todas' => 'Todas'])
            ->map(fn ($nome, $f) => [$f, $nome, $achadas->filter(fn ($p) => $passa($p, $f) && (! $tipo || $p->tipo === $tipo))->count(), $url(['ver' => $f])])->values()->all();
        $doFiltro = $achadas->filter(fn ($p) => $passa($p, $filtro));
        $tipos = collect(['' => 'Todos os tipos'] + Notas::TIPOS)
            ->map(fn ($nome, $t) => [$t, $nome, $t === '' ? $doFiltro->count() : $doFiltro->where('tipo', $t)->count(), $url(['tipo' => $t])])
            ->filter(fn ($x) => $x[0] === '' || $x[2] > 0 || $x[0] === $tipo)->values()->all();

        $pecas = $todas->filter(fn ($p) => ! $tipo || $p->tipo === $tipo)
            ->filter(fn ($p) => match ($filtro) {
                'disponiveis' => $p->saldo > 0, 'sem_saldo' => $p->saldo <= 0,
                'paradas' => ($parada[$p->id] ?? 0) >= Estoque::PARADA_DIAS,
                'sem_foto' => $p->saldo > 0 && ! $p->foto_url, default => true
            })
            ->filter(fn ($p) => $busca === '' || str_contains(Str::lower(Str::ascii($p->codigo.' '.$p->ref_site.' '.$p->descricao)), $busca))
            ->sortByDesc(fn ($p) => $filtro === 'paradas' ? $parada[$p->id] : 0)
            ->map(function ($p) use ($hoje, $campanha, $parada) {
                $p->parada = $parada[$p->id] ?? null;
                $p->preco = Precos::daPeca($p, $p->custo, $hoje, $campanha); // com a campanha, se a peça estiver nela
                $pix = $p->preco_pix_manual !== null ? (int) round($p->preco_pix_manual * 100) : Precos::sugerido($p->custo);
                $p->normal = ['pix' => $pix, 'cartao' => Precos::cartao($pix)]; // preço normal (volta depois da campanha)

                return $p;
            })->values();

        return view('loja.estoque.index', [
            'pecas' => $pecas, 'filtro' => $filtro, 'filtros' => $filtros, 'tipos' => $tipos, 'tipo' => $tipo, 'busca' => $request->query('q'), 'campanha' => $campanha, 'hoje' => $hoje,
            'unidades' => $todas->where('saldo', '>', 0)->sum('saldo'),
            'semFoto' => $todas->filter(fn ($p) => $p->saldo > 0 && ! $p->foto_url)->count(),
            'paradas' => collect($parada)->filter(fn ($d) => $d >= Estoque::PARADA_DIAS)->count(),
        ]);
    }

    /** Editar a peça: descrição, tipo, referência do site, preço manual no Pix e observação (o código não muda). */
    public function editarPeca(Request $request, Produto $produto): RedirectResponse
    {
        $d = $request->validate([
            'descricao' => ['required', 'string', 'max:200'],
            'tipo' => ['required', Rule::in(array_keys(Notas::TIPOS))],
            'ref_site' => ['nullable', 'string', 'max:10'],
            'preco_pix' => self::valor(false),
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [], ['descricao' => 'descrição', 'ref_site' => 'referência do site', 'preco_pix' => 'preço no Pix', 'observacao' => 'observação']);

        return $this->tentar(fn () => Pecas::editar($produto, $d), "Peça {$produto->codigo} atualizada.",
            fn () => redirect()->to(url()->previous(route('estoque.index'))));
    }

    /** Foto da peça (enviada pelo app ou a do site), só para quem está logado. */
    public function foto(Produto $produto): BinaryFileResponse
    {
        $arquivo = Fotos::arquivo($produto) ?? abort(404);

        return response()->file($arquivo, ['Cache-Control' => 'private, max-age=604800']);
    }

    public function salvarFoto(Request $request, Produto $produto): RedirectResponse
    {
        $request->validate(['foto' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp']], [], ['foto' => 'foto']);

        return $this->tentar(fn () => Fotos::salvar($produto, $request->file('foto')), "Foto da peça {$produto->codigo} salva.",
            fn () => redirect()->to(url()->previous(route('estoque.index'))));
    }

    public function notas(): View
    {
        return view('loja.estoque.notas', [
            'hoje' => Dinheiro::hoje(), 'tipos' => Notas::TIPOS,
            'notas' => NotaFiscal::query()->with(['fornecedor', 'itens.produto', 'trocas.saiu', 'trocas.entrou'])->orderByDesc('emissao')->orderByDesc('created_at')->get(),
            'ajustes' => AjusteEstoque::query()->with('produto')->whereNull('estornado_em')->orderByDesc('data')->orderByDesc('created_at')->limit(40)->get(),
        ]);
    }

    public function novaNota(): View
    {
        return $this->formularioNota(avulsa: false);
    }

    /** Peça avulsa: o mesmo formulário, sem número nem valor (o sistema numera AV-001… e soma as peças). */
    public function novaAvulsa(): View
    {
        return $this->formularioNota(avulsa: true);
    }

    private function formularioNota(bool $avulsa): View
    {
        return view('loja.estoque.nota', [
            'avulsa' => $avulsa,
            'proximoAvulso' => $avulsa ? Notas::proximoAvulso() : null,
            'hoje' => Dinheiro::hoje(),
            'fornecedores' => Fornecedor::query()->orderBy('nome')->pluck('nome'),
            'produtos' => Produto::query()->orderBy('codigo')->get(['codigo', 'descricao', 'tipo']),
            'contas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
        ]);
    }

    /** Importar nota pelo XML da NF-e: escolher o arquivo. */
    public function importarNota(): View
    {
        return view('loja.estoque.importar');
    }

    /** Lê o XML e abre o formulário da nota preenchido para conferir (nada é gravado; o XML não é guardado). */
    public function lerXml(Request $request): RedirectResponse
    {
        $request->validate(['xml' => ['required', 'file', 'max:1024', 'extensions:xml']], [], ['xml' => 'arquivo XML']);

        try {
            $nota = NotaXml::ler((string) file_get_contents($request->file('xml')->getRealPath()));
        } catch (Recusa $e) {
            return back()->withErrors(['xml' => $e->getMessage()]);
        }
        $reais = fn (int $c) => number_format($c / 100, 2, ',', '.');

        return redirect()->route('estoque.notas.create')->withInput([
            'fornecedor' => $nota['fornecedor'], 'cnpj' => $nota['cnpj'], 'numero' => $nota['numero'], 'emissao' => $nota['emissao'],
            'valor' => $reais($nota['valor']), 'paga_por' => 'dono',
            'itens' => array_map(fn ($i) => ['codigo' => $i['codigo'], 'descricao' => $i['descricao'], 'tipo' => '',
                'quantidade' => $i['quantidade'], 'custo' => $reais($i['custo']), 'desconto' => $i['desconto'] ? $reais($i['desconto']) : ''], $nota['itens']),
        ])->with('importacao', $nota['avisos']);
    }

    public function salvarNota(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'fornecedor' => ['required', 'string', 'max:150'],
            'cnpj' => ['nullable', 'string', 'max:20'],
            'numero' => ['required', 'string', 'max:30'],
            'valor' => self::valor(),
            ...self::regrasDaEntrada(),
        ], [], ['fornecedor' => 'fornecedor', 'numero' => 'número da nota', 'emissao' => 'emissão', 'valor' => 'valor da nota', 'paga_por' => 'quem pagou']);

        if (($itens = self::itensDaEntrada($d)) instanceof RedirectResponse) {
            return $itens;
        }

        return $this->tentar(fn () => Notas::lancar([
            ...self::dadosDaEntrada($d, $itens), 'numero' => $d['numero'], 'valor' => self::centavos($d['valor']), 'cnpj' => $d['cnpj'] ?? null,
        ]), 'Nota lançada. As peças já estão no estoque.', fn () => redirect()->route('estoque.notas'));
    }

    public function salvarAvulsa(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'fornecedor' => ['nullable', 'string', 'max:150'],
            ...self::regrasDaEntrada(),
        ], [], ['fornecedor' => 'comprada de', 'emissao' => 'data da compra', 'paga_por' => 'quem pagou']);

        if (($itens = self::itensDaEntrada($d)) instanceof RedirectResponse) {
            return $itens;
        }

        try {
            $nota = Notas::lancarAvulsa(self::dadosDaEntrada($d, $itens));
        } catch (Recusa $e) {
            return back()->withInput()->withErrors(['geral' => $e->getMessage()]);
        }

        return redirect()->route('estoque.notas')->with('status', "Peça avulsa {$nota->numero} lançada. As peças já estão no estoque.");
    }

    /** Regras comuns à nota fiscal e à peça avulsa (quem pagou, conta e as peças). */
    private static function regrasDaEntrada(): array
    {
        return [
            'emissao' => ['required', 'date_format:Y-m-d'],
            'paga_por' => ['required', Rule::in(['dono', 'loja'])],
            'forma_pagamento' => ['nullable', 'string', 'max:60'],
            'conta_id' => ['nullable', 'uuid', 'exists:contas,id'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'itens' => ['required', 'array', 'min:1', 'max:100'],
            'itens.*.codigo' => ['nullable', 'string', 'max:30'],
            'itens.*.descricao' => ['nullable', 'string', 'max:200'],
            'itens.*.tipo' => ['nullable', Rule::in(array_keys(Notas::TIPOS))],
            'itens.*.quantidade' => ['nullable', 'integer', 'between:1,999'],
            'itens.*.custo' => self::valor(false),
            'itens.*.desconto' => self::valor(false),
            'itens.*.preco_pix' => self::valor(false),
        ];
    }

    /** @return list<array<string, mixed>>|RedirectResponse as linhas com código, ou a volta ao formulário se faltar custo */
    private static function itensDaEntrada(array $d): array|RedirectResponse
    {
        $itens = array_values(array_filter($d['itens'], fn ($i) => filled($i['codigo'] ?? null)));
        foreach ($itens as $i) {
            if (self::centavos($i['custo'] ?? null) === null) {
                return back()->withInput()->withErrors(['geral' => 'Informe o custo unitário da peça '.$i['codigo'].'.']);
            }
        }

        return $itens;
    }

    private static function dadosDaEntrada(array $d, array $itens): array
    {
        return [
            'fornecedor' => $d['fornecedor'] ?? null, 'emissao' => $d['emissao'],
            'paga_por' => $d['paga_por'], 'forma_pagamento' => $d['forma_pagamento'] ?? null, 'conta_id' => $d['conta_id'] ?? null,
            'observacao' => $d['observacao'] ?? null,
            'itens' => array_map(fn ($i) => [
                'codigo' => $i['codigo'], 'descricao' => $i['descricao'] ?? null, 'tipo' => $i['tipo'] ?? null,
                'quantidade' => (int) ($i['quantidade'] ?? 1), 'custo' => self::centavos($i['custo']),
                'desconto' => self::centavos($i['desconto'] ?? null) ?? 0, 'preco_pix' => self::centavos($i['preco_pix'] ?? null),
            ], $itens),
        ];
    }

    public function apagarNota(Request $request, NotaFiscal $nota): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Notas::cancelar($nota, $d['motivo']), "{$nota->rotulo()} apagada.", fn () => redirect()->route('estoque.notas'));
    }

    /** Troca com o fornecedor: a peça da nota volta e outra entra no lugar, com o custo da que voltou (sem caixa). */
    public function trocar(Request $request, NotaFiscal $nota): RedirectResponse
    {
        $d = $request->validate([
            'produto_saiu_id' => ['required', 'uuid'],
            'quantidade' => ['required', 'integer', 'between:1,999'],
            'codigo' => ['required', 'string', 'max:30'],
            'descricao' => ['nullable', 'string', 'max:200'],
            'tipo' => ['nullable', Rule::in(array_keys(Notas::TIPOS))],
            'preco_pix' => self::valor(false),
            'data' => ['required', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [], ['produto_saiu_id' => 'peça que volta', 'codigo' => 'código da peça que entra', 'descricao' => 'descrição',
            'preco_pix' => 'preço no Pix', 'observacao' => 'observação']);
        $d['preco_pix'] = self::centavos($d['preco_pix'] ?? null);

        return $this->tentar(fn () => Notas::trocar($nota, $d), 'Troca lançada. A peça nova já está no estoque.',
            fn () => redirect()->route('estoque.notas'));
    }

    public function desfazerTroca(Request $request, TrocaFornecedor $troca): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Notas::desfazerTroca($troca, $d['motivo']), 'Troca desfeita. A peça devolvida voltou ao estoque.',
            fn () => redirect()->route('estoque.notas'));
    }

    public function ajustar(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'produto_id' => ['required', 'uuid', 'exists:produtos,id'],
            'quantidade' => ['required', 'integer', 'between:1,99'],
            'motivo' => ['required', Rule::in(array_keys(Notas::MOTIVOS_AJUSTE))],
            'data' => ['required', 'date_format:Y-m-d'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->tentar(fn () => Notas::ajustar($d), 'Ajuste lançado.', fn () => redirect()->to(url()->previous(route('estoque.index'))));
    }

    public function apagarAjuste(Request $request, AjusteEstoque $ajuste): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Notas::estornarAjuste($ajuste, $d['motivo']), 'Ajuste apagado. A peça voltou ao estoque.',
            fn () => redirect()->route('estoque.notas'));
    }
}
