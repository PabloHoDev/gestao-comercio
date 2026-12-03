<?php

use App\Models\Loja\Produto;
use App\Services\Loja\Fotos;
use App\Services\Loja\Notas;
use App\Services\Loja\Recusa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BancoDeTestes;
use Tests\Support\Pessoas;

/*
| Foto da peça: a do site pela referência, a enviada pelo app (só imagem de verdade), servida só com login,
| e a lista "Sem foto" para fotografar. As fotos "do site" vêm de tests/Fixtures/fotos-site (desenhos fictícios).
*/

uses(BancoDeTestes::class);

beforeEach(function () {
    Storage::fake('local');
    config(['loja.fotos_site' => base_path('tests/Fixtures/fotos-site')]);
});

function pecaParaFoto(string $codigo, ?string $ref = null): string
{
    Notas::lancar(['fornecedor' => 'Fornecedor Teste', 'numero' => 'F'.$codigo, 'emissao' => '2026-11-01', 'valor' => 3500, 'paga_por' => 'dono',
        'itens' => [['codigo' => $codigo, 'descricao' => 'BRINCO FOTO '.$codigo, 'tipo' => 'brincos', 'quantidade' => 1, 'custo' => 3500]]]);
    $id = DB::table('produtos')->where('codigo', $codigo)->value('id');
    if ($ref) {
        DB::table('produtos')->where('id', $id)->update(['ref_site' => $ref]);
    }

    return $id;
}

/** Uma WebP de verdade (a foto fictícia do site), como se viesse do celular. */
function fotoDoCelular(string $nome = 'foto.webp'): UploadedFile
{
    $copia = tempnam(sys_get_temp_dir(), 'foto');
    copy(base_path('tests/Fixtures/fotos-site/lu-002-1.webp'), $copia);

    return new UploadedFile($copia, $nome, 'image/webp', null, true);
}

it('usa a foto do site pela referência e serve só para quem está logado', function () {
    $id = pecaParaFoto('000001', 'LU-002');
    $semFoto = pecaParaFoto('000002');

    expect(Fotos::url(DB::table('produtos')->find($id)))->toStartWith(route('estoque.foto', $id).'?v=')
        ->and(Fotos::url(DB::table('produtos')->find($semFoto)))->toBeNull();

    $this->get("/estoque/pecas/{$id}/foto")->assertRedirect('/entrar');
    $this->actingAs(Pessoas::dono());
    $this->get("/estoque/pecas/{$id}/foto")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get("/estoque/pecas/{$semFoto}/foto")->assertNotFound();
});

it('o dono envia a foto: o arquivo fica fora da pasta pública, com nome gerado, e passa a valer no lugar da do site', function () {
    $id = pecaParaFoto('000001', 'LU-002');
    $this->actingAs(Pessoas::dono());

    $this->post("/estoque/pecas/{$id}/foto", ['foto' => fotoDoCelular('minha foto.webp')])
        ->assertSessionHasNoErrors()->assertSessionHas('status', 'Foto da peça 000001 salva.');

    $foto = DB::table('produtos')->where('id', $id)->value('foto');
    expect($foto)->toMatch('/^[0-9a-f-]{36}\.(webp|jpg|png)$/');
    Storage::disk('local')->assertExists('pecas/'.$foto);
    $this->get("/estoque/pecas/{$id}/foto")->assertOk();
});

it('recusa o que não é imagem, mesmo com nome de foto', function () {
    $id = pecaParaFoto('000001');
    $this->actingAs(Pessoas::dono());
    $falsa = UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "oi";');

    $this->post("/estoque/pecas/{$id}/foto", ['foto' => $falsa])->assertSessionHasErrors(); // pelo tipo do arquivo ou pelo conteúdo (getimagesize)
    expect(DB::table('produtos')->where('id', $id)->value('foto'))->toBeNull();
});

it('lista as peças sem foto para fotografar', function () {
    pecaParaFoto('000001', 'LU-002');
    pecaParaFoto('000002');
    pecaParaFoto('000003');
    $this->actingAs(Pessoas::dono());

    $this->get('/estoque')->assertOk()->assertSee('2 peças sem foto')->assertSee('data-ampliar=', false)->assertSee('📷 Adicionar foto');
    $this->get('/estoque?ver=sem_foto')->assertOk()->assertSee('BRINCO FOTO 000002')->assertSee('BRINCO FOTO 000003')
        ->assertDontSee('BRINCO FOTO 000001');
});

/** Só o cabeçalho de um PNG com o tamanho pedido: o getimagesize lê o tamanho daí, sem precisar do GD. */
function pngDeTamanho(int $largura, int $altura): UploadedFile
{
    $ihdr = 'IHDR'.pack('NNCCCCC', $largura, $altura, 8, 2, 0, 0, 0);
    $png = "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr));
    $arquivo = tempnam(sys_get_temp_dir(), 'png');
    file_put_contents($arquivo, $png);

    return new UploadedFile($arquivo, 'grande.png', 'image/png', null, true);
}

it('recusa foto grande demais para regravar (mais de 6.000 px de lado ou de 24 megapixels)', function (int $largura, int $altura) {
    $id = pecaParaFoto('000001');
    $peca = Produto::query()->findOrFail($id);

    expect(fn () => Fotos::salvar($peca, pngDeTamanho($largura, $altura)))->toThrow(Recusa::class, '24 megapixels')
        ->and(DB::table('produtos')->where('id', $id)->value('foto'))->toBeNull();
})->with([
    'lado maior que 6.000' => [6001, 100],
    '25 megapixels' => [5000, 5000],
]);
