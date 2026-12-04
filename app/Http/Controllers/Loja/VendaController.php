<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\Campanha;
use App\Models\Loja\Cliente;
use App\Models\Loja\Conta;
use App\Models\Loja\TrocaCliente;
use App\Models\Loja\Venda;
use App\Models\Loja\VendaItem;
use App\Services\Loja\Estoque;
use App\Services\Loja\Fotos;
use App\Services\Loja\Precos;
use App\Services\Loja\Recebiveis;
use App\Services\Loja\Vendas;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Vendas: lista, nova venda (formato da loja), ficha da venda, troca com a cliente e "Apagar" (cancelar com motivo). */
class VendaController extends Base
{
    public const FILTROS = ['em_dia' => 'Em dia', 'atrasada' => 'Atrasadas', 'quitada' => 'Quitadas', 'sem_peca' => 'Sem peça'];

    public function index(Request $request): View
    {
        $mes = $request->string('mes')->toString();
        $mes = preg_match('/^\d{4}-\d{2}$/', $mes) ? $mes : '';
        $busca = trim($request->string('q')->toString());
        $forma = array_key_exists($f = $request->string('forma')->toString(), Vendas::FORMAS) ? $f : '';
        $ver = $request->boolean('sem_peca') ? 'sem_peca' : $request->string('ver')->toString();
        $ver = array_key_exists($ver, self::FILTROS) ? $ver : '';

        // Mês, busca e forma definem o conjunto; os chips (situação, sem peça) contam e filtram dentro dele.
        $doPeriodo = Venda::query()->with(['cliente', 'itens.produto', 'campanha'])->whereNull('cancelada_em')
            ->when($mes, fn ($q) => $q->whereRaw("DATE_FORMAT(data_compra, '%Y-%m') = ?", [$mes]))
            ->when($busca, fn ($q) => $q->whereHas('cliente', fn ($c) => $c->where('nome', 'like', '%'.addcslashes($busca, '%_\\').'%')))
            ->when($forma, fn ($q) => $q->where('forma', $forma))
            ->orderByDesc('data_compra')->orderByDesc('numero')->get();
        $situacoes = Recebiveis::vendas($doPeriodo->pluck('id')->all());
        $passa = fn (Venda $v, string $f) => match ($f) {
            'sem_peca' => $v->itens->contains(fn ($i) => ! $i->produto_id),
            '' => true,
            default => ($situacoes[$v->id]->situacao ?? null) === $f,
        };
        $url = fn (string $f) => route('vendas.index', array_filter(['ver' => $f, 'mes' => $mes, 'q' => $busca, 'forma' => $forma]));
        $filtros = [['', 'Todas', $doPeriodo->count(), $url('')]];
        foreach (self::FILTROS as $chave => $nome) {
            $filtros[] = [$chave, $nome, $doPeriodo->filter(fn ($v) => $passa($v, $chave))->count(), $url($chave)];
        }

        $meses = DB::table('vendas')->whereNull('cancelada_em')->selectRaw("DISTINCT DATE_FORMAT(data_compra, '%Y-%m') as m")
            ->orderByDesc('m')->pluck('m');

        return view('loja.vendas.index', [
            'vendas' => $doPeriodo->filter(fn ($v) => $passa($v, $ver))->values(),
            'situacoes' => $situacoes, 'filtros' => $filtros, 'ver' => $ver,
            'meses' => $meses, 'mes' => $mes, 'busca' => $busca, 'forma' => $forma, 'hoje' => Dinheiro::hoje(),
        ]);
    }

    public function create(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $campanha = Campanha::vigente($hoje);
        $pecas = Estoque::pecas()->where('saldo', '>', 0)->map(function ($p) use ($hoje, $campanha) {
            $preco = Precos::daPeca($p, $p->custo, $hoje, $campanha);

            return ['id' => $p->id, 'codigo' => $p->codigo, 'ref' => $p->ref_site, 'descricao' => $p->descricao, 'saldo' => $p->saldo,
                'pix' => $preco['pix'], 'cartao' => $preco['cartao'], 'de' => $preco['de'], 'campanha' => $preco['campanha_id'] !== null,
                'foto' => Fotos::url($p)];
        })->values();

        return view('loja.vendas.create', [
            'hoje' => $hoje,
            'campanha' => $campanha,
            'pecas' => $pecas,
            'clientes' => Cliente::query()->orderBy('nome')->pluck('nome'),
            'contas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
            'cliente' => $request->string('cliente')->toString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'cliente' => ['required', 'string', 'max:150'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'data' => ['required', 'date_format:Y-m-d'],
            'forma' => ['required', Rule::in(array_keys(Vendas::FORMAS))],
            'parcelas' => ['nullable', 'integer', 'between:1,6'],
            'primeiro_vencimento' => ['nullable', 'required_if:forma,crediario', 'date_format:Y-m-d'],
            'desconto' => self::valor(false),
            'pago_agora' => ['nullable', 'boolean'],
            'conta_id' => ['nullable', 'uuid', 'exists:contas,id'],
            'observacao' => ['nullable', 'string', 'max:1000'],
            'itens' => ['required', 'array', 'min:1', 'max:30'],
            'itens.*.produto_id' => ['nullable', 'uuid'],
            'itens.*.descricao' => ['nullable', 'string', 'max:200'],
            'itens.*.quantidade' => ['nullable', 'integer', 'between:1,99'],
            'itens.*.preco' => self::valor(false),
        ], [], [
            'cliente' => 'cliente', 'data' => 'data da venda', 'forma' => 'forma de pagamento',
            'primeiro_vencimento' => '1º vencimento', 'itens' => 'peças',
        ]);

        return $this->tentar(fn () => Vendas::registrar([
            'cliente' => $d['cliente'], 'whatsapp' => $d['whatsapp'] ?? null, 'data' => $d['data'], 'forma' => $d['forma'],
            'parcelas' => (int) ($d['parcelas'] ?? 1), 'primeiro_vencimento' => $d['primeiro_vencimento'] ?? null,
            'desconto' => self::centavos($d['desconto'] ?? null) ?? 0, 'pago_agora' => (bool) ($d['pago_agora'] ?? false),
            'conta_id' => $d['conta_id'] ?? null, 'observacao' => $d['observacao'] ?? null,
            'itens' => array_map(fn ($i) => [
                'produto_id' => $i['produto_id'] ?? null, 'descricao' => $i['descricao'] ?? null,
                'quantidade' => (int) ($i['quantidade'] ?? 1), 'preco' => self::centavos($i['preco'] ?? null),
            ], $d['itens']),
        ]), 'Venda registrada.', fn (Venda $v) => redirect()->route('vendas.show', $v));
    }

    public function show(Venda $venda): View
    {
        $venda->load(['cliente', 'itens.produto', 'campanha', 'trocas.novo', 'trocas.devolvido']);

        return view('loja.vendas.show', [
            'venda' => $venda,
            'situacao' => $venda->cancelada_em ? null : Recebiveis::vendas([$venda->id])->first(),
            'recebimentos' => $venda->recebimentos()->with('conta')->orderBy('data')->get(),
            'entregas' => DB::table('lancamentos_caixa')->where('venda_id', $venda->id)->whereNull('estornado_em')->whereNull('recebimento_id')->get(),
            'contas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
            'hoje' => Dinheiro::hoje(),
            'pecasLigar' => ! $venda->cancelada_em && $venda->itens->contains(fn ($i) => ! $i->produto_id) ? self::pecasParaLigar() : collect(),
            'pecasTroca' => ! $venda->cancelada_em && $venda->itens->contains(fn ($i) => $i->produto_id)
                ? Estoque::pecas()->filter(fn ($p) => $p->saldo > 0)->sortBy('codigo')->values() : collect(),
            'formasTroca' => Vendas::FORMAS_TROCA,
        ]);
    }

    /** "Corrigir datas": data da compra e vencimentos das parcelas em aberto da cliente (com motivo; valores não mudam). */
    public function vencimentos(Request $request, Venda $venda): RedirectResponse
    {
        $d = $request->validate([
            'data_compra' => ['nullable', 'date_format:Y-m-d'],
            'vencimento' => ['nullable', 'array', 'max:6'],
            'vencimento.*' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'max:300'],
        ], [], ['data_compra' => 'data da compra', 'vencimento.*' => 'vencimento', 'motivo' => 'motivo']);

        return $this->tentar(fn () => Vendas::mudarVencimentos($venda, $d['vencimento'] ?? [], $d['motivo'], $d['data_compra'] ?? null),
            "Datas da venda {$venda->codigo} corrigidas.", fn () => redirect()->route('vendas.show', $venda));
    }

    /** Peça para um item sem código: liga e, se ela saiu como "vendida sem registro", estorna esse ajuste. */
    public function ligarPeca(Request $request, VendaItem $item): RedirectResponse
    {
        $d = $request->validate(['produto_id' => ['required', 'uuid']], [], ['produto_id' => 'peça']);

        return $this->tentar(fn () => Vendas::ligarPeca($item, $d['produto_id']), 'Peça ligada à venda.',
            fn () => redirect()->route('vendas.show', $item->venda_id));
    }

    /** Peças com unidade disponível ou tiradas como "vendida sem registro" (as que podem ser desta venda). */
    private static function pecasParaLigar()
    {
        $semRegistro = DB::table('ajustes_estoque')->whereNull('estornado_em')->where('motivo', 'vendida_sem_registro')
            ->groupBy('produto_id')->select('produto_id', DB::raw('SUM(quantidade) as q'))->pluck('q', 'produto_id');

        return Estoque::pecas()->filter(fn ($p) => $p->saldo > 0 || isset($semRegistro[$p->id]))
            ->map(fn ($p) => (object) ['id' => $p->id, 'rotulo' => $p->codigo.' · '.$p->descricao
                .(isset($semRegistro[$p->id]) ? ' (saiu sem registro)' : ' ('.$p->saldo.' un.)')])->values();
    }

    /** Troca com a cliente: a peça da linha volta ao estoque, outra sai, e a diferença é acertada na hora no caixa. */
    public function trocar(Request $request, VendaItem $item): RedirectResponse
    {
        $d = $request->validate([
            'codigo' => ['required', 'string', 'max:30'],
            'quantidade' => ['required', 'integer', 'between:1,99'],
            'data' => ['required', 'date_format:Y-m-d'],
            'forma' => ['nullable', Rule::in(array_keys(Vendas::FORMAS_TROCA))],
            'conta_id' => ['nullable', 'uuid', 'exists:contas,id'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [], ['codigo' => 'código da peça nova', 'forma' => 'como acertou a diferença', 'conta_id' => 'conta', 'observacao' => 'observação']);

        return $this->tentar(fn () => Vendas::trocar($item, $d), 'Troca lançada. A peça devolvida voltou ao estoque.',
            fn () => redirect()->route('vendas.show', $item->venda_id));
    }

    public function desfazerTroca(Request $request, TrocaCliente $troca): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Vendas::desfazerTroca($troca, $d['motivo']), 'Troca desfeita. A diferença foi estornada no caixa.',
            fn () => redirect()->route('vendas.show', $troca->venda_id));
    }

    public function apagar(Request $request, Venda $venda): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Vendas::cancelar($venda, $d['motivo']),
            "Venda {$venda->codigo} apagada. As peças voltaram ao estoque.", fn () => redirect()->route('vendas.index'));
    }
}
