<?php

use Illuminate\Database\QueryException;
use Tests\Support\BancoDeTestes;
use Tests\Support\GuardasDoBanco as G;

uses(BancoDeTestes::class);

/*
| Guardas gerais do banco: valem para toda migration, inclusive as futuras.
| Uma migration nova que quebre alguma regra faz este teste falhar.
*/
it('usa InnoDB em todas as tabelas', fn () => expect(G::tabelasForaDoInnoDB())->toBe([]));
it('usa utf8mb4_unicode_ci em tabelas e colunas de texto', fn () => expect(G::textoForaDoUtf8mb4())->toBe([]));
it('tem chave primária em todas as tabelas', fn () => expect(G::tabelasSemChavePrimaria())->toBe([]));
it('não usa TIMESTAMP (acaba em 2038)', fn () => expect(G::colunasTimestamp())->toBe([]));
it('protege toda tabela de negócio contra DELETE', fn () => expect(G::tabelasDeNegocioSemAntiDelete())->toBe([]));
it('tem triggers assinados pelo usuário das migrations', fn () => expect(G::triggersComOutroDono())->toBe([]));
it('tem triggers criados em modo estrito', fn () => expect(G::triggersSemModoEstrito())->toBe([]));

it('o usuário do app não consegue mudar a estrutura do banco', function () {
    expect(fn () => DB::statement('create table proibida (id int primary key)'))
        ->toThrow(QueryException::class);
});
