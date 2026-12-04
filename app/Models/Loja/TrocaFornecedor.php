<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabela `trocas_fornecedor`: a peça de uma nota volta ao fornecedor e outra entra no lugar (E3).
 * Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = desfazer (estornar) com motivo.
 */
class TrocaFornecedor extends Model
{
    use HasUuids;

    protected $table = 'trocas_fornecedor';

    /** Colunas que os serviços gravam. id, criado_por e estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nota_fiscal_id', 'produto_saiu_id', 'produto_entrou_id', 'quantidade', 'custo_unitario', 'data', 'observacao'];

    protected function casts(): array
    {
        return [
            'data' => 'date:Y-m-d',
            'custo_unitario' => 'decimal:2',
            'estornado_em' => 'datetime',
        ];
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaFiscal::class, 'nota_fiscal_id');
    }

    public function saiu(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'produto_saiu_id');
    }

    public function entrou(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'produto_entrou_id');
    }
}
