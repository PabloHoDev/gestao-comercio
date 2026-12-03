<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sessões guardadas no banco (SESSION_DRIVER=database): trocar a senha e desativar a pessoa
 * encerram as sessões dela na hora.
 */
final class Sessoes
{
    /** Apaga as sessões da pessoa; $exceto mantém a do aparelho atual (ex.: depois de trocar a senha). */
    public static function encerrarTodas(User $pessoa, ?string $exceto = null): int
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $pessoa->getKey())
            ->when($exceto, fn ($q) => $q->where('id', '!=', $exceto))
            ->delete();
    }
}
