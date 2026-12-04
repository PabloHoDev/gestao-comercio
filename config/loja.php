<?php

/*
| Dados da loja usados nas telas e nas mensagens. Trocar de loja é editar este arquivo, os tokens de cor em
| resources/css/app.css, o componente x-marca e os ícones em public/.
|
| O Ateliê Lume é uma marca fictícia (a mesma da vitrine-loja): nome, cidade e contatos são de demonstração.
*/

$nome = env('LOJA_NOME', 'Ateliê Lume');

// Gênero do nome da marca ("o Ateliê", "a Loja"): os textos com preposição saem daqui, sem erro de concordância.
$artigo = env('LOJA_ARTIGO', 'o') === 'a' ? 'a' : 'o';

return [

    'nome' => $nome,

    'marca' => [
        'de' => "d{$artigo} {$nome}", // "Monograma do Ateliê Lume"
        'em' => ($artigo === 'o' ? 'no' : 'na')." {$nome}", // "Chegaram peças novas no Ateliê Lume"
    ],

    'descritor' => 'Semijoias',

    // Prefixo das referências das peças no site da loja (LU-001), o mesmo da vitrine.
    'prefixo_ref' => 'LU',

    // Fotos do site, pela referência (lu-001-1.webp). Opcional: sem a pasta, vale só a foto enviada pelo app.
    'fotos_site' => env('LOJA_FOTOS_SITE', resource_path('fotos-site')),

    // Liga o comando demo:recriar, que APAGA o banco e grava a loja fictícia de demonstração. Só no ambiente da
    // demonstração e na máquina de quem desenvolve; nunca no banco de uma loja de verdade.
    'demo' => (bool) env('LOJA_DEMO', false),

];
