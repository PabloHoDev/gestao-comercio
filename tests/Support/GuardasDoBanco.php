<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Guardas gerais do banco: valem para TODA migration, inclusive as futuras.
 * Cada método devolve a lista de violações (vazia = tudo certo).
 *
 * As consultas usam a conexão "migra": o MySQL esconde os triggers de quem não tem o
 * privilégio TRIGGER, então pelo usuário do app as guardas passariam "no vazio".
 */
class GuardasDoBanco
{
    /**
     * Tabelas técnicas do framework: livres do anti-DELETE (decisão 3.3).
     * Acrescentar aqui só tabela que o próprio Laravel apaga (sessões, cache, fila).
     */
    public const TABELAS_TECNICAS = [
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
    ];

    public const COLLATION = 'utf8mb4_unicode_ci';

    public static function conexao(): Connection
    {
        return DB::connection('migra');
    }

    /** @return list<string> */
    public static function tabelas(): array
    {
        return array_map(fn ($t) => $t->nome, self::conexao()->select(
            "select table_name as nome from information_schema.tables
             where table_schema = database() and table_type = 'BASE TABLE' order by table_name"
        ));
    }

    /** Toda tabela em InnoDB (transações e chaves estrangeiras). */
    public static function tabelasForaDoInnoDB(): array
    {
        return self::lista(
            "select concat(table_name, ' (', engine, ')') as v from information_schema.tables
             where table_schema = database() and table_type = 'BASE TABLE' and engine <> 'InnoDB'"
        );
    }

    /** Tabelas e colunas de texto em utf8mb4_unicode_ci (emojis e acentos; o padrão do servidor é utf8). */
    public static function textoForaDoUtf8mb4(): array
    {
        return array_merge(
            self::lista(
                "select concat(table_name, ' (', table_collation, ')') as v from information_schema.tables
                 where table_schema = database() and table_type = 'BASE TABLE' and table_collation <> ?",
                [self::COLLATION]
            ),
            self::lista(
                "select concat(table_name, '.', column_name, ' (', collation_name, ')') as v from information_schema.columns
                 where table_schema = database() and collation_name is not null and collation_name <> ?",
                [self::COLLATION]
            ),
        );
    }

    /** Toda tabela com chave primária. */
    public static function tabelasSemChavePrimaria(): array
    {
        return self::lista(
            "select t.table_name as v from information_schema.tables t
             left join information_schema.table_constraints c
               on c.table_schema = t.table_schema and c.table_name = t.table_name and c.constraint_type = 'PRIMARY KEY'
             where t.table_schema = database() and t.table_type = 'BASE TABLE' and c.constraint_name is null"
        );
    }

    /** Instantes em DATETIME (UTC), nunca TIMESTAMP: o TIMESTAMP acaba em 2038. */
    public static function colunasTimestamp(): array
    {
        return self::lista(
            "select concat(table_name, '.', column_name) as v from information_schema.columns
             where table_schema = database() and data_type = 'timestamp'"
        );
    }

    /** "Ninguém é apagado" (D6): toda tabela de negócio tem trigger BEFORE DELETE. */
    public static function tabelasDeNegocioSemAntiDelete(): array
    {
        $comTrigger = array_map(fn ($t) => $t->tabela, self::conexao()->select(
            "select distinct event_object_table as tabela from information_schema.triggers
             where trigger_schema = database() and event_manipulation = 'DELETE' and action_timing = 'BEFORE'"
        ));

        return array_values(array_diff(self::tabelas(), self::TABELAS_TECNICAS, $comTrigger));
    }

    /** Triggers assinados (DEFINER) pelo usuário das migrations (regra 3.7). */
    public static function triggersComOutroDono(): array
    {
        $migra = config('database.connections.migra.username');

        return self::lista(
            "select concat(trigger_name, ' (', definer, ')') as v from information_schema.triggers
             where trigger_schema = database() and substring_index(definer, '@', 1) <> ?",
            [$migra]
        );
    }

    /** Triggers criados em modo estrito (o servidor não é estrito; fora das migrations o modo vem errado). */
    public static function triggersSemModoEstrito(): array
    {
        return self::lista(
            "select concat(trigger_name, ' (', sql_mode, ')') as v from information_schema.triggers
             where trigger_schema = database() and sql_mode not like '%STRICT_TRANS_TABLES%'"
        );
    }

    /** @return list<string> */
    private static function lista(string $sql, array $parametros = []): array
    {
        return array_map(fn ($linha) => $linha->v, self::conexao()->select($sql, $parametros));
    }
}
