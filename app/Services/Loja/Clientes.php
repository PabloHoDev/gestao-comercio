<?php

namespace App\Services\Loja;

use App\Models\Loja\Cliente;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Clientes, em centavos. Mesma lógica do protótipo (telaClientes / abrirCliente):
 * - em aberto e atrasado = só o que a CLIENTE deve (parcelas com pagador "cliente"); o repasse da maquininha não é dívida dela;
 * - situação: Atrasada (parcela vencida) · Em aberto (deve, nada vencido) · Pago · Sem compra;
 * - relacionamento: Nova (1 compra) · Recorrente (2+) · Sumida (última compra há mais de 90 dias);
 * - a ficha (WhatsApp, cliente desde, preferências, observações) é editável; o nome vem da venda.
 */
final class Clientes
{
    public const SUMIDA_DIAS = 90;

    public const SITUACOES = ['atrasada' => 'Atrasada', 'aberto' => 'Em aberto', 'pago' => 'Pago', 'sem_compra' => 'Sem compra'];

    public const RELACOES = ['nova' => 'Nova', 'recorrente' => 'Recorrente', 'sumida' => 'Sumida', 'sem_compra' => 'Sem compra'];

    /** @return Collection<int, object> uma linha por cliente, das atrasadas para as em dia */
    public static function lista(?string $hoje = null): Collection
    {
        $hoje ??= Dinheiro::hoje();
        $vendas = DB::table('vendas')->whereNull('cancelada_em')->orderBy('data_compra')
            ->get(['id', 'cliente_id', 'data_compra', 'valor'])->groupBy('cliente_id');
        $situacoes = Recebiveis::vendas(null, $hoje);
        $tipos = DB::table('venda_itens as i')->join('vendas as v', 'v.id', '=', 'i.venda_id')->join('produtos as p', 'p.id', '=', 'i.produto_id')
            ->whereNull('v.cancelada_em')->groupBy('v.cliente_id', 'p.tipo')
            ->get(['v.cliente_id', 'p.tipo', DB::raw('SUM(i.quantidade) as q')])->groupBy('cliente_id');

        return Cliente::query()->orderBy('nome')->get()->map(function (Cliente $c) use ($vendas, $situacoes, $tipos, $hoje) {
            $minhas = $vendas[$c->id] ?? collect();
            $parcelas = $minhas->flatMap(fn ($v) => $situacoes[$v->id]->parcelas ?? [])->where('pagador', 'cliente');
            $fav = ($tipos[$c->id] ?? collect())->sortByDesc('q')->first();

            return self::linha($c, $minhas, $parcelas, $fav?->tipo, $hoje);
        })->sortBy(fn ($c) => [-$c->atrasado, -$c->em_aberto, $c->dias ?? PHP_INT_MAX])->values();
    }

    /** Uma cliente, com as vendas (mais nova primeiro) e a próxima parcela a cobrar. */
    public static function ficha(Cliente $cliente, ?string $hoje = null): object
    {
        $hoje ??= Dinheiro::hoje();
        $linha = self::lista($hoje)->firstWhere('id', $cliente->id);
        $vendas = $cliente->vendas()->with('itens.produto')->whereNull('cancelada_em')->orderByDesc('data_compra')->orderByDesc('numero')->get();
        $situacoes = Recebiveis::vendas($vendas->pluck('id')->all(), $hoje);

        $proxima = $vendas->flatMap(fn ($v) => collect($situacoes[$v->id]->parcelas ?? [])
            ->filter(fn ($p) => $p->pagador === 'cliente' && $p->falta > 0)->map(fn ($p) => (object) ['venda' => $v, 'parcela' => $p]))
            ->sortBy(fn ($x) => $x->parcela->vencimento)->first();

        $linha->vendas = $vendas;
        $linha->situacoes = $situacoes;
        $linha->proxima = $proxima;
        $linha->mensagem = self::mensagem($cliente->nome, $proxima, $hoje);
        $linha->whatsLink = self::linkWhats($cliente->whatsapp, $linha->mensagem);

        return $linha;
    }

    /** O dono grava a ficha (e corrige o nome). WhatsApp: só números, com DDD (10 ou 11 dígitos, ou 55 + DDD). */
    public static function atualizar(Cliente $cliente, array $d): void
    {
        $nome = array_key_exists('nome', $d) ? trim(preg_replace('/\s+/', ' ', (string) $d['nome'])) : $cliente->nome;
        if ($nome === '') {
            throw new Recusa('O nome da cliente não pode ficar vazio.');
        }
        if ($nome !== $cliente->nome && Cliente::query()->where('nome', $nome)->whereKeyNot($cliente->id)->exists()) {
            throw new Recusa("Já existe uma cliente chamada {$nome}. Se for a mesma pessoa, peça a quem administra o sistema para juntar as duas fichas.");
        }
        $whats = filled($d['whatsapp'] ?? null) ? self::whatsNormalizado($d['whatsapp']) : null;
        if (filled($d['whatsapp'] ?? null) && $whats === null) {
            throw new Recusa('WhatsApp inválido. Use o DDD e o número, por exemplo (11) 9 9999-9999.');
        }
        if (filled($d['cliente_desde'] ?? null) && $d['cliente_desde'] > Dinheiro::hoje()) {
            throw new Recusa('"Cliente desde" não pode ser uma data futura.');
        }
        try {
            $cliente->update([
                'nome' => $nome,
                'whatsapp' => $whats,
                'cliente_desde' => filled($d['cliente_desde'] ?? null) ? $d['cliente_desde'] : null,
                'preferencias' => filled($d['preferencias'] ?? null) ? trim($d['preferencias']) : null,
                'observacoes' => filled($d['observacoes'] ?? null) ? trim($d['observacoes']) : null,
            ]);
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** "(11) 9 9999-9999" a partir do que foi digitado; null se não for um celular/fixo brasileiro. */
    public static function whatsNormalizado(?string $numero): ?string
    {
        $d = preg_replace('/\D/', '', (string) $numero);
        if (strlen($d) >= 12 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        if (! in_array(strlen($d), [10, 11], true) || $d[0] === '0') {
            return null;
        }

        return strlen($d) === 11
            ? sprintf('(%s) %s %s-%s', substr($d, 0, 2), $d[2], substr($d, 3, 4), substr($d, 7))
            : sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
    }

    /** Link do WhatsApp com a mensagem pronta (wa.me/55…). */
    public static function linkWhats(?string $numero, string $mensagem): ?string
    {
        $d = preg_replace('/\D/', '', (string) $numero);
        if (strlen($d) < 10) {
            return null;
        }
        if (strlen($d) <= 11) {
            $d = '55'.$d;
        }

        return 'https://wa.me/'.$d.'?text='.rawurlencode($mensagem);
    }

    /** Cobrança da próxima parcela ou, sem nada a cobrar, um convite para ver as peças novas. */
    public static function mensagem(string $nome, ?object $proxima, string $hoje): string
    {
        $primeiro = strtok(trim($nome), ' ') ?: $nome;
        if (! $proxima) {
            return "Oi, {$primeiro}! Tudo bem? Chegaram peças novas ".config('loja.marca.em').' e lembrei de você. Quer ver? 💛';
        }
        $p = $proxima->parcela;
        $quando = $p->vencimento < $hoje ? 'que venceu em' : 'que vence em';

        return "Oi, {$primeiro}! Tudo bem? Passando para lembrar da parcela de ".Dinheiro::reais($p->falta, true)
            ." ({$proxima->venda->codigo}) {$quando} ".Dinheiro::data($p->vencimento).'. Pode ser no Pix. Obrigada! 💛 '.config('loja.nome');
    }

    private static function linha(Cliente $c, Collection $vendas, Collection $parcelas, ?string $tipoFav, string $hoje): object
    {
        $compras = $vendas->count();
        $comprado = $vendas->sum(fn ($v) => self::c($v->valor));
        $ultima = $vendas->max('data_compra');
        $dias = $ultima ? (int) CarbonImmutable::parse($ultima)->diffInDays(CarbonImmutable::parse($hoje)) : null;
        $emAberto = $parcelas->sum('falta');
        $atrasado = $parcelas->where('situacao', 'atrasada')->sum('falta');

        return (object) [
            'id' => $c->id, 'cliente' => $c, 'nome' => $c->nome,
            'compras' => $compras, 'comprado' => $comprado, 'ticket' => $compras ? intdiv($comprado, $compras) : 0,
            'em_aberto' => $emAberto, 'atrasado' => $atrasado,
            'primeira' => $vendas->min('data_compra'), 'ultima' => $ultima, 'dias' => $dias,
            'favorito' => $tipoFav ? (Notas::TIPOS[$tipoFav] ?? $tipoFav) : null,
            'situacao' => match (true) {
                ! $compras => 'sem_compra',
                $atrasado > 0 => 'atrasada',
                $emAberto > 0 => 'aberto',
                default => 'pago',
            },
            'relacao' => match (true) {
                ! $compras => 'sem_compra',
                $dias > self::SUMIDA_DIAS => 'sumida',
                $compras > 1 => 'recorrente',
                default => 'nova',
            },
        ];
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
