<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tabela `notas_fiscais`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class NotaFiscal extends Model
{
    use HasUuids;

    protected $table = 'notas_fiscais';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['numero', 'avulsa', 'fornecedor_id', 'emissao', 'valor', 'forma_pagamento', 'paga_por', 'observacao'];

    protected function casts(): array
    {
        return [
            'avulsa' => 'boolean',
            'emissao' => 'date:Y-m-d',
            'valor' => 'decimal:2',
            'cancelada_em' => 'datetime',
        ];
    }

    /** Como a nota aparece nas telas: "Nota 123" ou "Peça avulsa AV-001". */
    public function rotulo(): string
    {
        return ($this->avulsa ? 'Peça avulsa ' : 'Nota ').$this->numero;
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function itens(): HasMany
    {
        return $this->hasMany(NotaItem::class);
    }

    public function trocas(): HasMany
    {
        return $this->hasMany(TrocaFornecedor::class);
    }
}
