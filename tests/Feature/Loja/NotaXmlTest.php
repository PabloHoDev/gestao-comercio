<?php

use App\Models\Loja\Fornecedor;
use App\Models\Loja\NotaFiscal;
use App\Services\Loja\Estoque;
use App\Services\Loja\Notas;
use App\Services\Loja\NotaXml;
use App\Services\Loja\Precos;
use App\Services\Loja\Recusa;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDeTestes;
use Tests\Support\Loja;
use Tests\Support\Pessoas;

/*
| Importar nota pelo XML da NF-e (E5): o XML (fictício, em tests/Fixtures) preenche a nota para conferir e lançar.
| Código = cProd (editável), fornecedor pelo CNPJ, XML não guardado. Nada é gravado só por ler o XML.
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Precos::esquecer();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 15:00', 'UTC'));
});

function xmlDeExemplo(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/nfe-exemplo.xml'));
}

it('lê número, emissão, emitente, CNPJ, valor e peças, com avisos de arredondamento e de frete', function () {
    $nota = NotaXml::ler(xmlDeExemplo());

    expect($nota['numero'])->toBe('4521')
        ->and($nota['emissao'])->toBe('2026-11-28')
        ->and($nota['fornecedor'])->toBe('FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA')
        ->and($nota['cnpj'])->toBe('90.765.432/0001-86')
        ->and($nota['valor'])->toBe(15190)
        ->and($nota['itens'])->toBe([
            ['codigo' => 'BR-1001', 'descricao' => 'BRINCO ARGOLA DOURADA', 'quantidade' => 2, 'custo' => 2500, 'desconto' => 500],
            ['codigo' => 'CL-2002', 'descricao' => 'COLAR PONTO DE LUZ', 'quantidade' => 1, 'custo' => 4890, 'desconto' => 0],
            ['codigo' => 'AN-3003', 'descricao' => 'ANEL SOLITARIO', 'quantidade' => 3, 'custo' => 1533, 'desconto' => 0],
        ])
        ->and(implode(' | ', $nota['avisos']))->toContain('Fornecedor novo')
        ->toContain('Peça AN-3003')->toContain('peças somam R$ 139,89')
        ->and(NotaFiscal::query()->count())->toBe(0);
});

it('acha o fornecedor pelo CNPJ, mesmo com outro nome no cadastro', function () {
    Loja::fornecedor(['nome' => 'Bijuterias Exemplo', 'cnpj' => '90.765.432/0001-86']);
    $nota = NotaXml::ler(xmlDeExemplo());

    expect($nota['fornecedor'])->toBe('Bijuterias Exemplo')
        ->and(implode(' | ', $nota['avisos']))->toContain('Fornecedor achado pelo CNPJ')->not->toContain('Fornecedor novo');
});

it('recusa o que não é NF-e, XML com DOCTYPE e quantidade quebrada', function () {
    $bomba = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>';

    expect(fn () => NotaXml::ler('isto não é xml'))->toThrow(Recusa::class, 'não é um XML de NF-e válido')
        ->and(fn () => NotaXml::ler($bomba))->toThrow(Recusa::class, 'não é um XML de NF-e válido')
        ->and(fn () => NotaXml::ler('<?xml version="1.0"?><nota><numero>1</numero></nota>'))->toThrow(Recusa::class, 'falta a parte infNFe')
        ->and(fn () => NotaXml::ler(str_replace('<qCom>1.0000</qCom>', '<qCom>1.5000</qCom>', xmlDeExemplo())))
        ->toThrow(Recusa::class, 'Linha 2 do XML: quantidade 1.5000');
});

it('lê valores com 3 casas decimais sem confundir com milhar', function () {
    expect(NotaXml::centavos('15.333'))->toBe(1533)
        ->and(NotaXml::centavos('1234.5'))->toBe(123450)
        ->and(NotaXml::centavos('1.234,56'))->toBeNull();
});

it('pela tela: envia o XML, abre a nota preenchida e lança com o fornecedor e o CNPJ', function () {
    $this->actingAs(Pessoas::dono());

    $this->get(route('estoque.notas'))->assertOk()->assertSee('+ Importar XML da NF-e');
    $this->get(route('estoque.notas.importar'))->assertOk()->assertSee('Arquivo XML da nota');

    $this->post(route('estoque.notas.importar.ler'), ['xml' => UploadedFile::fake()->createWithContent('nota-4521.xml', xmlDeExemplo())])
        ->assertRedirect(route('estoque.notas.create'))
        ->assertSessionHasInput('numero', '4521')->assertSessionHasInput('valor', '151,90')
        ->assertSessionHasInput('cnpj', '90.765.432/0001-86')->assertSessionHasInput('itens.0.custo', '25,00')
        ->assertSessionHasInput('itens.0.desconto', '5,00');

    $this->get(route('estoque.notas.create'))->assertOk()->assertSee('Nota lida do XML')->assertSee('Fornecedor novo');

    // Na conferência, o código do anel vira o da loja e os tipos das peças novas são escolhidos.
    $this->post(route('estoque.notas.store'), ['fornecedor' => 'FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA', 'cnpj' => '90.765.432/0001-86',
        'numero' => '4521', 'emissao' => '2026-11-28', 'valor' => '151,90', 'paga_por' => 'dono', 'itens' => [
            ['codigo' => 'BR-1001', 'descricao' => 'BRINCO ARGOLA DOURADA', 'tipo' => 'brincos', 'quantidade' => '2', 'custo' => '25,00', 'desconto' => '5,00'],
            ['codigo' => 'CL-2002', 'descricao' => 'COLAR PONTO DE LUZ', 'tipo' => 'colares', 'quantidade' => '1', 'custo' => '48,90', 'desconto' => ''],
            ['codigo' => '070300', 'descricao' => 'ANEL SOLITARIO', 'tipo' => 'aneis', 'quantidade' => '3', 'custo' => '15,33', 'desconto' => ''],
        ]])->assertRedirect(route('estoque.notas'))->assertSessionHasNoErrors();

    $fornecedor = Fornecedor::query()->where('cnpj', '90.765.432/0001-86')->firstOrFail();
    $nota = NotaFiscal::query()->where('numero', '4521')->firstOrFail();
    $anel = DB::table('produtos')->where('codigo', '070300')->value('id');

    expect($fornecedor->nome)->toBe('FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA')
        ->and($nota->fornecedor_id)->toBe($fornecedor->id)
        ->and((float) $nota->valor)->toBe(151.9)
        ->and(Estoque::saldo($anel))->toBe(3)
        ->and(Estoque::pecas([$anel])[$anel]->custo)->toBe(1533);

    // Importar a mesma nota de novo: o fornecedor já vem pelo CNPJ, e lançar outra vez é recusado.
    $this->post(route('estoque.notas.importar.ler'), ['xml' => UploadedFile::fake()->createWithContent('nota-4521.xml', xmlDeExemplo())])
        ->assertRedirect(route('estoque.notas.create'))->assertSessionHasInput('fornecedor', 'FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA');
});

it('pela tela: arquivo que não é XML de NF-e volta com a mensagem', function () {
    $this->actingAs(Pessoas::dono());

    $this->from(route('estoque.notas.importar'))
        ->post(route('estoque.notas.importar.ler'), ['xml' => UploadedFile::fake()->createWithContent('foto.png', 'x')])
        ->assertRedirect(route('estoque.notas.importar'))->assertSessionHasErrors('xml');

    $this->from(route('estoque.notas.importar'))
        ->post(route('estoque.notas.importar.ler'), ['xml' => UploadedFile::fake()->createWithContent('nota.xml', '<?xml version="1.0"?><a/>')])
        ->assertRedirect(route('estoque.notas.importar'))->assertSessionHasErrors(['xml' => 'Este arquivo não é um XML de NF-e (falta a parte infNFe).']);
});

it('o fornecedor achado pelo nome e sem CNPJ passa a ter o CNPJ da nota', function () {
    $id = Loja::fornecedor(['nome' => 'FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA']);
    Notas::lancar(['fornecedor' => 'FORNECEDOR EXEMPLO DE BIJUTERIAS LTDA', 'cnpj' => '90765432000186', 'numero' => '4521',
        'emissao' => '2026-11-28', 'valor' => 1000, 'paga_por' => 'dono',
        'itens' => [['codigo' => 'BR-1001', 'descricao' => 'BRINCO', 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 1000]]]);

    expect(Fornecedor::find($id)->cnpj)->toBe('90.765.432/0001-86')
        ->and(Fornecedor::query()->count())->toBe(1);
});
