<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `venda_itens`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class VendaItem extends Model
{
    use HasUuids;

    protected $table = 'venda_itens';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['venda_id', 'produto_id', 'descricao', 'quantidade', 'preco_unitario', 'tabela_preco'];

    protected function casts(): array
    {
        return [
            'preco_unitario' => 'decimal:2',
        ];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
