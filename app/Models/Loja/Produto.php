<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabela `produtos`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Produto extends Model
{
    use HasUuids;

    protected $table = 'produtos';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['codigo', 'ref_site', 'descricao', 'tipo', 'preco_pix_manual', 'observacao'];

    protected function casts(): array
    {
        return [
            'preco_pix_manual' => 'decimal:2',
        ];
    }
}
