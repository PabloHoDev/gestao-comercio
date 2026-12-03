<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabela `fornecedores`. Autor, auditoria e anti-DELETE ficam nos triggers; corrigir = cancelar/estornar. */
class Fornecedor extends Model
{
    use HasUuids;

    protected $table = 'fornecedores';

    /** Colunas que os serviços gravam. id, criado_por e cancelamento/estorno ficam de fora (o servidor usa forceFill). */
    protected $fillable = ['nome', 'tipo', 'cnpj', 'whatsapp', 'email', 'site', 'cidade', 'contato', 'observacao'];
}
