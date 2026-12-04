# 0003. Dois usuários de banco: um para a estrutura, outro para o app

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

Na hospedagem compartilhada o app fala com o MySQL o tempo todo. Se ele usar um usuário com todos os
privilégios, uma falha no código (injeção de SQL, um comando errado) pode derrubar tabelas ou desligar os
triggers que protegem o histórico (ADR 0002).

## Decisão

- `gestao_migra`: todos os privilégios no banco. Usado só pelas migrations, na conexão `migra`
  (`php artisan migrate --database=migra`), no deploy e na máquina de quem desenvolve.
- `gestao_app`: só `SELECT, INSERT, UPDATE, DELETE, EXECUTE`. É a conexão padrão do app. Sem `DROP`, `ALTER`,
  `CREATE` nem `TRIGGER`.
- Os testes seguem o mesmo modelo: `Tests\Support\BancoDeTestes` roda as migrations pelo `migra` e os testes
  pelo usuário do app, para que um teste nunca passe por ter privilégio que a produção não tem.

## Consequências

- Uma falha no app não muda a estrutura nem desliga a auditoria.
- O `DELETE` continua concedido ao app, mas é recusado pelos triggers; o privilégio existe porque tabelas técnicas
  do framework (sessões, cache) precisam dele.
- São duas senhas a guardar no `.env` e dois usuários a criar em cada ambiente (README, "Rodar na sua máquina").
- A conferir em cada servidor: `SHOW GRANTS FOR 'gestao_app'@'localhost';` não deve listar privilégio de estrutura.
