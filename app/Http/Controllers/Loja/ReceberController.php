<?php

namespace App\Http\Controllers\Loja;

use App\Models\Loja\Conta;
use App\Models\Loja\Parcela;
use App\Models\Loja\Recebimento;
use App\Models\Loja\Venda;
use App\Services\Loja\Recebimentos;
use App\Services\Loja\Recebiveis;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A receber: parcelas em aberto (atrasadas primeiro), "Dar baixa" e os últimos recebimentos (com "Apagar"). */
class ReceberController extends Base
{
    public function index(Request $request): View
    {
        $hoje = Dinheiro::hoje();
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? (string) $request->query('mes') : '';
        $ver = in_array($request->query('ver'), ['atrasadas', 'semana', 'adiante'], true) ? (string) $request->query('ver') : '';
        $semana = CarbonImmutable::parse($hoje)->addDays(7)->toDateString();
        $passa = fn ($x, string $f) => match ($f) {
            'atrasadas' => $x->parcela->vencimento < $hoje,
            'semana' => $x->parcela->vencimento >= $hoje && $x->parcela->vencimento <= $semana,
            'adiante' => $x->parcela->vencimento > $semana,
            default => true,
        };
        $base = Recebiveis::emAberto($hoje)->when($mes, fn ($c) => $c->filter(fn ($x) => str_starts_with($x->parcela->vencimento, $mes)))->values();
        $url = fn (string $f) => route('receber.index', array_filter(['ver' => $f, 'mes' => $mes]));
        $filtros = collect(['' => 'Todas', 'atrasadas' => 'Atrasadas', 'semana' => 'Próximos 7 dias', 'adiante' => 'Mais adiante'])
            ->map(fn ($nome, $f) => [$f, $nome, $base->filter(fn ($x) => $passa($x, $f))->count(), $url($f)])->values()->all();
        $aberto = $base->filter(fn ($x) => $passa($x, $ver))->values();
        $soAtrasadas = $ver === 'atrasadas';
        $vendas = Venda::query()->with('cliente')->whereIn('id', $aberto->pluck('venda_id')->unique())->get()->keyBy('id');

        return view('loja.receber.index', [
            'hoje' => $hoje,
            'aberto' => $aberto, 'mes' => $mes, 'soAtrasadas' => $soAtrasadas, 'ver' => $ver, 'filtros' => $filtros,
            'vendas' => $vendas,
            'contas' => Conta::query()->where('ativa', true)->orderBy('ordem')->get(['id', 'nome']),
            'recentes' => Recebimento::query()->with(['venda.cliente', 'conta'])->whereNull('estornado_em')
                ->orderByDesc('data')->orderByDesc('created_at')->limit(30)->get(),
        ]);
    }

    public function baixa(Request $request, Parcela $parcela): RedirectResponse
    {
        $d = $request->validate([
            'data' => ['required', 'date_format:Y-m-d'],
            'valor' => self::valor(),
            'liquido' => self::valor(false),
            'forma' => ['nullable', Rule::in(array_keys(Recebimentos::FORMAS))],
            'conta_id' => ['nullable', 'uuid', 'exists:contas,id'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [], ['valor' => 'valor recebido', 'liquido' => 'valor que caiu na conta']);

        $venda = $parcela->venda;

        return $this->tentar(fn () => Recebimentos::darBaixa([
            'parcela_id' => $parcela->id, 'data' => $d['data'], 'valor' => self::centavos($d['valor']),
            'liquido' => self::centavos($d['liquido'] ?? null), 'forma' => $d['forma'] ?? null,
            'conta_id' => $d['conta_id'] ?? null, 'observacao' => $d['observacao'] ?? null,
        ]), "Baixa lançada na venda {$venda->codigo}.", fn () => redirect()->to(url()->previous(route('receber.index'))));
    }

    public function apagar(Request $request, Recebimento $recebimento): RedirectResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], [], ['motivo' => 'motivo']);

        return $this->tentar(fn () => Recebimentos::estornar($recebimento, $d['motivo']), 'Recebimento apagado.',
            fn () => redirect()->to(url()->previous(route('receber.index'))));
    }
}
