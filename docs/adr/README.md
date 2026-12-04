# Registros de decisão de arquitetura (ADRs)

Cada arquivo registra uma decisão grande: o contexto, o que foi decidido e o que isso custa. Um ADR aceito não é
editado depois: se a decisão mudar, um ADR novo substitui o antigo e os dois apontam um para o outro.

| # | Decisão | Status |
|---|---|---|
| [0001](0001-registrar-decisoes-em-adr.md) | Registrar as decisões de arquitetura em ADRs | Aceito |
| [0002](0002-nada-e-apagado.md) | Nada é apagado: anti-DELETE e auditoria pelo banco | Aceito |
| [0003](0003-dois-usuarios-de-banco.md) | Dois usuários de banco: um para a estrutura, outro para o app | Aceito |
| [0004](0004-dinheiro-em-centavos.md) | Dinheiro em `DECIMAL(12,2)` no banco e em centavos no PHP | Aceito |
| [0005](0005-mysql-57-e-regras-em-servicos.md) | MySQL 5.7 e regras de negócio em serviços PHP testados | Aceito |
| [0006](0006-deploy-pela-branch-deploy.md) | Deploy sem SSH: a CI monta a branch `deploy` e o cPanel puxa | Aceito |
| [0007](0007-um-app-pwa.md) | Um app só, responsivo e instalável (PWA), para computador e celular | Aceito |

Modelo: copie um ADR existente, numere em sequência e mantenha as seções **Contexto**, **Decisão** e
**Consequências**.
