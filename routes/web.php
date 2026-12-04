<?php

use App\Http\Controllers\Auth\DemonstracaoController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SenhaController;
use App\Http\Controllers\Auth\SessaoController;
use App\Http\Controllers\Loja\BuscaController;
use App\Http\Controllers\Loja\CaixaController;
use App\Http\Controllers\Loja\ClienteController;
use App\Http\Controllers\Loja\ConfiguracaoController;
use App\Http\Controllers\Loja\EstoqueController;
use App\Http\Controllers\Loja\FornecedorController;
use App\Http\Controllers\Loja\InicioController;
use App\Http\Controllers\Loja\MaquininhaController;
use App\Http\Controllers\Loja\MetasController;
use App\Http\Controllers\Loja\ReceberController;
use App\Http\Controllers\Loja\VendaController;
use Illuminate\Support\Facades\Route;

// entrar (e-mail e senha; Google quando configurado). Sem cadastro aberto.
Route::middleware('guest')->group(function () {
    Route::get('/entrar', [SessaoController::class, 'create'])->name('entrar.form');
    Route::post('/entrar', [SessaoController::class, 'store'])->name('entrar');
    Route::post('/entrar/google', [GoogleController::class, 'redirecionar'])->name('entrar.google');
    Route::get('/entrar/google/retorno', [GoogleController::class, 'retorno'])->name('entrar.google.retorno');
    // Só com LOJA_DEMO=true (o controller responde 404 fora da demonstração).
    Route::post('/entrar/demonstracao', [DemonstracaoController::class, 'store'])->middleware('throttle:10,1')->name('entrar.demonstracao');
});

Route::middleware('auth')->group(function () {
    Route::get('/senha', [SenhaController::class, 'edit'])->name('senha.form');
    Route::put('/senha', [SenhaController::class, 'update'])->middleware('throttle:6,1')->name('senha.update');
    Route::post('/sair', [SessaoController::class, 'destroy'])->name('sair');

    // Painel da loja. "Apagar" = cancelar/estornar com motivo (nada é apagado do banco).
    Route::get('/', InicioController::class)->name('inicio');

    Route::get('/metas', [MetasController::class, 'index'])->name('metas.index');
    Route::post('/metas', [MetasController::class, 'definir'])->name('metas.definir');
    Route::post('/metas/automatica', [MetasController::class, 'automatica'])->name('metas.automatica');

    Route::get('/vendas', [VendaController::class, 'index'])->name('vendas.index');
    Route::get('/vendas/nova', [VendaController::class, 'create'])->name('vendas.create');
    Route::post('/vendas', [VendaController::class, 'store'])->name('vendas.store');
    Route::get('/vendas/{venda}', [VendaController::class, 'show'])->name('vendas.show');
    Route::post('/vendas/{venda}/apagar', [VendaController::class, 'apagar'])->name('vendas.apagar');
    Route::post('/vendas/{venda}/vencimentos', [VendaController::class, 'vencimentos'])->name('vendas.vencimentos');
    Route::post('/vendas/itens/{item}/peca', [VendaController::class, 'ligarPeca'])->name('vendas.ligar-peca');
    Route::post('/vendas/itens/{item}/troca', [VendaController::class, 'trocar'])->name('vendas.trocas.store');
    Route::post('/vendas/trocas/{troca}/desfazer', [VendaController::class, 'desfazerTroca'])->name('vendas.trocas.desfazer');

    Route::get('/receber', [ReceberController::class, 'index'])->name('receber.index');
    Route::post('/receber/{parcela}', [ReceberController::class, 'baixa'])->name('receber.baixa');
    Route::post('/recebimentos/{recebimento}/apagar', [ReceberController::class, 'apagar'])->name('recebimentos.apagar');

    Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::get('/clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
    Route::put('/clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');

    Route::get('/maquininhas', MaquininhaController::class)->name('maquininhas');

    Route::get('/fornecedores', [FornecedorController::class, 'index'])->name('fornecedores.index');
    Route::get('/fornecedores/novo', [FornecedorController::class, 'create'])->name('fornecedores.create');
    Route::post('/fornecedores', [FornecedorController::class, 'store'])->name('fornecedores.store');
    Route::get('/fornecedores/{fornecedor}', [FornecedorController::class, 'show'])->name('fornecedores.show');
    Route::put('/fornecedores/{fornecedor}', [FornecedorController::class, 'update'])->name('fornecedores.update');

    Route::get('/busca', BuscaController::class)->name('busca');

    // Configurações: só o papel admin (o controller recusa os outros com 403).
    Route::get('/configuracoes', [ConfiguracaoController::class, 'index'])->name('configuracoes');
    Route::put('/configuracoes/premissas', [ConfiguracaoController::class, 'premissas'])->name('configuracoes.premissas');
    Route::post('/configuracoes/taxas', [ConfiguracaoController::class, 'taxas'])->name('configuracoes.taxas');
    Route::get('/configuracoes/conferencia', [ConfiguracaoController::class, 'conferencia'])->name('configuracoes.conferencia');

    Route::get('/estoque', [EstoqueController::class, 'index'])->name('estoque.index');
    Route::put('/estoque/pecas/{produto}', [EstoqueController::class, 'editarPeca'])->name('estoque.pecas.update');
    Route::get('/estoque/pecas/{produto}/foto', [EstoqueController::class, 'foto'])->name('estoque.foto');
    Route::post('/estoque/pecas/{produto}/foto', [EstoqueController::class, 'salvarFoto'])->middleware('throttle:30,1')->name('estoque.foto.salvar');
    Route::get('/estoque/notas', [EstoqueController::class, 'notas'])->name('estoque.notas');
    Route::get('/estoque/notas/nova', [EstoqueController::class, 'novaNota'])->name('estoque.notas.create');
    Route::get('/estoque/notas/importar', [EstoqueController::class, 'importarNota'])->name('estoque.notas.importar');
    Route::post('/estoque/notas/importar', [EstoqueController::class, 'lerXml'])->middleware('throttle:30,1')->name('estoque.notas.importar.ler');
    Route::post('/estoque/notas', [EstoqueController::class, 'salvarNota'])->name('estoque.notas.store');
    Route::get('/estoque/avulsa/nova', [EstoqueController::class, 'novaAvulsa'])->name('estoque.avulsa.create');
    Route::post('/estoque/avulsa', [EstoqueController::class, 'salvarAvulsa'])->name('estoque.avulsa.store');
    Route::post('/estoque/notas/{nota}/apagar', [EstoqueController::class, 'apagarNota'])->name('estoque.notas.apagar');
    Route::post('/estoque/notas/{nota}/trocas', [EstoqueController::class, 'trocar'])->name('estoque.trocas.store');
    Route::post('/estoque/trocas/{troca}/desfazer', [EstoqueController::class, 'desfazerTroca'])->name('estoque.trocas.desfazer');
    Route::post('/estoque/ajustes', [EstoqueController::class, 'ajustar'])->name('estoque.ajustes.store');
    Route::post('/estoque/ajustes/{ajuste}/apagar', [EstoqueController::class, 'apagarAjuste'])->name('estoque.ajustes.apagar');

    Route::get('/caixa', [CaixaController::class, 'index'])->name('caixa.index');
    Route::get('/caixa/novo', [CaixaController::class, 'create'])->name('caixa.create');
    Route::post('/caixa', [CaixaController::class, 'store'])->name('caixa.store');
    Route::post('/caixa/{lancamento}/pagar', [CaixaController::class, 'pagar'])->name('caixa.pagar');
    Route::post('/caixa/{lancamento}/apagar', [CaixaController::class, 'apagar'])->name('caixa.apagar');
});
