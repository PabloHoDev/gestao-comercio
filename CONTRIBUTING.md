# Como contribuir

Este repositório funciona como numa equipe de software: a `main` está sempre estável, e tudo entra por Pull
Request com CI verde e revisão. Vale para gente e para IA.

## Fluxo

1. Abra (ou escolha) uma issue. Cada PR resolve uma issue: `Closes #N` na descrição.
2. Crie a branch a partir da `main` atualizada, uma por assunto:
   - `etapa/<nome>`: uma etapa do [roadmap](docs/ROADMAP.md)
   - `ajuste/<nome>`: melhoria pequena fora de etapa
   - `correcao/<nome>`: correção de bug
3. Commits em [Conventional Commits](https://www.conventionalcommits.org/pt-br/), em português e no imperativo,
   agrupados por assunto: `feat(vendas): bloqueia venda sem peças`, `fix(caixa): corrige saldo da transferência`.
4. Antes de abrir o PR, rode as checagens locais (abaixo).
5. Abra o PR preenchendo o template. O merge é _Squash and merge_, feito pelo dono do repositório, e a branch é
   apagada depois.

Proibido: commit direto na `main`, force-push na `main`, `--no-verify`.

## Checagens locais

```bash
vendor/bin/pint --test     # formatação
npm run build              # CSS/JS
vendor/bin/pest            # testes (banco de testes próprio)
```

A CI roda o mesmo, mais a auditoria de dependências e o Gitleaks.

## Regras do código

- Regra de negócio fica em `app/Services/Loja/`, em centavos, e tem teste. Bug corrigido ganha um teste que o
  reproduz.
- Mudança de banco só por migration. Nada é apagado: corrigir é estornar ou cancelar com motivo.
- Teste que depende de data usa `travelTo`.
- Biblioteca nova ou mudança de regra de negócio: combine na issue antes.

## Dados

Tudo aqui é fictício (marca Ateliê Lume). **Nunca** versione dado real de loja, cliente ou fornecedor, nem
segredos: `.env` fica fora do Git, e o `.env.example` não tem valores reais.
