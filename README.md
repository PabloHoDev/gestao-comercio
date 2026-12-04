# Gestão para pequeno comércio

[![CI](https://github.com/PabloHoDev/gestao-comercio/actions/workflows/ci.yml/badge.svg)](https://github.com/PabloHoDev/gestao-comercio/actions/workflows/ci.yml)
![Status: em construção](https://img.shields.io/badge/status-em%20constru%C3%A7%C3%A3o-orange)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20)
![MySQL 5.7](https://img.shields.io/badge/MySQL-5.7-4479A1)

> *Small-business management app (sales, store credit, inventory, cash flow and goals), built with Laravel and
> MySQL, installable as a PWA. Documentation in Portuguese.*

App de gestão para a loja que vende bem, mas controla tudo em planilha e caderninho: vendas, crediário, estoque,
caixa, fornecedores e metas, num lugar só. Funciona no computador e instala no celular como app.

Esta é a versão genérica, com a marca fictícia **Ateliê Lume** e dados inventados, de um sistema que **roda em
produção numa loja real** desde novembro de 2026. Lá ele substituiu a planilha: a dona lança as vendas e os
recebimentos pelo celular, no balcão.

> 🚧 **Em construção.** O app e as regras de negócio já estão aqui, com testes e CI. Ainda faltam os dados de
> demonstração, o modo demonstração no ar, os prints e a documentação detalhada. O andamento de cada etapa está
> no [roadmap](docs/ROADMAP.md).

## O que o app faz

| Módulo | O que resolve |
|---|---|
| **Visão geral** | O mês num relance: vendido, recebido, em atraso, previsão dos próximos meses e saldo das contas |
| **Vendas** | Venda com várias peças, à vista, no cartão ou no crediário; ficha da venda com o resumo pronto para enviar à cliente |
| **Receber** | Parcelas do crediário, atrasadas primeiro, com o prazo em dias; dar baixa desconta a taxa da maquininha |
| **Clientes** | Histórico de compras e pagamentos de cada cliente, com o que ela ainda deve |
| **Estoque** | Saldo por peça, preço normal, preço no cartão e preço de campanha, foto da peça, peças paradas; entrada por nota do fornecedor e ajustes com motivo |
| **Caixa** | Saldo por conta, despesas, aportes, retiradas, transferências e contas a pagar |
| **Fornecedores e maquininhas** | Cadastro dos fornecedores; taxas de cada maquininha por forma e número de parcelas |
| **Metas** | Meta do mês, definida à mão ou calculada a partir do histórico, com o quanto falta |
| **Busca** | Uma busca só para peças, clientes e vendas |

## Decisões técnicas

O app tinha três requisitos: rodar numa hospedagem compartilhada barata, **não perder dinheiro de ninguém por
erro de cálculo** e **não perder histórico**. Esses requisitos explicam as decisões abaixo.
Cada uma tem o seu registro de decisão (ADR) em [`docs/adr/`](docs/adr/README.md), com o contexto e o que ela custa.

- **Nada é apagado.** Um trigger no banco bloqueia `DELETE` nas tabelas de negócio. "Apagar" uma venda ou um
  recebimento gera um estorno com motivo, e a auditoria é gravada pelo próprio banco, sem depender do código PHP.
- **Dois usuários de banco.** As migrations rodam com um usuário que pode alterar a estrutura. O app usa outro,
  sem `DROP` nem `ALTER`: mesmo uma falha no código não derruba uma tabela.
- **Dinheiro sem arredondamento errado.** Valores em `DECIMAL(12,2)` no banco e cálculos em centavos nos serviços
  PHP. Parcelas, taxas da maquininha e acréscimo do cartão têm testes próprios.
- **MySQL 5.7, sem CTE nem funções de janela.** É o que a hospedagem oferece. As regras ficam em serviços PHP
  testados (`app/Services/Loja`), e a CI roda os testes num MySQL 5.7 configurado igual ao servidor.
- **Datas em UTC e IDs públicos em UUID.** Nenhum ID sequencial aparece na URL.
- **Deploy sem SSH.** Depois de um merge com tudo verde, a CI monta um pacote de produção numa branch `deploy`
  (dependências sem pacotes de desenvolvimento e CSS/JS compilado), e o cPanel puxa esse pacote pelo
  `.cpanel.yml`.
- **Um app só para computador e celular.** Em vez de dois projetos, o mesmo app é responsivo e instalável (PWA).
  Uma base de código, um conjunto de testes, um deploy.

## Segurança

- **Sem cadastro aberto.** Entrar com o Google (só e-mails cadastrados e ativos) ou com e-mail e senha, com limite
  de tentativas (5 por minuto, 20 por hora) e mensagem de erro única.
- Senha temporária obriga a troca no primeiro acesso; trocar a senha encerra as sessões dos outros aparelhos.
- **CSP rígida:** nenhum script ou recurso de outro site; Alpine.js na versão CSP, sem JavaScript inline.
- Campos sensíveis (papel do usuário, ativo) nunca vêm de formulário; Blade sempre escapando a saída.
- **LGPD:** dado de cliente fica só no banco, nunca em log ou no detalhe da auditoria.

Como relatar uma falha: [`SECURITY.md`](SECURITY.md).

## Stack

| Camada | Tecnologia |
|---|---|
| Backend | PHP 8.4, Laravel 13, Socialite (login com Google) |
| Banco | MySQL 5.7 (InnoDB, `utf8mb4`), triggers criados por migration |
| Front | Blade, Tailwind CSS 4, Alpine.js (versão CSP), Vite |
| Testes | Pest, com banco de testes próprio |
| Qualidade | GitHub Actions: testes no MySQL 5.7, Pint, build, auditoria de dependências, Gitleaks |
| Hospedagem | Hospedagem compartilhada com cPanel, sem Node e sem SSH em produção |

## Rodar na sua máquina

Pré-requisitos: PHP 8.4, Composer, Node 24 e MySQL 5.7. Sem o MySQL instalado, dá para subir um com Docker:

```bash
docker run -d --name mysql57 -p 3306:3306 -e MYSQL_ROOT_PASSWORD=root mysql:5.7.44
```

Crie o banco e os dois usuários (troque as senhas e repita para `gestao_testes`, o banco dos testes):

```sql
CREATE DATABASE gestao CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gestao_migra'@'%' IDENTIFIED BY 'senha-do-migra';
GRANT ALL PRIVILEGES ON gestao.* TO 'gestao_migra'@'%';
CREATE USER 'gestao_app'@'%' IDENTIFIED BY 'senha-do-app';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON gestao.* TO 'gestao_app'@'%';
```

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate   # preencher DB_PASSWORD e DB_MIGRA_PASSWORD
php artisan migrate --database=migra
php artisan loja:criar-usuario voce@example.com "Seu Nome" admin   # mostra a senha temporária
php artisan serve                  # http://127.0.0.1:8000
```

Para ver o app com seis meses de uma loja fictícia: `LOJA_DEMO=true` no `.env` e `php artisan demo:recriar`.
O comando **apaga o banco** e grava a demonstração. Com `LOJA_DEMO=true`, a tela de login ganha o botão
"Entrar na demonstração", uma faixa avisa que os dados são fictícios e algumas ações ficam bloqueadas (trocar a
senha, enviar foto, mudar premissas e taxas). No servidor, os dados voltam ao original toda madrugada.

## Testes

```bash
cp .env.example .env.testing       # APP_ENV=testing, DB_DATABASE=gestao_testes e as senhas
php artisan key:generate --env=testing
vendor/bin/pest                    # testes (banco de testes separado)
vendor/bin/pint --test             # formatação, como na CI
```

Os testes cobrem as regras de negócio (preços, parcelas, taxas, saldos de estoque e caixa), as telas, o login e
as **guardas do banco**: conferem que toda tabela é InnoDB e `utf8mb4`, que tem chave primária e nenhum
`TIMESTAMP`, e que o `DELETE` é recusado.

## Estrutura

```text
app/
  Services/Loja/       regras de negócio (preços, vendas, recebimentos, estoque, caixa, metas)
  Http/Controllers/    telas da loja e login
  Http/Middleware/     cabeçalhos de segurança (CSP)
database/migrations/   tabelas e triggers
resources/views/       telas (Blade) e componentes
tests/Feature/         banco, login e telas
docs/                  roadmap (e, na G5, regras de negócio, modelo de dados e ADRs)
```

## Documentação

| Documento | Conteúdo |
|---|---|
| [Roadmap](docs/ROADMAP.md) | Etapas, o que já foi feito e as decisões tomadas |
| [Como contribuir](CONTRIBUTING.md) | Branches, commits, PR e checagens locais |
| [Segurança](SECURITY.md) | Como relatar uma vulnerabilidade |

Na etapa G5 entram as regras de negócio, o modelo de dados com diagrama, os ADRs e o passo a passo do deploy.

## Como foi feito

Desenvolvido em etapas curtas, cada uma numa branch própria com Pull Request e CI verde antes do merge. O
roadmap é atualizado no mesmo PR que fecha cada etapa. O projeto teve apoio
de IA (Claude Code); as regras do repositório para quem programa, gente ou IA, estão no `CLAUDE.md`.

Faz parte do portfólio da [CrowStack](https://crowstack.com.br). Esta é a gestão da loja fictícia Ateliê Lume; o site
da mesma loja (uma vitrine estática, sem backend) está em [`vitrine-loja`](https://github.com/PabloHoDev/vitrine-loja).

## Licença

[MIT](LICENSE)
