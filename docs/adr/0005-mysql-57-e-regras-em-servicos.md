# 0005. MySQL 5.7 e regras de negócio em serviços PHP testados

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

A hospedagem compartilhada escolhida (cPanel, barata, sem SSH) oferece MySQL 5.7. Ele não tem CTE nem funções de
janela, que deixariam relatórios como saldo acumulado ou atraso por cliente em uma consulta só.

## Decisão

- O banco guarda e protege os dados (tipos, chaves, triggers de validação e auditoria). As contas ficam em
  serviços PHP em `app/Services/Loja/`, um por assunto (preços, vendas, recebimentos, estoque, caixa, metas).
- Controller valida a entrada e chama o serviço; a view só exibe.
- A CI roda a suíte num MySQL 5.7.44 configurado igual ao servidor (`sql_mode`, charset, formato de linha), não
  num SQLite nem num MySQL 8.

## Consequências

- Regra de negócio é PHP comum, fácil de testar com Pest e de ler na revisão.
- Alguns relatórios leem mais linhas e agregam em PHP; para o volume de uma loja pequena isso não pesa.
- Migrar para MySQL 8 depois não quebra nada; só abre espaço para simplificar consultas.
- Teste que depende de data usa `travelTo`, porque "hoje" muda o resultado de atraso, metas e previsões.
