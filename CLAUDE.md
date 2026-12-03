# CLAUDE.md: gestao-comercio

App de gestão para pequeno comércio (vendas, crediário, estoque, caixa, fornecedores e metas), instalável no
celular como PWA. **Laravel 13 + PHP 8.4 + MySQL 5.7**, para hospedagem compartilhada com cPanel (sem Node e sem
SSH em produção). Demonstração de portfólio com a marca fictícia **Ateliê Lume**, a mesma da
[`vitrine-loja`](https://github.com/PabloHoDev/vitrine-loja): nomes, contatos, valores, taxas e premissas são inventados.

Onde estamos, etapas e decisões: `docs/ROADMAP.md`. **Leia antes de começar.**

Responda sempre em português do Brasil.

## Comandos

```bash
php artisan serve                     # http://127.0.0.1:8000
npm run dev                           # CSS/JS ao vivo  ·  npm run build (produção)
vendor/bin/pest                       # testes (banco de testes próprio)
vendor/bin/pint                       # formatação  ·  --test só confere (como na CI)
php artisan migrate --database=migra  # migrations
```

Rodar `vendor/bin/pint --test`, `npm run build` e `vendor/bin/pest` antes de dar uma etapa por pronta.

## Como o código é organizado

- `app/Services/Loja/`: regras de negócio (preços, vendas, recebimentos, estoque, caixa, metas), em centavos, cada
  uma com teste. Controller valida e chama o serviço; view só exibe.
- `config/loja.php`: dados da loja (nome e artigo, descritor, prefixo das referências, pasta das fotos do site).
  **Trocar de loja é editar este arquivo, os tokens em `resources/css/app.css`, o componente `x-monograma` e os
  ícones em `public/`.**
- `database/migrations/`: tabelas, triggers (validação, autoria, auditoria, anti-DELETE) e dados iniciais de exemplo.
- `resources/views/`: telas em Blade; `resources/js/app.js`: componentes Alpine (versão CSP).
- `tests/Support/`: pessoas, dados e guardas do banco para os testes; `tests/Fixtures/`: arquivos fictícios.

## Banco de dados (MySQL 5.7)

- Migrations rodam com o usuário `migra`; o app usa outro usuário, sem DROP nem ALTER.
- Triggers só por migration (o DEFINER fica preso ao usuário que criou).
- `utf8mb4_unicode_ci`, InnoDB, datas em **UTC** (`DATETIME`); IDs públicos UUID em `CHAR(36)`.
- **Nada é apagado**: DELETE bloqueado por trigger nas tabelas de negócio; corrigir = estornar ou cancelar com
  motivo, com auditoria.
- Dinheiro em `DECIMAL(12,2)`, percentual em `DECIMAL(6,4)`. Cálculos em serviços PHP testados (sem CTE nem
  funções de janela no 5.7).

## Testes

- Teste que grava dados usa `uses(\Tests\Support\BancoDeTestes::class)` (migrations pelo `migra`, testes pelo
  usuário do app), nunca `RefreshDatabase` direto.
- Guardas automáticas em `tests/Feature/GuardasDoBancoTest.php` (InnoDB, utf8mb4, chave primária, sem TIMESTAMP,
  anti-DELETE). Tabela técnica nova do framework → `GuardasDoBanco::TABELAS_TECNICAS`.
- Teste que depende de data usa `travelTo` (nada de "hoje" implícito).

## Segurança

- Login: Google (Socialite, só e-mails cadastrados e ativos) + e-mail e senha. Sem cadastro aberto: pessoas são
  criadas pelo comando `loja:criar-usuario`. Papéis: `dono` e `admin` (Configurações só para `admin`).
- CSP rígida (`app/Http/Middleware/CabecalhosDeSeguranca.php`): nada de site externo; Alpine na versão CSP
  (`Alpine.data()` no JS, sem expressões complexas inline). Recurso externo novo exige ajuste na CSP.
- Blade sempre escapando: `{!! !!}` com dado de usuário é proibido. Campos protegidos (papel, ativo) nunca vêm de
  formulário.
- LGPD: dado de cliente só no banco; nunca em log, auditoria detalhada ou Git.

## Regras de conteúdo

- **Nada de dado real de loja, cliente ou fornecedor**: nomes, telefones, e-mails, CNPJs, valores, taxas, premissas
  e fotos são fictícios. CNPJ de teste é inventado com dígitos válidos; telefone de exemplo usa `(11) 9 9999-9999`.
- Textos da interface em português do Brasil, tema claro. Nada na tela fala de "planilha".

## Regras de trabalho

- Uma etapa por branch (`etapa/<nome>`, `ajuste/<nome>`, `correcao/<nome>`), com PR e CI verde.
  **O merge é sempre do Pablo.**
- Combinar antes de commitar e de fazer push.
- Cada etapa fecha com relatório (✅ concluído · ⏳ pendente · 🚧 decisões · ⚠️ riscos · ➡️ próximos passos) e
  `docs/ROADMAP.md` atualizado.
- Biblioteca nova, mudança de regra de negócio ou de estrutura só com o "ok" do Pablo.
- Deploy, banco remoto, domínio e tudo o que vai para o ar só com autorização explícita.
