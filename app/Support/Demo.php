<?php

namespace App\Support;

/**
 * Modo demonstração (G3), ligado por LOJA_DEMO=true no .env. Quem visita entra por um botão numa pessoa fictícia
 * (papel admin, para ver tudo) e pode usar o app; tudo volta ao original toda madrugada (demo:recriar às 04:00).
 * Ficam de fora só as ações que não fazem sentido numa conta compartilhada ou que gastam o servidor.
 */
final class Demo
{
    public const EMAIL = 'demonstracao@example.com';

    public const NOME = 'Visitante da demonstração';

    /** Gravações por minuto, por IP (o servidor é compartilhado com outros apps). */
    public const GRAVACOES_POR_MINUTO = 20;

    /** Rota => o que ela faria. Na demonstração, recusadas com aviso. */
    public const BLOQUEADAS = [
        'senha.form' => 'trocar a senha',
        'senha.update' => 'trocar a senha',
        'estoque.foto.salvar' => 'enviar fotos',
        'configuracoes.premissas' => 'mudar as premissas de preço',
        'configuracoes.taxas' => 'mudar as taxas da maquininha',
    ];

    public static function ligada(): bool
    {
        return (bool) config('loja.demo');
    }
}
