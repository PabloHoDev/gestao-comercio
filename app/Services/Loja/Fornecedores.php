<?php

namespace App\Services\Loja;

use App\Models\Loja\Fornecedor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Fornecedores: cadastro de quem fornece para a loja e o que a loja comprou ou pagou a cada um.
 * - comprado = notas fiscais não canceladas; pago no caixa = lançamentos pagos (não estornados) ligados a ele;
 * - "dados faltando" = CNPJ, WhatsApp, e-mail, site/Instagram e cidade em branco (a tela lista quais faltam).
 * Ninguém é apagado (trigger); o nome é único.
 */
final class Fornecedores
{
    public const TIPOS = ['pecas' => 'Peças', 'embalagens' => 'Embalagens', 'servicos' => 'Serviços', 'impostos' => 'Impostos',
        'maquininha' => 'Maquininha', 'outros' => 'Outros'];

    public const CAMPOS = ['cnpj' => 'CNPJ', 'whatsapp' => 'WhatsApp', 'email' => 'e-mail', 'site' => 'site/Instagram', 'cidade' => 'cidade'];

    /** @return Collection<int, object> um por fornecedor, os com mais compra primeiro */
    public static function lista(): Collection
    {
        $notas = DB::table('notas_fiscais')->whereNull('cancelada_em')->groupBy('fornecedor_id')
            ->select('fornecedor_id', DB::raw('SUM(valor) as v'), DB::raw('COUNT(*) as n'), DB::raw('MAX(emissao) as ultima'))->get()->keyBy('fornecedor_id');
        $caixa = DB::table('lancamentos_caixa')->whereNull('estornado_em')->where('situacao', 'pago')->whereNotNull('fornecedor_id')
            ->whereNull('nota_fiscal_id')->groupBy('fornecedor_id')
            ->select('fornecedor_id', DB::raw('SUM(valor) as v'), DB::raw('COUNT(*) as n'), DB::raw('MAX(data) as ultima'))->get()->keyBy('fornecedor_id');

        return Fornecedor::query()->orderBy('nome')->get()->map(function (Fornecedor $f) use ($notas, $caixa) {
            $n = $notas[$f->id] ?? null;
            $c = $caixa[$f->id] ?? null;

            return (object) [
                'fornecedor' => $f,
                'notas' => (int) ($n->n ?? 0), 'comprado' => self::c($n->v ?? 0),
                'lancamentos' => (int) ($c->n ?? 0), 'pago_caixa' => self::c($c->v ?? 0),
                'ultima' => max((string) ($n->ultima ?? ''), (string) ($c->ultima ?? '')) ?: null,
                'faltando' => self::faltando($f),
            ];
        })->sortByDesc(fn ($x) => $x->comprado + $x->pago_caixa)->values();
    }

    /** @return list<string> nomes dos campos em branco */
    public static function faltando(Fornecedor $f): array
    {
        return array_values(array_map(fn ($c) => self::CAMPOS[$c], array_filter(array_keys(self::CAMPOS), fn ($c) => blank($f->{$c}))));
    }

    /** Regras de validação da ficha (o servidor também normaliza CNPJ e WhatsApp). */
    public static function regras(?Fornecedor $f = null): array
    {
        return [
            'nome' => ['required', 'string', 'max:150', Rule::unique('fornecedores', 'nome')->ignore($f?->id)],
            'tipo' => ['required', Rule::in(array_keys(self::TIPOS))],
            'cnpj' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:150'],
            'site' => ['nullable', 'string', 'max:150'],
            'cidade' => ['nullable', 'string', 'max:100'],
            'contato' => ['nullable', 'string', 'max:150'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function salvar(?Fornecedor $f, array $d): Fornecedor
    {
        $cnpj = filled($d['cnpj'] ?? null) ? self::cnpj($d['cnpj']) : null;
        if (filled($d['cnpj'] ?? null) && $cnpj === null) {
            throw new Recusa('CNPJ inválido. Confira os 14 números.');
        }
        $whats = filled($d['whatsapp'] ?? null) ? Clientes::whatsNormalizado($d['whatsapp']) : null;
        if (filled($d['whatsapp'] ?? null) && $whats === null) {
            throw new Recusa('WhatsApp inválido. Use o DDD e o número, por exemplo (11) 9 9999-9999.');
        }
        $texto = fn (string $c) => filled($d[$c] ?? null) ? trim(preg_replace('/\s+/', ' ', $d[$c])) : null;
        $dados = ['nome' => $texto('nome'), 'tipo' => $d['tipo'], 'cnpj' => $cnpj, 'whatsapp' => $whats, 'email' => $texto('email'),
            'site' => $texto('site'), 'cidade' => $texto('cidade'), 'contato' => $texto('contato'), 'observacao' => $texto('observacao')];

        try {
            $f ??= new Fornecedor;
            $f->forceFill($dados)->save();

            return $f;
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** "00.000.000/0000-00" se os 14 números e os dígitos verificadores baterem; null se não. */
    public static function cnpj(string $valor): ?string
    {
        $n = preg_replace('/\D/', '', $valor);
        if (strlen($n) !== 14 || preg_match('/^(\d)\1{13}$/', $n)) {
            return null;
        }
        foreach ([12, 13] as $t) {
            $pesos = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $n[$i] * $pesos[$i];
            }
            $dv = $soma % 11 < 2 ? 0 : 11 - $soma % 11;
            if ((int) $n[$t] !== $dv) {
                return null;
            }
        }

        return vsprintf('%s.%s.%s/%s-%s', [substr($n, 0, 2), substr($n, 2, 3), substr($n, 5, 3), substr($n, 8, 4), substr($n, 12, 2)]);
    }

    /** Notas e lançamentos do caixa de um fornecedor, do mais novo para o mais antigo. */
    public static function historico(Fornecedor $f): object
    {
        return (object) [
            'notas' => DB::table('notas_fiscais')->where('fornecedor_id', $f->id)->orderByDesc('emissao')
                ->get(['id', 'numero', 'avulsa', 'emissao', 'valor', 'paga_por', 'cancelada_em']),
            'lancamentos' => DB::table('lancamentos_caixa as l')->join('categorias_caixa as c', 'c.id', '=', 'l.categoria_id')
                ->where('l.fornecedor_id', $f->id)->whereNull('l.nota_fiscal_id')->orderByDesc('l.data')
                ->get(['l.data', 'l.descricao', 'l.valor', 'l.situacao', 'l.estornado_em', 'c.nome as categoria']),
        ];
    }

    private static function c(string|float|int|null $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }
}
