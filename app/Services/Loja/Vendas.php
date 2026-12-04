<?php

namespace App\Services\Loja;

use App\Models\Loja\AjusteEstoque;
use App\Models\Loja\Campanha;
use App\Models\Loja\CategoriaCaixa;
use App\Models\Loja\Cliente;
use App\Models\Loja\Conta;
use App\Models\Loja\LancamentoCaixa;
use App\Models\Loja\Parcela;
use App\Models\Loja\Produto;
use App\Models\Loja\Recebimento;
use App\Models\Loja\TrocaCliente;
use App\Models\Loja\Venda;
use App\Models\Loja\VendaItem;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Registrar, cancelar e trocar peça da venda. Tudo numa transação só:
 * cliente (acha pelo nome ou cadastra), itens com o preço praticado, baixa do estoque, parcelas e,
 * se a cliente já pagou, o recebimento. Na campanha vigente, a venda com peça da campanha fica ligada a ela.
 *
 * Parcelas: Pix/dinheiro = 1 no dia (cliente) · débito e crédito = 1 da maquininha no próximo dia útil ·
 * crediário = n mensais da cliente a partir do 1º vencimento (a última leva o resto dos centavos).
 *
 * Troca com a cliente: a peça devolvida volta ao estoque, a nova sai, e a diferença é acertada na hora no caixa
 * (a venda original não muda). Venda com troca ativa não é apagada.
 */
final class Vendas
{
    public const FORMAS = [
        'pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'debito' => 'Débito', 'credito_vista' => 'Crédito à vista',
        'credito_parcelado' => 'Crédito parcelado', 'crediario' => 'Crediário (parcelas com a loja)',
    ];

    public const NA_MAQUININHA = ['debito', 'credito_vista', 'credito_parcelado'];

    /** Forma em que o preço é o do cartão (+13%). Débito usa o preço do Pix. */
    public const PRECO_CARTAO = ['credito_vista', 'credito_parcelado', 'crediario'];

    /**
     * @param  array{cliente: string, whatsapp?: ?string, data: string, forma: string, parcelas?: int,
     *     primeiro_vencimento?: ?string, desconto?: int, observacao?: ?string, pago_agora?: bool, conta_id?: ?string,
     *     itens: list<array{produto_id?: ?string, descricao?: ?string, quantidade?: int, preco?: ?int}>}  $d  valores em centavos
     */
    public static function registrar(array $d): Venda
    {
        try {
            return DB::transaction(fn () => self::gravar($d));
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    private static function gravar(array $d): Venda
    {
        $forma = $d['forma'];
        if (! isset(self::FORMAS[$forma])) {
            throw new Recusa('Escolha a forma de pagamento.');
        }
        $itens = array_values(array_filter($d['itens'] ?? [], fn ($i) => filled($i['produto_id'] ?? null) || filled($i['descricao'] ?? null)));
        if ($itens === []) {
            throw new Recusa('Coloque pelo menos uma peça na venda.');
        }

        $campanha = Campanha::vigente($d['data']);
        $tabela = in_array($forma, self::PRECO_CARTAO, true) ? 'cartao' : 'pix';

        // Peças: trava as linhas para duas vendas não levarem a mesma última unidade.
        $ids = array_values(array_unique(array_filter(array_column($itens, 'produto_id'))));
        $produtos = Produto::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
        $estoque = Estoque::pecas($ids);
        $pedido = [];
        $daCampanha = false;
        $bruto = 0;
        $linhas = [];

        foreach ($itens as $i) {
            $qtd = max(1, (int) ($i['quantidade'] ?? 1));
            $produto = filled($i['produto_id'] ?? null) ? $produtos->get($i['produto_id']) : null;
            if (filled($i['produto_id'] ?? null) && ! $produto) {
                throw new Recusa('Uma das peças escolhidas não existe mais. Escolha de novo.');
            }

            $preco = $i['preco'] ?? null;
            if ($produto) {
                $pedido[$produto->id] = ($pedido[$produto->id] ?? 0) + $qtd;
                $saldo = $estoque[$produto->id]->saldo ?? 0;
                if ($pedido[$produto->id] > $saldo) {
                    throw new Recusa("A peça {$produto->codigo} ({$produto->descricao}) não tem unidade disponível.");
                }
                $precos = Precos::daPeca($produto, $estoque[$produto->id]->custo ?? 0, $d['data'], $campanha);
                $daCampanha = $daCampanha || $precos['campanha_id'] !== null;
                $preco ??= $precos[$tabela];
            }
            if ($preco === null || $preco < 0) {
                throw new Recusa('Informe o valor de cada peça sem código.');
            }

            $bruto += $preco * $qtd;
            $linhas[] = ['produto_id' => $produto?->id, 'descricao' => $produto ? null : trim((string) $i['descricao']),
                'quantidade' => $qtd, 'preco_unitario' => Dinheiro::decimal($preco), 'tabela_preco' => $tabela];
        }

        $desconto = max(0, (int) ($d['desconto'] ?? 0));
        $valor = $bruto - $desconto;
        if ($valor <= 0) {
            throw new Recusa('O valor da venda precisa ser maior que zero.');
        }

        $n = match ($forma) {
            'crediario' => (int) ($d['parcelas'] ?? 0),
            'credito_parcelado' => (int) ($d['parcelas'] ?? 0),
            default => 1,
        };

        $venda = Venda::create([
            'numero' => (int) DB::table('vendas')->lockForUpdate()->max('numero') + 1,
            'cliente_id' => self::cliente($d['cliente'], $d['whatsapp'] ?? null, $d['data'])->id,
            'data_compra' => $d['data'],
            'valor_bruto' => Dinheiro::decimal($bruto),
            'desconto' => Dinheiro::decimal($desconto),
            'valor' => Dinheiro::decimal($valor),
            'forma' => $forma,
            'parcelas' => $n,
            'primeiro_vencimento' => $forma === 'crediario' ? ($d['primeiro_vencimento'] ?? null) : null,
            'observacao' => filled($d['observacao'] ?? null) ? trim($d['observacao']) : null,
            'campanha_id' => $daCampanha ? $campanha->id : null,
        ]);

        foreach ($linhas as $l) {
            VendaItem::create(['venda_id' => $venda->id] + $l);
        }

        $parcelas = self::parcelas($venda, $valor, $n);

        // Já pagou: à vista = a venda toda; crediário = a 1ª parcela. Cartão: quem paga é a maquininha, depois.
        if (($d['pago_agora'] ?? false) && ! in_array($forma, self::NA_MAQUININHA, true)) {
            $primeira = $parcelas[0];
            Recebimentos::lancar([
                'parcela_id' => $primeira->id, 'data' => $d['data'], 'valor' => (int) round($primeira->valor * 100),
                'forma' => $forma === 'dinheiro' ? 'dinheiro' : 'pix',
                'conta_id' => $d['conta_id'] ?? self::contaPadrao($forma),
            ]);
        }

        return $venda->refresh();
    }

    /** @return list<Parcela> */
    private static function parcelas(Venda $venda, int $valor, int $n): array
    {
        $forma = $venda->forma;
        if (in_array($forma, self::NA_MAQUININHA, true)) {
            $dias = (int) Precos::premissa('repasse_dias_uteis') ?: 1;

            return [Parcela::create(['venda_id' => $venda->id, 'numero' => 1, 'valor' => Dinheiro::decimal($valor),
                'vencimento' => Dinheiro::diaUtilDepois($venda->data_compra->toDateString(), $dias), 'pagador' => 'maquininha'])];
        }
        if ($forma !== 'crediario') {
            return [Parcela::create(['venda_id' => $venda->id, 'numero' => 1, 'valor' => Dinheiro::decimal($valor),
                'vencimento' => $venda->data_compra->toDateString(), 'pagador' => 'cliente'])];
        }

        $base = (int) round($valor / $n);
        $primeiro = CarbonImmutable::parse($venda->primeiro_vencimento);
        $lista = [];
        for ($k = 1; $k <= $n; $k++) {
            $lista[] = Parcela::create([
                'venda_id' => $venda->id, 'numero' => $k,
                'valor' => Dinheiro::decimal($k < $n ? $base : $valor - $base * ($n - 1)),
                'vencimento' => $primeiro->addMonthsNoOverflow($k - 1)->toDateString(), 'pagador' => 'cliente',
            ]);
        }

        return $lista;
    }

    /** Acha a cliente pelo nome (sem acento e sem maiúscula) ou cadastra. */
    public static function cliente(string $nome, ?string $whatsapp, string $desde): Cliente
    {
        $nome = preg_replace('/\s+/', ' ', trim($nome));
        if ($nome === '') {
            throw new Recusa('Informe o nome da cliente.');
        }
        // Mesmo formato da ficha da cliente: "(11) 9 9999-9999", ou recusa.
        $digitado = $whatsapp;
        $whatsapp = filled($digitado) ? Clientes::whatsNormalizado($digitado) : null;
        if (filled($digitado) && $whatsapp === null) {
            throw new Recusa('WhatsApp inválido. Use o DDD e o número, por exemplo (11) 9 9999-9999.');
        }
        $existente = Cliente::query()->where('nome', $nome)->first(); // collation unicode_ci: ignora acento e maiúscula
        if ($existente) {
            if (filled($whatsapp) && blank($existente->whatsapp)) {
                $existente->update(['whatsapp' => $whatsapp]);
            }

            return $existente;
        }

        return Cliente::create(['nome' => $nome, 'whatsapp' => filled($whatsapp) ? $whatsapp : null, 'cliente_desde' => $desde]);
    }

    public static function contaPadrao(string $forma): string
    {
        $nome = match ($forma) {
            'dinheiro' => 'Dinheiro em caixa',
            'debito', 'credito_vista', 'credito_parcelado', 'repasse_maquininha' => 'Maquininha',
            default => 'Conta da loja',
        };

        return Conta::query()->where('nome', $nome)->value('id');
    }

    /** "Apagar" a venda: cancela com motivo, estorna o que já foi recebido e a entrega ligada. A peça volta ao estoque. */
    public static function cancelar(Venda $venda, string $motivo): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new Recusa('Diga por que a venda está sendo apagada.');
        }
        if ($venda->trocas()->whereNull('estornado_em')->exists()) {
            throw new Recusa('Esta venda tem troca com a cliente. Desfaça a troca antes de apagar a venda.');
        }

        try {
            DB::transaction(function () use ($venda, $motivo) {
                foreach (Recebimento::query()->where('venda_id', $venda->id)->whereNull('estornado_em')->get() as $r) {
                    Recebimentos::estornar($r, 'Venda apagada: '.$motivo);
                }
                foreach (LancamentoCaixa::query()->where('venda_id', $venda->id)->whereNull('estornado_em')->get() as $l) {
                    $l->forceFill(['estornado_em' => now(), 'motivo_estorno' => 'Venda apagada: '.$motivo])->save();
                }
                $venda->forceFill(['cancelada_em' => now(), 'motivo_cancelamento' => $motivo])->save();
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** Formas aceitas para acertar a diferença da troca (cartão fica de fora: a taxa da maquininha não entra aqui). */
    public const FORMAS_TROCA = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro'];

    /**
     * Troca com a cliente: a peça da linha da venda volta ao estoque e outra (com saldo) sai no lugar.
     * Preços unitários: devolvida = o que a cliente pagou na linha; nova = preço do dia pela regra, na mesma tabela
     * (Pix ou cartão) da linha, com a campanha vigente. Diferença = quantidade × (nova − devolvida): positiva a cliente
     * paga (entra no caixa), negativa a loja devolve (sai do caixa), zero não mexe no caixa. A venda não muda.
     *
     * @param  array{codigo: string, quantidade: int, data: string, forma?: ?string, conta_id?: ?string, observacao?: ?string}  $d
     */
    public static function trocar(VendaItem $item, array $d): TrocaCliente
    {
        try {
            return DB::transaction(function () use ($item, $d) {
                $item = VendaItem::query()->findOrFail($item->id);
                $venda = Venda::query()->lockForUpdate()->findOrFail($item->venda_id);
                if ($venda->cancelada_em) {
                    throw new Recusa('Esta venda foi apagada: não dá para trocar peça dela.');
                }
                if (! $item->produto_id) {
                    throw new Recusa('Esta linha da venda não tem peça ligada. Ligue a peça antes de trocar.');
                }
                $qtd = max(1, (int) $d['quantidade']);
                $jaTrocada = (int) TrocaCliente::query()->where('venda_item_id', $item->id)->whereNull('estornado_em')->sum('quantidade');
                if ($qtd > $item->quantidade - $jaTrocada) {
                    $resta = max(0, $item->quantidade - $jaTrocada);
                    throw new Recusa("Desta linha da venda só resta(m) {$resta} unidade(s) para trocar.");
                }

                $codigo = trim((string) $d['codigo']);
                $novo = Produto::query()->where('codigo', $codigo)->lockForUpdate()->first()
                    ?? throw new Recusa("Não achei a peça {$codigo}. A peça nova precisa estar no estoque.");
                if ($novo->id === $item->produto_id) {
                    throw new Recusa('A peça nova precisa ser outra, não a mesma que voltou.');
                }
                $estoque = Estoque::pecas([$novo->id])->first();
                if (($estoque->saldo ?? 0) < $qtd) {
                    throw new Recusa("A peça {$novo->codigo} não tem {$qtd} unidade(s) no estoque.");
                }

                $tabela = $item->tabela_preco;
                $precoNovo = Precos::daPeca($novo, $estoque->custo ?? 0, $d['data'])[$tabela];
                $precoDevolvido = (int) round($item->preco_unitario * 100);
                $diferenca = $qtd * ($precoNovo - $precoDevolvido);

                $forma = $d['forma'] ?? null;
                if ($diferenca !== 0 && ! isset(self::FORMAS_TROCA[$forma ?? ''])) {
                    throw new Recusa('Diga como a diferença foi acertada: Pix ou dinheiro.');
                }

                $troca = TrocaCliente::create([
                    'venda_id' => $venda->id, 'venda_item_id' => $item->id, 'produto_devolvido_id' => $item->produto_id,
                    'produto_novo_id' => $novo->id, 'quantidade' => $qtd, 'preco_devolvido' => Dinheiro::decimal($precoDevolvido),
                    'preco_novo' => Dinheiro::decimal($precoNovo), 'tabela_preco' => $tabela, 'diferenca' => Dinheiro::decimal($diferenca),
                    'data' => $d['data'], 'observacao' => filled($d['observacao'] ?? null) ? trim($d['observacao']) : null,
                ]);

                if ($diferenca !== 0) {
                    $recebida = $diferenca > 0;
                    LancamentoCaixa::create([
                        'data' => $d['data'],
                        'descricao' => "Troca da venda {$venda->codigo}: diferença ".($recebida ? 'recebida' : 'devolvida'),
                        'categoria_id' => CategoriaCaixa::query()->where('nome', 'like', '%Troca com cliente: diferença '.($recebida ? 'recebida' : 'devolvida').'%')->value('id'),
                        'valor' => Dinheiro::decimal(abs($diferenca)), 'situacao' => 'pago',
                        'conta_id' => $d['conta_id'] ?? self::contaPadrao($forma), 'forma' => $forma,
                        'troca_cliente_id' => $troca->id,
                    ]);
                }

                return $troca;
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /** Desfazer a troca: a peça nova volta ao estoque, a devolvida sai de novo (precisa estar no estoque) e a diferença é estornada. */
    public static function desfazerTroca(TrocaCliente $troca, string $motivo): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new Recusa('Diga por que a troca está sendo desfeita.');
        }
        try {
            DB::transaction(function () use ($troca, $motivo) {
                $troca = TrocaCliente::query()->lockForUpdate()->findOrFail($troca->id);
                $devolvido = Produto::query()->lockForUpdate()->findOrFail($troca->produto_devolvido_id);
                if (Estoque::saldo($devolvido->id) < $troca->quantidade) {
                    throw new Recusa("A peça {$devolvido->codigo} que a cliente devolveu já saiu do estoque. Apague a venda ou o ajuste antes.");
                }
                foreach (LancamentoCaixa::query()->where('troca_cliente_id', $troca->id)->whereNull('estornado_em')->get() as $l) {
                    $l->forceFill(['estornado_em' => now(), 'motivo_estorno' => 'Troca desfeita: '.$motivo])->save();
                }
                $troca->forceFill(['estornado_em' => now(), 'motivo_estorno' => $motivo])->save();
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /**
     * "Corrigir datas": a data da compra e os vencimentos das parcelas em aberto da CLIENTE,
     * sem mudar valores. Ex.: comprou em setembro, pagou a 1ª só em novembro e as próximas vão para dezembro e janeiro
     * (apaga-se o pagamento lançado com a data errada, corrigem-se as datas e dá-se baixa com a data real).
     * Regras: venda não apagada; parcela paga ou da maquininha não muda; compra até hoje e até o 1º vencimento;
     * vencimentos na ordem das parcelas. O banco audita (VENDA_ALTERADA, PARCELA_ALTERADA) e o motivo fica nas
     * observações da venda ("Datas corrigidas em …").
     *
     * @param  array<string, string>  $datas  parcela_id => 'Y-m-d'
     */
    public static function mudarVencimentos(Venda $venda, array $datas, string $motivo, ?string $dataCompra = null): int
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new Recusa('Diga por que as datas estão mudando.');
        }

        try {
            return DB::transaction(function () use ($venda, $datas, $motivo, $dataCompra) {
                $venda = Venda::query()->lockForUpdate()->findOrFail($venda->id);
                if ($venda->cancelada_em) {
                    throw new Recusa('Esta venda foi apagada.');
                }
                $situacao = Recebiveis::vendas([$venda->id])->first();
                $abertas = collect($situacao?->parcelas ?? [])->filter(fn ($p) => $p->pagador === 'cliente' && $p->falta > 0)->keyBy('id');
                $compraAntes = $venda->data_compra->toDateString();
                $compra = filled($dataCompra) ? (string) $dataCompra : $compraAntes;
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $compra) || $compra > Dinheiro::hoje()) {
                    throw new Recusa('A data da compra não pode ser depois de hoje.');
                }

                $mudou = [];
                foreach ($datas as $id => $dia) {
                    if (! isset($abertas[$id])) {
                        throw new Recusa('Só dá para mudar o vencimento de parcela em aberto paga pela cliente.');
                    }
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dia) || $dia < $compra) {
                        throw new Recusa('O vencimento precisa ser uma data a partir do dia da compra ('.Dinheiro::data($compra).').');
                    }
                    if ($dia !== $abertas[$id]->vencimento) {
                        $mudou[$id] = $dia;
                    }
                }
                if ($mudou === [] && $compra === $compraAntes) {
                    throw new Recusa('Nenhuma data mudou.');
                }

                // Os vencimentos seguem a ordem das parcelas (todas, com as já pagas e as que não mudaram) e vêm depois da compra.
                $final = collect($situacao->parcelas)->sortBy('numero')->map(fn ($p) => $mudou[$p->id] ?? $p->vencimento)->values();
                if ($final->sort()->values()->all() !== $final->all()) {
                    throw new Recusa('Os vencimentos precisam seguir a ordem das parcelas (a 2ª não pode vencer antes da 1ª).');
                }
                if ($final->isNotEmpty() && $final->first() < $compra) {
                    throw new Recusa('A compra precisa ser até o 1º vencimento ('.Dinheiro::data($final->first()).').');
                }

                foreach ($mudou as $id => $dia) {
                    Parcela::query()->whereKey($id)->update(['vencimento' => $dia, 'updated_at' => now()]);
                }
                $partes = [];
                if ($compra !== $compraAntes) {
                    $partes[] = 'compra de '.Dinheiro::data($compraAntes).' para '.Dinheiro::data($compra);
                }
                foreach ($mudou as $id => $dia) {
                    $partes[] = $abertas[$id]->numero.'ª de '.Dinheiro::data($abertas[$id]->vencimento).' para '.Dinheiro::data($dia);
                }
                $nota = 'Datas corrigidas em '.Dinheiro::data(Dinheiro::hoje()).': '.implode(', ', $partes).'. Motivo: '.$motivo;
                $obs = trim(($venda->observacao ? $venda->observacao."\n" : '').$nota);
                $dados = ['observacao' => mb_substr($obs, -1000), 'data_compra' => $compra];
                if ($venda->forma === 'crediario') {
                    $dados['primeiro_vencimento'] = $final->first();
                }
                $venda->forceFill($dados)->save();

                return count($partes);
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }

    /**
     * "Ligar peça" a um item de venda antiga lançado sem código. O preço praticado não muda.
     * Se a peça foi tirada do estoque como "vendida sem registro", esse ajuste é estornado (era esta venda),
     * para não contar a mesma unidade duas vezes; sobrando unidades no ajuste, um novo fica com o resto.
     */
    public static function ligarPeca(VendaItem $item, string $produtoId): void
    {
        try {
            DB::transaction(function () use ($item, $produtoId) {
                $item = VendaItem::query()->lockForUpdate()->findOrFail($item->id);
                $venda = Venda::query()->findOrFail($item->venda_id);
                if ($venda->cancelada_em) {
                    throw new Recusa('Esta venda foi apagada.');
                }
                if ($item->produto_id) {
                    throw new Recusa('Este item já tem peça ligada.');
                }
                $produto = Produto::query()->lockForUpdate()->find($produtoId) ?? throw new Recusa('Peça não encontrada.');
                $qtd = (int) $item->quantidade;

                $falta = $qtd;
                $ajustes = AjusteEstoque::query()->where('produto_id', $produto->id)->where('motivo', 'vendida_sem_registro')
                    ->whereNull('estornado_em')->orderBy('data')->orderBy('created_at')->lockForUpdate()->get();
                foreach ($ajustes as $a) {
                    if ($falta <= 0) {
                        break;
                    }
                    $usa = min($falta, (int) $a->quantidade);
                    $a->forceFill(['estornado_em' => now(), 'motivo_estorno' => "Peça ligada à venda {$venda->codigo}"])->save();
                    if ($a->quantidade > $usa) {
                        AjusteEstoque::create(['produto_id' => $produto->id, 'quantidade' => $a->quantidade - $usa, 'motivo' => $a->motivo,
                            'data' => $a->data, 'observacao' => $a->observacao]);
                    }
                    $falta -= $usa;
                }

                if (Estoque::saldo($produto->id) < $qtd) {
                    throw new Recusa("A peça {$produto->codigo} não tem {$qtd} unidade(s) disponível(is) para ligar.");
                }
                $item->forceFill(['produto_id' => $produto->id])->save();
            });
        } catch (Throwable $e) {
            throw Recusa::doBanco($e);
        }
    }
}
