<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabela `trocas_cliente`: a peça devolvida volta ao estoque, a nova sai e a diferença é acertada no caixa (E4).
 * Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = desfazer (estornar) com motivo.
 */
class TrocaCliente extends Model
{
    use HasUuids;

    protected $table = 'trocas_cliente';

    /** Colunas que os serviços gravam. id, criado_por e estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['venda_id', 'venda_item_id', 'produto_devolvido_id', 'produto_novo_id', 'quantidade',
        'preco_devolvido', 'preco_novo', 'tabela_preco', 'diferenca', 'data', 'observacao'];

    protected function casts(): array
    {
        return [
            'data' => 'date:Y-m-d',
            'preco_devolvido' => 'decimal:2',
            'preco_novo' => 'decimal:2',
            'diferenca' => 'decimal:2',
            'estornado_em' => 'datetime',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function devolvido(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'produto_devolvido_id');
    }

    public function novo(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'produto_novo_id');
    }
}
