# 0007. Um app só, responsivo e instalável (PWA), para computador e celular

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

A loja usa o sistema no computador (lançar notas, conferir o caixa) e no celular (registrar uma venda no balcão,
cobrar uma parcela pelo WhatsApp). Um app nativo mais um site seriam dois códigos, dois conjuntos de testes e
publicação em loja de aplicativos.

## Decisão

- Um app Laravel só, com telas responsivas e instalável como PWA: manifesto e ícones servidos pelo próprio app.
- Sem framework de front pesado: Blade, Tailwind e Alpine.js na versão CSP, compatível com a política de
  segurança rígida (nenhum script de outro site nem JavaScript inline).

## Consequências

- Uma base de código, um deploy e um conjunto de testes para os dois aparelhos.
- Instalar é "adicionar à tela inicial", sem loja de aplicativos.
- Sem recursos que só o nativo oferece (notificação push confiável no iOS, uso offline); para o uso da loja, não
  fazem falta hoje.
- Ainda não há service worker. O `.htaccess` já serve `sw.js` com `Cache-Control: no-cache`, para que, quando ele
  existir, uma versão antiga não fique presa no celular.
