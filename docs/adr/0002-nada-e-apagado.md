# 0002. Nada é apagado: anti-DELETE e auditoria pelo banco

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

O app guarda vendas, parcelas do crediário, recebimentos e o caixa de uma loja. Uma venda apagada por engano
some com o que a cliente deve; um recebimento apagado muda o saldo sem deixar rastro. Num negócio pequeno não há
backup diário conferido nem um contador revisando lançamentos: o histórico precisa se proteger sozinho.

## Decisão

- Um trigger `BEFORE DELETE` em cada tabela de negócio recusa o `DELETE` com `SIGNAL SQLSTATE '45000'` e uma
  mensagem em português. Usuários e a própria auditoria também não são apagados (a pessoa é desativada).
- "Apagar" passa a ser estornar ou cancelar com motivo obrigatório (`estornado_em`, `cancelada_em`, motivo), e o
  que dependia do registro é estornado junto, numa transação.
- A auditoria (`audit_logs`, `audit_actions`) é gravada por triggers de inserção e alteração, com o autor vindo
  da sessão (`RegistraAutor`). Não depende de o código PHP lembrar de auditar.
- Os triggers só são criados por migration, porque o `DEFINER` fica preso ao usuário que os criou (ver ADR 0003).
- A recusa do banco chega ao app como `Recusa` e aparece na tela como mensagem, não como erro 500.

## Consequências

- Mesmo um bug no PHP ou um comando digitado no console não apaga histórico.
- Toda consulta precisa filtrar o que foi estornado ou cancelado (`whereNull('estornado_em')`), e a conferência
  dos registros (`loja:conferir`) verifica se nada ativo ficou ligado a algo cancelado.
- Tabela nova de negócio precisa do trigger. A guarda automática `tests/Feature/GuardasDoBancoTest.php` reprova a
  suíte se faltar; tabela técnica do framework entra em `GuardasDoBanco::TABELAS_TECNICAS`.
- Dado de cliente nunca vai para o detalhe da auditoria (LGPD): ela registra códigos e valores, não nomes.
