# 0004. Dinheiro em `DECIMAL(12,2)` no banco e em centavos no PHP

- Status: aceito
- Data: 04/12/2026 (decisão da G1)

## Contexto

O app divide vendas em parcelas, desconta taxas da maquininha por faixa e acrescenta juros no cartão. Com
`float`, 0,1 + 0,2 não dá 0,3: a soma das parcelas pode não fechar com o valor da venda, e a diferença de um
centavo vira uma cliente cobrada a mais.

## Decisão

- No banco: dinheiro em `DECIMAL(12,2)` e percentuais em `DECIMAL(6,4)` (0,1690 para 16,90%).
- No PHP: todo cálculo em centavos inteiros (`Dinheiro::centavos`), voltando para decimal só ao gravar
  (`Dinheiro::decimal`) e para texto só na tela (`Dinheiro::reais`).
- Arredondamento num lugar só por regra: a última parcela absorve a sobra da divisão, para a soma fechar com o
  valor da venda.

## Consequências

- A soma das partes sempre fecha com o todo; a conferência dos registros (`loja:conferir`) confirma isso em
  parcelas × venda e peças × nota.
- Cada regra de dinheiro (parcelas, taxa da maquininha, preço sugerido, acréscimo do cartão) tem teste próprio.
- Exige disciplina: valor que vem do banco como string precisa passar por `Dinheiro::centavos` antes de qualquer
  conta.
