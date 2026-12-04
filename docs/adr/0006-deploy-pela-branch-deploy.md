# 0006. Deploy sem SSH: a CI monta a branch `deploy` e o cPanel puxa

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

A hospedagem não tem SSH nem Node. Não dá para rodar `composer install` ou `npm run build` no servidor, e copiar
arquivos à mão por FTP não deixa rastro do que está no ar.

## Decisão

- Depois de um merge na `main` com a CI verde, um job da CI monta o pacote de produção (dependências sem pacotes
  de desenvolvimento e CSS/JS compilado) e grava na branch `deploy`. É o único job com `contents: write`.
- O cPanel (Git Version Control) faz checkout da branch `deploy` e roda as tarefas do `.cpanel.yml`: modo
  manutenção, cópia com `rsync` (sem tocar em `.env`, `storage/` e no certificado), migrations pelo usuário
  `migra`, `optimize` e volta ao ar.
- O deploy para antes de copiar qualquer coisa se o `.env` do servidor não existir ou não estiver com
  `APP_ENV=production` e `APP_DEBUG=false`. Cada deploy fica registrado em `~/deploy-historico.txt`.

## Consequências

- Só vai para o ar o que passou pela revisão e pela CI; o que está no servidor é sempre um commit conhecido.
- Se uma tarefa falhar, o app fica em manutenção (503) até o próximo deploy dar certo, em vez de rodar pela
  metade.
- O `.cpanel.yml` tem regras próprias (tarefas são texto YAML, sem `: ` sem aspas); a CI confere o arquivo.
- Deploy em produção continua sendo uma ação autorizada pelo dono do repositório: o merge é dele.
