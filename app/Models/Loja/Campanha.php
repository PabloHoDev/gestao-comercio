<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tabela `campanhas`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Campanha extends Model
{
    use HasUuids;

    protected $table = 'campanhas';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nome', 'inicio', 'fim', 'desconto_pix', 'parcelas_max', 'leve2_entrega_gratis', 'entrega_gratis_acima', 'observacao'];

    protected function casts(): array
    {
        return [
            'inicio' => 'date:Y-m-d',
            'fim' => 'date:Y-m-d',
            'desconto_pix' => 'decimal:4',
            'leve2_entrega_gratis' => 'boolean',
            'encerrada_em' => 'datetime',
        ];
    }

    public function pecas(): HasMany
    {
        return $this->hasMany(CampanhaPeca::class);
    }

    /** Campanha valendo no dia (data da loja): dentro do período e não encerrada. */
    public static function vigente(string $dia): ?self
    {
        return self::query()->whereNull('encerrada_em')->where('inicio', '<=', $dia)->where('fim', '>=', $dia)->orderBy('inicio')->first();
    }
}
