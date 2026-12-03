<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `ajustes_estoque`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class AjusteEstoque extends Model
{
    use HasUuids;

    protected $table = 'ajustes_estoque';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['produto_id', 'quantidade', 'motivo', 'data', 'nota_fiscal_id', 'observacao'];

    protected function casts(): array
    {
        return [
            'data' => 'date:Y-m-d',
            'estornado_em' => 'datetime',
        ];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
