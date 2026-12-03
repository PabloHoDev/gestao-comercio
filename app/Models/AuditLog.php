<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * Auditoria: só leitura. Quem grava são os triggers (mudanças de linha) e o serviço Auditoria
 * (eventos como entrar e sair), sempre por insert; o banco recusa UPDATE e DELETE.
 * details nunca leva nome, e-mail, senha ou valor.
 */
#[WithoutTimestamps]
class AuditLog extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'details' => 'array'];
    }
}
