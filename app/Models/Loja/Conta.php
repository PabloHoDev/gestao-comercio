<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabela `contas`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Conta extends Model
{
    use HasUuids;

    protected $table = 'contas';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nome', 'tipo', 'saldo_inicial', 'saldo_inicial_em', 'ativa', 'ordem'];

    protected function casts(): array
    {
        return [
            'saldo_inicial' => 'decimal:2',
            'ativa' => 'boolean',
        ];
    }
}
