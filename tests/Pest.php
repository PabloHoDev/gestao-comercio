<?php

use Tests\TestCase;

/*
| Testes de Feature sobem o app Laravel. Teste que grava no banco usa
| uses(\Tests\Support\BancoDeTestes::class): migrations pelo usuário "migra",
| testes pelo usuário do app (sem DDL), como na produção.
*/
pest()->extend(TestCase::class)->in('Feature');
