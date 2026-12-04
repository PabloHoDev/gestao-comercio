# 0001. Registrar as decisões de arquitetura em ADRs

- Status: aceito
- Data: 04/12/2026

## Contexto

As decisões que moldam o app (como o banco se protege, como o deploy funciona, onde ficam as regras) estavam
espalhadas entre o README, o roadmap e comentários no código. Quem chega ao repositório vê o resultado, mas não o
motivo, e uma decisão sem motivo registrado tende a ser desfeita por engano.

## Decisão

Cada decisão grande ganha um arquivo em `docs/adr/NNNN-titulo.md`, no formato de Michael Nygard: contexto,
decisão e consequências. ADR aceito não é reescrito; uma mudança de rumo vira um ADR novo que substitui o antigo.

## Consequências

- O motivo de cada escolha fica junto do código e entra na revisão do PR como qualquer outro arquivo.
- Os ADRs 0002 a 0007 registram decisões tomadas na base do projeto (G1), antes deste registro.
- Custa alguns minutos por decisão; decisão pequena e reversível continua só no PR.
