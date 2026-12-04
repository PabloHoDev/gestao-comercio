<?php

namespace App\Services\Demo;

use App\Models\Loja\Campanha;
use App\Models\Loja\CampanhaPeca;
use App\Models\Loja\Fornecedor;
use App\Models\Loja\Parcela;
use App\Models\Loja\Produto;
use App\Models\Loja\Venda;
use App\Models\User;
use App\Services\Loja\Caixa;
use App\Services\Loja\Fornecedores;
use App\Services\Loja\Lancamentos;
use App\Services\Loja\Maquininhas;
use App\Services\Loja\Metas;
use App\Services\Loja\Notas;
use App\Services\Loja\Precos;
use App\Services\Loja\Recebimentos;
use App\Services\Loja\Vendas;
use App\Support\Demo;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Seis meses de uma loja fictícia (Ateliê Lume), gravados pelos mesmos serviços que as telas usam: os triggers
 * validam e auditam tudo, e a conferência dos registros fecha sem erro.
 *
 * Listas fixas (sem Faker) e sorteio com semente: a mesma data de "hoje" gera sempre os mesmos dados.
 * Nomes, CNPJs, valores e contatos são inventados; o WhatsApp de exemplo é sempre (11) 9 9999-9999.
 */
final class DadosDeDemonstracao
{
    public const WHATSAPP = '(11) 9 9999-9999';

    /** Vendas por mês, do mais antigo ao atual (o atual é proporcional aos dias já passados). */
    private const VENDAS_POR_MES = [9, 11, 13, 15, 17, 19];

    private const FORNECEDORES = [
        'a' => ['Brilho Atacado Exemplo', '27.491.563/0001-86', 'São Paulo'],
        'b' => ['Prata Fina Distribuidora Exemplo', '38.462.017/0001-33', 'Limeira'],
        'c' => ['Aurora Folheados Exemplo', '52.903.186/0001-92', 'Guaporé'],
    ];

    private const CLIENTES = [
        'Ana Beatriz Souza', 'Carla Mendes', 'Juliana Rocha', 'Fernanda Lima', 'Patrícia Alves', 'Mariana Costa',
        'Camila Ribeiro', 'Renata Martins', 'Larissa Freitas', 'Bruna Carvalho', 'Aline Duarte', 'Tatiane Moreira',
        'Vanessa Teixeira', 'Priscila Gomes', 'Débora Cardoso', 'Luana Pires', 'Simone Barros', 'Letícia Nunes',
        'Gabriela Farias', 'Raquel Monteiro', 'Elaine Castro', 'Natália Vieira', 'Cristina Lopes', 'Viviane Batista',
    ];

    /** As primeiras compram mais (recorrentes). */
    private const RECORRENTES = 8;

    /** Clientes com crediário atrasado (parcelas recentes sem baixa). */
    private const DEVEDORAS = ['Tatiane Moreira', 'Luana Pires', 'Elaine Castro'];

    private Randomizer $sorte;

    private string $hoje;

    /** @var list<string> primeiro dia de cada mês, do mais antigo ao atual */
    private array $meses = [];

    /** @var array<string, string> referência => id da peça */
    private array $pecas = [];

    /** @var array<string, int> referência => unidades disponíveis (acompanha as notas, vendas e ajustes) */
    private array $saldo = [];

    /** @var array<string, int> referência => preço do Pix (centavos) */
    private array $pix = [];

    /** @var array<string, string> chave => nome do fornecedor */
    private array $fornecedores = [];

    private function __construct(string $hoje, int $semente)
    {
        $this->hoje = $hoje;
        $this->sorte = new Randomizer(new Mt19937($semente));
        $atual = CarbonImmutable::parse($hoje)->startOfMonth();
        for ($i = count(self::VENDAS_POR_MES) - 1; $i >= 0; $i--) {
            $this->meses[] = $atual->subMonthsNoOverflow($i)->toDateString();
        }
        foreach (Catalogo::pecas() as [$ref, , , $pix]) {
            $this->pix[$ref] = $pix;
        }
    }

    /**
     * Grava a loja de demonstração num banco recém-migrado.
     *
     * @return array<string, int> quantos registros de cada tipo
     */
    public static function semear(?string $hoje = null, int $semente = 2026): array
    {
        $demo = new self($hoje ?? Dinheiro::hoje(), $semente);
        Precos::esquecer();

        return DB::transaction(function () use ($demo) {
            self::pessoa();
            $demo->fornecedores();
            $demo->aporteInicial();
            $demo->mesAMes();
            $demo->baixas();
            $demo->ajustes();
            $demo->cancelamento();
            $demo->caixa();
            $demo->meta();

            return $demo->resumo();
        });
    }

    /** Quem entra pelo botão "Entrar na demonstração": admin, para ver tudo; a senha é sorteada e ninguém a usa. */
    public static function pessoa(): User
    {
        $pessoa = User::query()->where('email', Demo::EMAIL)->first();
        if ($pessoa) {
            return $pessoa;
        }
        $pessoa = (new User)->forceFill(['name' => Demo::NOME, 'email' => Demo::EMAIL, 'role' => User::PAPEL_ADMIN,
            'password' => Str::password(40), 'must_change_password' => false, 'active' => true]);
        $pessoa->save();

        return $pessoa;
    }

    private function fornecedores(): void
    {
        foreach (self::FORNECEDORES as $chave => [$nome, $cnpj, $cidade]) {
            Fornecedor::create(['nome' => $nome, 'tipo' => 'pecas', 'cnpj' => Fornecedores::cnpj($cnpj),
                'whatsapp' => self::WHATSAPP, 'email' => 'contato@example.com', 'cidade' => $cidade,
                'observacao' => 'Fornecedor fictício da demonstração.']);
            $this->fornecedores[$chave] = $nome;
        }
    }

    private function aporteInicial(): void
    {
        Lancamentos::lancar(['data' => $this->meses[0], 'descricao' => 'Capital para começar a loja',
            'categoria_id' => $this->categoria('Aporte'), 'valor' => 150000, 'situacao' => 'pago',
            'conta_id' => $this->conta('Conta da loja'), 'forma' => 'pix']);
    }

    /**
     * Cada mês na ordem: a nota do mês (a 1ª, paga pelo dono, traz o começo do catálogo; as três seguintes trazem
     * peças novas; as últimas repõem as que acabaram) e depois as vendas. As campanhas entram depois da 1ª nota.
     */
    private function mesAMes(): void
    {
        $refs = array_keys($this->pix);
        foreach (array_keys($this->meses) as $mes) {
            match ($mes) {
                0 => $this->nota(0, 'a', 'dono', array_fill_keys(array_slice($refs, 0, 34), 2)),
                1 => $this->nota(1, 'b', 'loja', array_fill_keys(array_slice($refs, 34, 8), 2)),
                2 => $this->nota(2, 'c', 'loja', array_fill_keys(array_slice($refs, 42, 8), 2)),
                3 => $this->nota(3, 'a', 'loja', array_fill_keys(array_slice($refs, 50, 7), 2) + ['LU-058' => 1]),
                default => $this->reposicao($mes),
            };
            if ($mes === 0) {
                $this->campanhas();
            }
            $this->vendasDoMes($mes);
        }
    }

    /** @param  array<string, int>  $itens  referência => quantidade */
    private function nota(int $mes, string $fornecedor, string $pagaPor, array $itens): void
    {
        $dia = $this->dia($mes, 3);
        $catalogo = collect(Catalogo::pecas())->keyBy(0);
        $linhas = [];
        foreach ($itens as $ref => $qtd) {
            [, $nome, $tipo, $pix] = $catalogo[$ref];
            $linhas[] = ['codigo' => $ref, 'descricao' => $nome, 'tipo' => $tipo, 'quantidade' => $qtd,
                'custo' => $this->custo($pix), 'preco_pix' => $pix];
        }
        $numero = str_pad((string) (1200 + $mes * 37), 6, '0', STR_PAD_LEFT);
        Notas::lancar(['fornecedor' => $this->fornecedores[$fornecedor], 'numero' => $numero, 'emissao' => $dia,
            'valor' => (int) collect($linhas)->sum(fn ($l) => $l['quantidade'] * $l['custo']), 'paga_por' => $pagaPor,
            'forma_pagamento' => $pagaPor === 'loja' ? 'pix' : null, 'conta_id' => $this->conta('Conta da loja'), 'itens' => $linhas]);

        foreach ($itens as $ref => $qtd) {
            $this->pecas[$ref] ??= Produto::query()->where('codigo', $ref)->value('id');
            Produto::query()->whereKey($this->pecas[$ref])->update(['ref_site' => $ref]);
            $this->saldo[$ref] = ($this->saldo[$ref] ?? 0) + $qtd;
        }
    }

    /** Reposição no começo dos últimos meses: as peças que acabaram voltam. */
    private function reposicao(int $mes): void
    {
        $acabaram = array_keys(array_filter($this->saldo, fn ($s, $ref) => $s === 0 && $ref !== 'LU-058', ARRAY_FILTER_USE_BOTH));
        if ($acabaram === [] || $this->dia($mes, 3) > $this->hoje) {
            return;
        }
        $this->nota($mes, $mes % 2 ? 'b' : 'a', 'loja', array_fill_keys(array_slice($acabaram, 0, 8), 2));
    }

    /** Uma campanha que já passou e a "Semana Lume", vigente hoje. */
    private function campanhas(): void
    {
        $refs = array_keys($this->pecas);
        $queima = CarbonImmutable::parse($this->meses[2]);
        $this->campanha('Queima de estoque', $queima->addDays(9)->toDateString(), $queima->addDays(19)->toDateString(), 0.20,
            array_slice($refs, 0, 6), false);
        $hoje = CarbonImmutable::parse($this->hoje);
        $this->campanha('Semana Lume', $hoje->subDays(6)->toDateString(), $hoje->addDays(10)->toDateString(), 0.15,
            array_slice($refs, 16, 8), true);
    }

    /** @param  list<string>  $refs */
    private function campanha(string $nome, string $inicio, string $fim, float $desconto, array $refs, bool $leve2): void
    {
        $campanha = Campanha::create(['nome' => $nome, 'inicio' => $inicio, 'fim' => $fim, 'desconto_pix' => $desconto,
            'parcelas_max' => 3, 'leve2_entrega_gratis' => $leve2, 'entrega_gratis_acima' => $leve2 ? 150 : null,
            'observacao' => 'Campanha fictícia da demonstração.']);
        foreach ($refs as $ref) {
            $de = $this->pix[$ref];
            $pix = max(990, intdiv((int) round($de * (1 - $desconto)), 1000) * 1000 - 10);
            CampanhaPeca::create(['campanha_id' => $campanha->id, 'produto_id' => $this->pecas[$ref],
                'preco_de' => Dinheiro::decimal($de), 'preco_pix' => Dinheiro::decimal($pix),
                'preco_cartao' => Dinheiro::decimal(Precos::cartao($pix))]);
        }
    }

    private function vendasDoMes(int $mes): void
    {
        $quantas = self::VENDAS_POR_MES[$mes];
        $inicio = CarbonImmutable::parse($this->meses[$mes]);
        $ultimo = min($inicio->endOfMonth()->toDateString(), $this->hoje);
        $dias = CarbonImmutable::parse($ultimo)->day;
        if ($mes === count(self::VENDAS_POR_MES) - 1) {
            $quantas = max(3, intdiv($quantas * $dias, $inicio->daysInMonth));
        }
        $datas = [];
        for ($i = 0; $i < $quantas; $i++) {
            $datas[] = $inicio->addDays($this->sorte->getInt(min(3, $dias - 1), $dias - 1))->toDateString();
        }
        sort($datas);
        foreach ($datas as $i => $data) {
            // Três meses atrás, as devedoras compram no crediário: as parcelas vencem nos últimos dois meses, sem baixa.
            $this->venda($data, $mes === 3 ? (self::DEVEDORAS[$i] ?? null) : null);
        }
    }

    private function venda(string $data, ?string $devedora = null): void
    {
        $disponiveis = array_keys(array_filter($this->saldo, fn ($s, $ref) => $s > 0 && $ref !== 'LU-058', ARRAY_FILTER_USE_BOTH));
        if ($disponiveis === []) {
            return;
        }
        $refs = [$disponiveis[$this->sorte->getInt(0, count($disponiveis) - 1)]];
        if (count($disponiveis) > 1 && $this->sorte->getInt(1, 4) === 1) {
            $outra = $disponiveis[$this->sorte->getInt(0, count($disponiveis) - 1)];
            if ($outra !== $refs[0]) {
                $refs[] = $outra;
            }
        }

        $sorteio = $this->sorte->getInt(1, 100);
        $forma = match (true) {
            $sorteio <= 34 => 'pix',
            $sorteio <= 44 => 'dinheiro',
            $sorteio <= 54 => 'debito',
            $sorteio <= 69 => 'credito_vista',
            $sorteio <= 79 => 'credito_parcelado',
            default => 'crediario',
        };
        $nome = $devedora ?? ($this->sorte->getInt(1, 100) <= 60
            ? self::CLIENTES[$this->sorte->getInt(0, self::RECORRENTES - 1)]
            : self::CLIENTES[$this->sorte->getInt(self::RECORRENTES, count(self::CLIENTES) - 1)]);
        if ($forma !== 'crediario' && in_array($nome, self::DEVEDORAS, true)) {
            $forma = 'crediario'; // as devedoras compram no crediário
        }

        Vendas::registrar([
            'cliente' => $nome,
            'whatsapp' => $this->sorte->getInt(0, 1) ? self::WHATSAPP : null,
            'data' => $data,
            'forma' => $forma,
            'parcelas' => match ($forma) {
                'crediario' => $this->sorte->getInt(2, 4),
                'credito_parcelado' => $this->sorte->getInt(2, 3),
                default => 1,
            },
            'primeiro_vencimento' => $forma === 'crediario' ? CarbonImmutable::parse($data)->addDays(30)->toDateString() : null,
            'pago_agora' => in_array($forma, ['pix', 'dinheiro'], true),
            'itens' => array_map(fn ($ref) => ['produto_id' => $this->pecas[$ref], 'quantidade' => 1], $refs),
        ]);
        foreach ($refs as $ref) {
            $this->saldo[$ref]--;
        }
    }

    /**
     * Repasses da maquininha no dia previsto (com a taxa da faixa do mês) e parcelas do crediário pagas até
     * alguns dias depois do vencimento. As devedoras deixam as parcelas dos últimos 75 dias em aberto.
     */
    private function baixas(): void
    {
        $abertas = Parcela::query()->with('venda.cliente')->where('vencimento', '<=', $this->hoje)
            ->orderBy('vencimento')->orderBy('numero')->get();
        $limiteDevedoras = CarbonImmutable::parse($this->hoje)->subDays(75)->toDateString();

        foreach ($abertas as $p) {
            $valor = (int) round($p->valor * 100);
            $vencimento = $p->vencimento->toDateString();
            if ($p->pagador === 'maquininha') {
                $venda = $p->venda;
                $faixa = Maquininhas::faixaPara(Maquininhas::noCartao(substr($venda->data_compra->toDateString(), 0, 7)),
                    Maquininhas::faixas($venda->data_compra->toDateString()));
                $taxa = Maquininhas::taxa($faixa, $venda->forma, (int) $venda->parcelas);
                Recebimentos::darBaixa(['parcela_id' => $p->id, 'data' => $vencimento, 'valor' => $valor,
                    'liquido' => $valor - (int) round($valor * $taxa)]);

                continue;
            }
            if ($p->venda->forma !== 'crediario' || DB::table('recebimentos')->where('parcela_id', $p->id)->whereNull('estornado_em')->exists()) {
                continue; // à vista já entrou no ato da venda
            }
            if (in_array($p->venda->cliente->nome, self::DEVEDORAS, true) && $vencimento >= $limiteDevedoras) {
                continue;
            }
            $pagou = CarbonImmutable::parse($vencimento)->addDays($this->sorte->getInt(0, 4))->toDateString();
            if ($pagou <= $this->hoje) {
                Recebimentos::darBaixa(['parcela_id' => $p->id, 'data' => $pagou, 'valor' => $valor,
                    'forma' => $this->sorte->getInt(0, 3) ? 'pix' : 'dinheiro']);
            }
        }
    }

    /** Uma perda (a LU-058, que fica indisponível como no site) e um brinde para uma cliente fiel. */
    private function ajustes(): void
    {
        Notas::ajustar(['produto_id' => $this->pecas['LU-058'], 'quantidade' => 1, 'motivo' => 'perda',
            'data' => $this->dia(3, 20), 'observacao' => 'Fecho quebrado na conferência.']);
        $this->saldo['LU-058']--;

        $brinde = array_key_first(array_filter($this->saldo, fn ($s) => $s > 0));
        if ($brinde !== null) {
            Notas::ajustar(['produto_id' => $this->pecas[$brinde], 'quantidade' => 1, 'motivo' => 'brinde',
                'data' => $this->dia(4, 12), 'observacao' => 'Presente de aniversário para cliente fiel.']);
            $this->saldo[$brinde]--;
        }
    }

    /** Despesas do mês, repasse da maquininha para a conta da loja, retirada do dono e contas a pagar. */
    private function caixa(): void
    {
        $loja = $this->conta('Conta da loja');
        foreach (array_keys($this->meses) as $mes) {
            $this->despesa($mes, 5, 'Caixinhas e saquinhos', 'Embalagens', $this->sorte->getInt(80, 160) * 100, 'Caixinhas & Cia Exemplo');
            $this->despesa($mes, 10, 'Internet e celular', 'Despesas fixas', 11990);
            $this->despesa($mes, 15, 'Impulsionamento no Instagram', 'Divulgação', $this->sorte->getInt(5, 15) * 1000);
            $this->despesa($mes, 20, 'DAS do MEI', 'Impostos', 7690);
            if ($this->sorte->getInt(0, 1)) {
                $this->despesa($mes, 18, 'Entrega por aplicativo', 'Frete', $this->sorte->getInt(25, 45) * 100);
            }

            $fim = min(CarbonImmutable::parse($this->meses[$mes])->endOfMonth()->toDateString(), $this->hoje);
            $maquininha = Caixa::saldos($fim)->firstWhere('nome', 'Maquininha')->saldo;
            if ($maquininha > 0 && $fim < $this->hoje) {
                Lancamentos::lancar(['data' => $fim, 'descricao' => 'Saque da maquininha para a conta da loja',
                    'categoria_id' => $this->categoria('Transferência'), 'valor' => $maquininha, 'situacao' => 'pago',
                    'conta_id' => $this->conta('Maquininha'), 'conta_destino_id' => $loja]);
            }

            $dia28 = $this->dia($mes, 28);
            $retirada = $this->sorte->getInt(3, 5) * 10000;
            if ($mes >= 2 && $dia28 < $this->hoje && Caixa::saldos($dia28)->firstWhere('nome', 'Conta da loja')->saldo > $retirada + 50000) {
                Lancamentos::lancar(['data' => $dia28, 'descricao' => 'Pró-labore do mês', 'categoria_id' => $this->categoria('Retirada'),
                    'valor' => $retirada, 'situacao' => 'pago', 'conta_id' => $loja, 'forma' => 'pix']);
            }
        }

        Lancamentos::lancar(['data' => CarbonImmutable::parse($this->hoje)->addDays(5)->toDateString(),
            'descricao' => 'Anúncio da Semana Lume', 'categoria_id' => $this->categoria('Divulgação'), 'valor' => 9000,
            'situacao' => 'a_pagar']);
    }

    private function despesa(int $mes, int $dia, string $descricao, string $categoria, int $valor, ?string $fornecedor = null): void
    {
        $data = $this->dia($mes, $dia);
        $futura = $data > $this->hoje;
        if ($futura && $mes < count($this->meses) - 1) {
            return;
        }
        Lancamentos::lancar(['data' => $data, 'descricao' => $descricao, 'categoria_id' => $this->categoria($categoria),
            'valor' => $valor, 'situacao' => $futura ? 'a_pagar' : 'pago', 'conta_id' => $this->conta('Conta da loja'),
            'forma' => 'pix', 'fornecedor' => $fornecedor]);
    }

    /** Uma venda lançada em dobro e apagada com motivo (o recebido é estornado e a peça volta ao estoque). */
    private function cancelamento(): void
    {
        $inicio = $this->meses[3];
        $fim = CarbonImmutable::parse($inicio)->endOfMonth()->toDateString();
        $venda = Venda::query()->where('forma', 'pix')->whereBetween('data_compra', [$inicio, $fim])->orderBy('numero')->first();
        if ($venda) {
            Vendas::cancelar($venda, 'Lançada em dobro por engano.');
        }
    }

    /** Meta do mês atual: o mês passado + 10%, arredondado para cima em R$ 100. */
    private function meta(): void
    {
        $anterior = $this->meses[count($this->meses) - 2];
        $vendido = (int) round(((float) DB::table('vendas')->whereNull('cancelada_em')
            ->whereBetween('data_compra', [$anterior, CarbonImmutable::parse($anterior)->endOfMonth()->toDateString()])->sum('valor')) * 100);
        $meta = max(100000, (int) ceil($vendido * 1.1 / 10000) * 10000);
        Metas::definir(substr($this->hoje, 0, 7), $meta, 'Semana Lume');
    }

    /** @return array<string, int> */
    private function resumo(): array
    {
        $tabelas = ['fornecedores', 'produtos', 'notas_fiscais', 'clientes', 'vendas', 'parcelas', 'recebimentos',
            'lancamentos_caixa', 'campanhas', 'ajustes_estoque', 'metas_mensais'];

        return collect($tabelas)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    /** Dia N do mês (o último dia, se o mês for mais curto). */
    private function dia(int $mes, int $dia): string
    {
        $inicio = CarbonImmutable::parse($this->meses[$mes]);

        return $inicio->addDays(min($dia, $inicio->daysInMonth) - 1)->toDateString();
    }

    /** Custo de fornecedor fictício: cerca de 42% do preço do Pix, em reais redondos. */
    private function custo(int $pix): int
    {
        return intdiv($pix * 42, 10000) * 100;
    }

    private function conta(string $nome): string
    {
        return DB::table('contas')->where('nome', $nome)->value('id');
    }

    private function categoria(string $comeco): string
    {
        return DB::table('categorias_caixa')->where('nome', 'like', "%{$comeco}%")->value('id');
    }
}
