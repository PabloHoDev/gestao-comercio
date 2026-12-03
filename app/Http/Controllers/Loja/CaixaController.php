<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\CategoriaCaixa;
use App\Models\Loja\Conta;
use App\Models\Loja\Fornecedor;
use App\Models\Loja\LancamentoCaixa;
use App\Models\Loja\Venda;
use App\Services\Loja\Caixa;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Metas;
use App\Services\Loja\Painel;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Caixa: saldo das contas, lançamentos do mês, contas a pagar e "+ Lançamento" (despesa, aporte, retirada, transferência). */
class CaixaController extends Base
{
    public const FORMAS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'debito' => 'Débito', 'credito' => 'Crédito',
        'boleto' => 'Boleto', 'transferencia' => 'Transferência', 'outro' => 'Outro'];

    public function index(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : substr($hoje, 0, 7);
        $inicio = CarbonImmutable::parse($mes.'-01');
        [$de, $ate] = [$inicio->toDateString(), $inicio->endOfMonth()->toDateString()];

        $lancamentos = LancamentoCaixa::query()->with(['categoria', 'conta', 'contaDestino', 'fornecedor'])->whereNull('estornado_em')
            ->where('situacao', 'pago')->whereBetween('data', [$de, $ate])->orderByDesc('data')->orderByDesc('created_at')->get();
        $recebido = (int) round(((float) DB::table('recebimentos')->whereNull('estornado_em')->whereBetween('data', [$de, $ate])->sum('valor')) * 100);
        $soma = fn (string $tipo) => (int) round($lancamentos->filter(fn ($l) => $l->categoria->tipo === $tipo)->sum(fn ($l) => (float) $l->valor) * 100);

        // Gráfico: entrou = vendas recebidas + outras entradas; saiu = saídas pagas (transferência não conta).
        $meses = Painel::meses($hoje)->map(fn ($m) => (object) [
            'mes' => $m->mes, 'entrou' => $m->recebido + $m->entradas, 'saiu' => $m->saidas,
        ]);

        $ver = in_array($request->query('ver'), ['entrada', 'saida', 'transferencia', 'a_pagar'], true) ? (string) $request->query('ver') : '';
        $aPagar = LancamentoCaixa::query()->with('categoria')->whereNull('estornado_em')->where('situacao', 'a_pagar')->orderBy('data')->get();
        $url = fn (string $f) => route('caixa.index', array_filter(['ver' => $f, 'mes' => $mes]));
        $filtros = [['', 'Tudo', $lancamentos->count(), $url('')]];
        foreach (['entrada' => 'Entradas', 'saida' => 'Saídas', 'transferencia' => 'Transferências'] as $tipo => $nome) {
            $filtros[] = [$tipo, $nome, $lancamentos->filter(fn ($l) => $l->categoria->tipo === $tipo)->count(), $url($tipo)];
        }
        $filtros[] = ['a_pagar', 'A pagar', $aPagar->count(), $url('a_pagar')];

        return view('loja.caixa.index', [
            'ver' => $ver, 'filtros' => $filtros,
            'meses' => $meses,
            'investimento' => Metas::investimentoDaDona(Painel::meses($hoje)),
            'hoje' => $hoje, 'mes' => $mes, 'inicio' => $inicio,
            'contas' => Caixa::saldos(),
            'lancamentos' => in_array($ver, ['entrada', 'saida', 'transferencia'], true) ? $lancamentos->filter(fn ($l) => $l->categoria->tipo === $ver)->values() : $lancamentos,
            'recebido' => $recebido, 'entradas' => $soma('entrada'), 'saidas' => $soma('saida'),
            'aPagar' => $aPagar,
            'listaContas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
        ]);
    }

    public function create(Request $request): View
    {
        return view('loja.caixa.create', [
            'hoje' => Dinheiro::hoje(),
            'categorias' => CategoriaCaixa::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome', 'tipo'])->groupBy('tipo'),
            'contas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
            'fornecedores' => Fornecedor::query()->orderBy('nome')->pluck('nome'),
            'vendas' => Venda::query()->with('cliente')->whereNull('cancelada_em')->orderByDesc('numero')->limit(40)->get(),
            'categoria' => $request->query('categoria'), 'venda' => $request->query('venda'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'categoria_id' => ['required', 'uuid', 'exists:categorias_caixa,id'],
            'descricao' => ['required', 'string', 'max:200'],
            'valor' => self::valor(),
            'data' => ['required', 'date_format:Y-m-d'],
            'situacao' => ['required', Rule::in(['pago', 'a_pagar'])],
            'conta_id' => ['nullable', 'required_if:situacao,pago', 'uuid', 'exists:contas,id'],
            'conta_destino_id' => ['nullable', 'uuid', 'exists:contas,id'],
            'forma' => ['nullable', Rule::in(array_keys(self::FORMAS))],
            'fornecedor' => ['nullable', 'string', 'max:150'],
            'venda_id' => ['nullable', 'uuid', 'exists:vendas,id'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [], ['categoria_id' => 'tipo do lançamento', 'descricao' => 'descrição', 'conta_id' => 'conta', 'conta_destino_id' => 'conta de destino']);

        return $this->tentar(fn () => Lancamentos::lancar(['valor' => self::centavos($d['valor'])] + $d), 'Lançamento registrado.',
            fn () => redirect()->route('caixa.index', ['mes' => substr($d['data'], 0, 7)]));
    }

    public function pagar(Request $request, LancamentoCaixa $lancamento): RedirectResponse
    {
        $d = $request->validate(['data' => ['required', 'date_format:Y-m-d'], 'conta_id' => ['required', 'uuid', 'exists:contas,id']]);

        return $this->tentar(fn () => Lancamentos::pagar($lancamento, $d['data'], $d['conta_id']), 'Conta marcada como paga.',
            fn () => redirect()->to(url()->previous(route('caixa.index'))));
    }

    public function apagar(Request $request, LancamentoCaixa $lancamento): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Lancamentos::estornar($lancamento, $d['motivo']), 'Lançamento apagado.',
            fn () => redirect()->to(url()->previous(route('caixa.index'))));
    }
}
