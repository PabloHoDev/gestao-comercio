<?php

namespace App\Services;

use App\Models\AuditLog;

/**
 * Eventos que não são mudança de linha (entrar, sair, senha) — o resto os triggers gravam sozinhos.
 * Quem, quando, origem e IP vêm do trigger audit_logs_bi (@app_user_id, @app_origem, @app_ip).
 *
 * details NUNCA leva nome, e-mail, senha ou valor: a auditoria não pode ser apagada nem corrigida.
 */
final class Auditoria
{
    /** @param  array<string, scalar|null>  $detalhes */
    public static function registrar(string $acao, ?string $tabela = null, ?string $alvo = null, array $detalhes = []): void
    {
        AuditLog::query()->insert([
            'action' => $acao,
            'target_table' => $tabela,
            'target_id' => $alvo,
            'details' => json_encode((object) $detalhes), // a coluna não aceita vazio: sem detalhe = {}
        ]);
    }
}
