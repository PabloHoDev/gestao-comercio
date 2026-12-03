<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `campanha_pecas`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class CampanhaPeca extends Model
{
    use HasUuids;

    protected $table = 'campanha_pecas';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['campanha_id', 'produto_id', 'preco_de', 'preco_pix', 'preco_cartao'];

    protected function casts(): array
    {
        return [
            'preco_de' => 'decimal:2',
            'preco_pix' => 'decimal:2',
            'preco_cartao' => 'decimal:2',
        ];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
