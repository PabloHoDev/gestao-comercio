<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabela `categorias_caixa`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class CategoriaCaixa extends Model
{
    use HasUuids;

    protected $table = 'categorias_caixa';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nome', 'tipo', 'grupo', 'ativa', 'ordem'];

    protected function casts(): array
    {
        return [
            'ativa' => 'boolean',
        ];
    }
}
