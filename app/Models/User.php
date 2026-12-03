<?php

namespace App\Models;

use App\Services\Sessoes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Pessoa que entra no painel: quem é dono da loja e quem administra o sistema (papéis "dono" e "admin").
 *
 * Papel, e-mail, ativo e google_id nunca vêm de formulário (fora do $fillable; o servidor usa forceFill).
 * Sem cadastro aberto: só o comando loja:criar-usuario cria pessoas.
 */
#[Fillable(['name'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable
{
    use HasUuids;

    public const PAPEL_DONO = 'dono';

    public const PAPEL_ADMIN = 'admin';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /** Desativar a pessoa derruba as sessões dela na hora. */
    protected static function booted(): void
    {
        static::updated(function (User $pessoa) {
            if ($pessoa->wasChanged('active') && ! $pessoa->active) {
                Sessoes::encerrarTodas($pessoa);
                $pessoa->forceFill(['remember_token' => null])->saveQuietly();
            }
        });
    }

    public function ehAdmin(): bool
    {
        return $this->role === self::PAPEL_ADMIN && $this->active;
    }
}
