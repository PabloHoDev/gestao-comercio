<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tabela `clientes`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Cliente extends Model
{
    use HasUuids;

    protected $table = 'clientes';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nome', 'whatsapp', 'cliente_desde', 'preferencias', 'observacoes'];

    protected function casts(): array
    {
        return [
            'cliente_desde' => 'date:Y-m-d',
        ];
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(Venda::class);
    }
}
