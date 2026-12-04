<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tabela `vendas`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Venda extends Model
{
    /** Vendas com algum item sem peça ligada (lucro aproximado). */
    public function scopeSemPeca($query)
    {
        return $query->whereExists(fn ($q) => $q->from('venda_itens')->whereColumn('venda_itens.venda_id', 'vendas.id')->whereNull('venda_itens.produto_id'));
    }

    use HasUuids;

    protected $table = 'vendas';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['numero', 'cliente_id', 'data_compra', 'valor_bruto', 'desconto', 'valor', 'forma', 'parcelas', 'primeiro_vencimento', 'observacao', 'campanha_id'];

    protected function casts(): array
    {
        return [
            'data_compra' => 'date:Y-m-d',
            'primeiro_vencimento' => 'date:Y-m-d',
            'valor_bruto' => 'decimal:2',
            'desconto' => 'decimal:2',
            'valor' => 'decimal:2',
            'cancelada_em' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function itens(): HasMany
    {
        return $this->hasMany(VendaItem::class);
    }

    public function listaParcelas(): HasMany
    {
        return $this->hasMany(Parcela::class)->orderBy('numero');
    }

    public function recebimentos(): HasMany
    {
        return $this->hasMany(Recebimento::class);
    }

    public function trocas(): HasMany
    {
        return $this->hasMany(TrocaCliente::class);
    }

    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }

    /** V001, V002… */
    public function getCodigoAttribute(): string
    {
        return 'V'.str_pad((string) $this->numero, 3, '0', STR_PAD_LEFT);
    }
}
