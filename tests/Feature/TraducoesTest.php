<?php

/*
| Guarda das traduções (correção de 17/11/2026): a troca de senha mostrou "validation.confirmed" porque o
| projeto não tinha lang/pt_BR. Se uma atualização do Laravel trouxer uma regra nova, este teste aponta a chave que falta.
*/

/** @return list<string> todas as chaves de um arquivo de tradução, em "a.b.c" */
function chavesDaTraducao(array $itens, string $prefixo = ''): array
{
    $chaves = [];

    foreach ($itens as $chave => $valor) {
        if ($prefixo === '' && in_array($chave, ['custom', 'attributes'], true)) {
            continue;
        }

        $chaves = is_array($valor)
            ? [...$chaves, ...chavesDaTraducao($valor, "{$prefixo}{$chave}.")]
            : [...$chaves, "{$prefixo}{$chave}"];
    }

    return $chaves;
}

it('o app fala português', function () {
    expect(config('app.locale'))->toBe('pt_BR');
});

it('cada arquivo de tradução do Laravel tem todas as chaves em português', function (string $arquivo) {
    $ingles = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$arquivo}.php");
    $portugues = require lang_path("pt_BR/{$arquivo}.php");

    expect(array_diff(chavesDaTraducao($ingles), chavesDaTraducao($portugues)))->toBe([]);
})->with(['validation', 'auth', 'passwords', 'pagination']);

it('nenhuma mensagem de validação aparece como chave crua', function () {
    foreach (chavesDaTraducao(require lang_path('pt_BR/validation.php')) as $chave) {
        expect(__("validation.{$chave}"))->not->toStartWith('validation.');
    }
});
