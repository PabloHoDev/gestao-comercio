<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Banco limpo para testes que gravam dados: use este trait no lugar do RefreshDatabase.
 *
 * As migrations rodam uma vez pelo usuário de estrutura (conexão "migra"), como no deploy;
 * cada teste roda dentro de uma transação desfeita no fim, pela conexão padrão (usuário do app, sem DDL).
 *
 * (Fica num trait, não no TestCase: o método de um trait vence o herdado da classe-mãe,
 * então o RefreshDatabase aplicado pelo Pest ignoraria a configuração do TestCase.)
 */
trait BancoDeTestes
{
    use RefreshDatabase;

    protected function migrateFreshUsing()
    {
        return [
            '--database' => 'migra',
            '--drop-views' => $this->shouldDropViews(),
            '--seed' => $this->shouldSeed(),
        ];
    }
}
