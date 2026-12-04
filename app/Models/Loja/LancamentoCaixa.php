<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tabela `lancamentos_caixa`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class LancamentoCaixa extends Model
{
    use HasUuids;

    protected $table = 'lancamentos_caixa';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['data', 'descricao', 'categoria_id', 'valor', 'situacao', 'conta_id', 'conta_destino_id', 'forma', 'fornecedor_id', 'nota_fiscal_id', 'recebimento_id', 'venda_id', 'troca_cliente_id', 'observacao'];

    protected function casts(): array
    {
        return [
            'data' => 'date:Y-m-d',
            'valor' => 'decimal:2',
            'estornado_em' => 'datetime',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaCaixa::class, 'categoria_id');
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }

    public function contaDestino(): BelongsTo
    {
        return $this->belongsTo(Conta::class, 'conta_destino_id');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }
}
