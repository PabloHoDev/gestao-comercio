<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| triggers das pessoas e da auditoria.
| Só proteção: validar, preencher datas, auditar e impedir DELETE. Quem pode o quê fica no Laravel.
| Nome: <tabela>_<b|a><i|u|d> (before/after insert/update/delete).
| Autor das ações: @app_user_id / @app_origem / @app_ip, definidos pelo Laravel em cada acesso.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->gatilhos() as $nome => [$momento, $tabela, $corpo]) {
            DB::unprepared("CREATE TRIGGER {$nome} {$momento} ON {$tabela} FOR EACH ROW BEGIN\n{$corpo}\nEND");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->gatilhos()) as $nome) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    private function gatilhos(): array
    {
        return [
            // ---------------------------------------------------------------- auditoria
            'audit_logs_bi' => ['BEFORE INSERT', 'audit_logs', implode("\n", [
                'SET NEW.occurred_at = UTC_TIMESTAMP();',
                'SET NEW.actor_id = COALESCE(NEW.actor_id, @app_user_id);',
                "SET NEW.origin = COALESCE(@app_origem, 'sistema');",
                'SET NEW.ip = COALESCE(NEW.ip, @app_ip);',
                "IF NEW.origin NOT IN ('web', 'cron', 'console', 'sistema') THEN {$this->erro('Origem da auditoria inválida')}; END IF;",
            ])],
            'audit_logs_bu' => ['BEFORE UPDATE', 'audit_logs', $this->erro('A auditoria não pode ser alterada').';'],
            'audit_logs_bd' => ['BEFORE DELETE', 'audit_logs', $this->erro('A auditoria não pode ser apagada').';'],
            'audit_actions_bd' => ['BEFORE DELETE', 'audit_actions', $this->erro('Ninguém é apagado: as ações da auditoria ficam para o histórico').';'],

            // ---------------------------------------------------------------- pessoas
            'users_bi' => ['BEFORE INSERT', 'users', implode("\n", [
                $this->validaPessoa(),
                'SET NEW.deactivated_at = IF(NEW.active, NULL, COALESCE(NEW.deactivated_at, UTC_TIMESTAMP()));',
            ])],
            'users_bu' => ['BEFORE UPDATE', 'users', implode("\n", [
                "IF NEW.id <> OLD.id THEN {$this->erro('A coluna id não pode mudar')}; END IF;",
                $this->validaPessoa(),
                'IF NEW.active THEN SET NEW.deactivated_at = NULL;',
                'ELSEIF OLD.active THEN SET NEW.deactivated_at = UTC_TIMESTAMP();',
                'ELSE SET NEW.deactivated_at = OLD.deactivated_at; END IF;',
            ])],
            'users_bd' => ['BEFORE DELETE', 'users', $this->erro('Ninguém é apagado: desative a pessoa').';'],
            'users_ai' => ['AFTER INSERT', 'users',
                $this->audita('USER_CREATED', "JSON_OBJECT('role', NEW.role)"),
            ],
            'users_au' => ['AFTER UPDATE', 'users', implode("\n", [
                'IF NEW.role <> OLD.role THEN '.$this->audita('USER_ROLE_CHANGED', "JSON_OBJECT('de', OLD.role, 'para', NEW.role)").' END IF;',
                "IF NEW.active <> OLD.active THEN INSERT INTO audit_logs (action, target_table, target_id, details)
                    VALUES (IF(NEW.active, 'USER_REACTIVATED', 'USER_DEACTIVATED'), 'users', NEW.id, JSON_OBJECT()); END IF;",
                'IF NEW.email <> OLD.email THEN '.$this->audita('EMAIL_CHANGED', 'JSON_OBJECT()').' END IF;',
                'IF NOT (NEW.google_id <=> OLD.google_id) THEN '.$this->audita('GOOGLE_LINKED', "JSON_OBJECT('vinculado', NEW.google_id IS NOT NULL)").' END IF;',
            ])],
        ];
    }

    private function erro(string $mensagem): string
    {
        return "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensagem}'";
    }

    /** Grava um evento da pessoa; quem, quando, origem e IP vêm do trigger audit_logs_bi. */
    private function audita(string $acao, string $detalhes): string
    {
        return "INSERT INTO audit_logs (action, target_table, target_id, details) VALUES ('{$acao}', 'users', NEW.id, {$detalhes});";
    }

    private function validaPessoa(): string
    {
        return implode("\n", [
            "IF NEW.name IS NULL OR TRIM(NEW.name) = '' THEN {$this->erro('O nome não pode ficar vazio')}; END IF;",
            "IF NEW.email IS NULL OR LOCATE('@', NEW.email) < 2 THEN {$this->erro('E-mail inválido')}; END IF;",
            "IF NEW.role IS NULL OR NEW.role NOT IN ('dono', 'admin') THEN {$this->erro('Papel inválido (dono ou admin)')}; END IF;",
        ]);
    }
};
