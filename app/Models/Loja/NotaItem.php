<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `nota_itens`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class NotaItem extends Model
{
    use HasUuids;

    protected $table = 'nota_itens';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nota_fiscal_id', 'produto_id', 'quantidade', 'custo_unitario', 'desconto'];

    protected function casts(): array
    {
        return [
            'custo_unitario' => 'decimal:2',
            'desconto' => 'decimal:2',
        ];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaFiscal::class, 'nota_fiscal_id');
    }
}
