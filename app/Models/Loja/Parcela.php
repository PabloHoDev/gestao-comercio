<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `parcelas`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Parcela extends Model
{
    use HasUuids;

    protected $table = 'parcelas';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['venda_id', 'numero', 'valor', 'vencimento', 'pagador'];

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2',
            'vencimento' => 'date:Y-m-d',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }
}
