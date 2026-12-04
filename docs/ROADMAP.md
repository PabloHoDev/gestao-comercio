# Roadmap: gestao-comercio

Atualizado em 04/12/2026.

## Onde estamos

G1, A1 e as correções da auditoria de segurança concluídas. Agora as **melhorias pedidas pela loja** (E1 a E5),
feitas aqui primeiro, com dados fictícios, e depois portadas para o app da loja real. Etapa **E1 · Conferência dos
registros** (PR #6), **E2 · Peça avulsa** (PR #7), **E3 · Troca com o fornecedor** (PR #9) e **E4 · Troca com a cliente**
(PR #10) e **E5 · Importar nota pelo XML** (PR #11) concluídas, e a **G2 · Dados de demonstração** (PR #14). Agora a
**G3 · Modo demonstração**.

## Etapas

Cada etapa é uma branch `etapa/…`, com PR, CI verde e merge feito pelo dono do repositório.

| # | Etapa | Status |
|---|---|---|
| G1 | Base limpa: código sem dados reais, marca fictícia, papéis genéricos, dados iniciais de exemplo, CI e licença | ✅ |
| A1 | Abertura pública: varredura, histórico novo, README "em construção", CONTRIBUTING, SECURITY, templates, Gitleaks e actions por SHA | ✅ |
| E1 | Conferência dos registros: `loja:conferir` (toda madrugada), tela em Configurações e revisão fluxo a fluxo | ✅ |
| E2 | Peça avulsa: entrada de peça sem nota fiscal (nota interna AV-001…), com o mesmo cálculo de estoque e custo | ✅ |
| E3 | Troca com o fornecedor: a peça de uma nota volta ao fornecedor e outra entra no lugar dela, ligada à mesma nota | ✅ |
| E4 | Troca com a cliente: a peça devolvida volta ao estoque, a nova sai, e a diferença de preço é acertada na hora no caixa | ✅ |
| E5 | Importar nota fiscal pelo XML da NF-e, com conferência antes de lançar | ✅ |
| G2 | Dados de demonstração: seeders (clientes, peças, 6 meses de vendas, crediário com atraso, caixa, metas, campanha) e `demo:recriar` | ✅ |
| G3 | Modo demonstração: "Entrar na demonstração", faixa de dados fictícios, limites, cron noturno | 🔄 em andamento |
| G4 | Qualidade: testes de ponta a ponta (nova venda, dar baixa), acessibilidade, 360 px, prints | ⏳ |
| G5 | Documentação (README com prints, regras de negócio, modelo de dados, ADRs, deploy) e nova varredura antes da v1.0.0. Os ADRs 0001 a 0007 já estão em [`docs/adr/`](adr/README.md) | ⏳ |
| G6 | Demonstração no ar (subdomínio, banco, cron) ⚠️ ação em produção | ⏳ |
| G7 | Integração com a [`vitrine-loja`](https://github.com/PabloHoDev/vitrine-loja): catálogo público em JSON (sem custo nem margem) lido no build da vitrine | ⏳ |

### G1 · Base limpa

- [x] Código copiado só dos arquivos versionados, com histórico começando do zero
- [x] Ficaram de fora: site e protótipo, apresentação, scripts da planilha, importação da planilha (comando e
      testes), fotos reais das peças, logo e monograma reais e a pasta `docs/` da origem
- [x] Marca fictícia **Ateliê Lume** em `config/loja.php` (nome, artigo, descritor, prefixo `LU-`, pasta das fotos
      do site); `APP_NAME`, manifesto do PWA e títulos das páginas
- [x] Tokens de cor com nomes semânticos (`primaria`, `detalhe`, `foco`…) e paleta da vitrine, conferida em
      contraste AA; fontes Fraunces e Manrope servidas pelo próprio app
- [x] Monograma vetorial inline (`x-monograma`), ícones do PWA e favicon gerados a partir dele
- [x] Papéis genéricos `dono` e `admin` (também em "nota paga por"); comandos `loja:criar-usuario` e
      `loja:nova-senha-temporaria`; bancos e usuários `gestao`, `gestao_app`, `gestao_migra`
- [x] Dados iniciais trocados por exemplos: premissas de preço, maquininha (`Maquininha Exemplo`, taxas
      inventadas), categorias; sem campanha nem fornecedor semeados (a campanha de exemplo entra na G2)
- [x] Textos sem a loja de origem: fuso de Brasília, telefones `(11)`, cidade de exemplo, mensagens do WhatsApp com
      o nome da configuração, nenhuma menção a quem administra a loja real
- [x] Testes: CNPJs fictícios (dígitos válidos), foto fictícia em `tests/Fixtures/`, expectativas recalculadas pelas
      premissas novas; teste da previsão com data fixa (falhava a partir de dezembro de 2026)
- [x] Suíte verde localmente (214 testes, 1 pulado de propósito), Pint e build
- [x] Licença MIT, `CLAUDE.md` e este roadmap

### A1 · Abertura pública

- [x] Varredura do histórico inteiro (todas as branches): Gitleaks e busca pelos identificadores da loja de origem
      (nome, contatos, documentos, cidade, campanha, maquininha, prefixo). Código limpo; o vazamento estava só no
      plano interno, presente em todos os commits e no PR da G1
- [x] Plano interno fora do repositório; repositório recriado com histórico novo (o anterior fica privado, como
      arquivo)
- [x] `README.md` final com selo "em construção", sem marcadores nem links para documentos que ainda não existem
- [x] `CONTRIBUTING.md`, `SECURITY.md`, template de PR e de issue
- [x] CI: job do Gitleaks e actions fixadas por SHA

### Correções da auditoria de segurança (03/12/2026)

Sem achado crítico ou alto. Corrigidos os médios e baixos:

- [x] Cookie de sessão só por HTTPS em produção (padrão `true` com `APP_ENV=production`)
- [x] Deploy para se o `.env` do servidor não tiver `APP_ENV=production` e `APP_DEBUG=false`
- [x] GitHub: varredura de segredos, push protection e Dependabot ligados
- [x] Sem as rotas `/storage/{path}` (disco `local` com `serve => false`)
- [x] Foto: até 6.000 px de lado e 24 megapixels (memória do GD ao regravar)
- [x] WhatsApp da nova venda no formato da ficha, ou recusado
- [x] Travas contra corrida na baixa (venda) e no cancelamento de nota (peças)
- [x] Busca de vendas com `%` e `_` como letras
- [ ] Mantido de propósito: o `.htaccess` aceita `X-Forwarded-Proto` (proxy da hospedagem; sem ele, laço de redirecionamento)
- [ ] A conferir no cPanel (G6): raiz do subdomínio em `public/` e `.env` de produção

### E1 · Conferência dos registros

- [x] `App\Services\Loja\Conferencia`: 12 verificações só de leitura, com gravidade (erro ou atenção) e link para
      corrigir; o detalhe leva só códigos (V001, nota, peça), nunca nome de cliente
  - erro: parcelas × valor da venda, peças × valor bruto, venda sem peça ou parcela, recebido a mais, venda apagada
    com algo ativo, taxa da maquininha de pagamento apagado, estoque negativo, nota × saída no caixa, auditoria de
    criação faltando
  - atenção: pagamento sem venda, peças × valor da nota, conta com saldo negativo
- [x] Comando `loja:conferir`: falha (código 1) com erro; no log só as contagens. Agendado para 03:30 (Brasília)
- [x] Tela "Conferência dos registros" em Configurações (só admin)
- [x] Revisão fluxo a fluxo: cruzadas as 27 rotas que gravam com os testes. Cinco ações só eram testadas pelo
      serviço (pagar e apagar lançamento, lançar e apagar ajuste, apagar pagamento); agora o dia da loja inteiro é
      testado pela tela, conferindo gravação, autor (`criado_por`), auditoria e a conferência no fim
- [x] Testes: o cenário completo não gera alarme falso; cada verificação pega o defeito dela
- [ ] No servidor (G6 e app da loja real): cron do cPanel com `php artisan schedule:run` a cada minuto

### E2 · Peça avulsa

- [x] Migration `add_avulsa_to_notas_fiscais`: coluna `avulsa` e triggers refeitos. O banco exige número `AV-` +
      algarismos na avulsa, recusa `AV-` em nota fiscal, não repete número de avulsa (nem de cancelada), não deixa a nota
      trocar de tipo nem a avulsa trocar de número; a auditoria de criação diz se é avulsa
- [x] `Notas::lancarAvulsa`: numeração AV-001… para a loja inteira (travada na transação), fornecedor opcional
      ("Compra avulsa"), valor = soma das peças; estoque, custo, caixa e "Apagar" iguais aos da nota fiscal
- [x] Tela "Peça avulsa" (mesmo formulário da nota, sem número nem valor) e botão em Notas e ajustes; listas mostram
      "Peça avulsa AV-001" e, no fornecedor, "Avulsa AV-001"
- [x] Testes em `tests/Feature/Loja/PecaAvulsaTest.php` (serviço, triggers e tela, 7 testes)
- [x] Suíte completa verde localmente: 246 testes e 1 pulado de propósito (53 s), Pint e build
- [x] PR #7 com CI verde, mergeado em 04/12/2026 (antes, o PR #8 atualizou o Laravel para a 13.45: alerta CVE-2026-142610
      barrava a auditoria da CI)

### E3 · Troca com o fornecedor

- [x] Migration `create_trocas_fornecedor`: nota, peça que voltou (precisa estar na nota), peça que entrou,
      quantidade, custo e data. Triggers: validação, autor, auditoria (lançada/desfeita), anti-DELETE, troca imutável
      (desfazer = estornar com motivo) e `notas_fiscais_bu_troca`, que não deixa apagar nota com troca ativa
- [x] Estoque conta a troca (sai a que voltou, entra a nova); custo e "parada" consideram a data da troca
- [x] `Notas::trocar`: só peça da nota, no máximo o que veio nela menos o já trocado e o que ainda está no estoque;
      peça nova cadastrada na hora; custo = custo líquido da que voltou; caixa não muda
- [x] `Notas::desfazerTroca`: só com a peça nova ainda no estoque; a devolvida volta
- [x] Conferência cobra a auditoria de criação das trocas
- [x] Tela: em Notas e ajustes, "Trocar peça com o fornecedor" em cada nota, a lista das trocas e "Desfazer troca"
- [x] Testes em `tests/Feature/Loja/TrocaFornecedorTest.php` (serviço, cascata, triggers e tela)
- [x] PR #9 com CI verde, mergeado em 04/12/2026

### E4 · Troca com a cliente

- [x] Migration `create_trocas_cliente`: venda, linha da venda, peça devolvida (a da linha), peça nova, quantidade,
      preços, tabela (Pix/cartão) e diferença; `lancamentos_caixa.troca_cliente_id`; categorias "Troca com cliente:
      diferença recebida" (entrada) e "diferença devolvida" (saída). Triggers: devolvida precisa ser da venda,
      diferença = quantidade × (nova − devolvida), troca imutável (desfazer = estornar), autor, auditoria, anti-DELETE e
      `vendas_bu_troca`, que não deixa apagar venda com troca ativa
- [x] `Vendas::trocar`: devolvida vale o que a cliente pagou na linha; nova vale o preço do dia pela regra, na mesma
      tabela da linha (com campanha); diferença positiva entra no caixa, negativa sai, zero não mexe; a venda não muda
- [x] `Vendas::desfazerTroca`: só com a peça devolvida no estoque; a diferença é estornada junto. A diferença não sai
      sozinha pelo caixa ("desfaça a troca na venda")
- [x] Estoque conta a troca (devolvida volta, nova sai); "peça parada" considera a data da troca
- [x] Conferência: nova verificação "Diferença da troca com a cliente no caixa" e auditoria de criação das trocas
- [x] Tela da venda: "Trocar esta peça" em cada peça (código com lista das peças disponíveis) e "Trocas com a cliente"
      com "Desfazer troca"
- [x] Testes em `tests/Feature/Loja/TrocaClienteTest.php` (diferença +, − e zero, cartão, recusas, cascata, triggers e tela)
- [x] PR #10 com CI verde, mergeado em 04/12/2026

### E5 · Importar nota pelo XML da NF-e

- [x] `NotaXml::ler`: lê número, emissão, emitente (nome e CNPJ), valor (vNF) e as peças (cProd, xProd, quantidade
      inteira, vUnCom e vDesc) com DOM do PHP, sem biblioteca nova; recusa DOCTYPE (entidades externas) e não acessa a
      rede; avisa fornecedor novo, arredondamento do preço unitário e diferença entre o valor da nota e as peças (frete)
- [x] Valores do XML lidos com ponto decimal e até 10 casas (`NotaXml::centavos`), sem confundir com milhar
- [x] Tela "Importar nota (XML)": envia o arquivo (até 1 MB), e a nota abre preenchida no formulário de sempre para
      conferir os códigos (cProd, editável) e escolher o tipo das peças novas. Nada é gravado só por ler; o XML não é
      guardado
- [x] Fornecedor pelo CNPJ: achado pelo CNPJ (mesmo com outro nome), senão pelo nome (e passa a ter o CNPJ), senão
      cadastrado com nome e CNPJ ao lançar
- [x] Testes em `tests/Feature/Loja/NotaXmlTest.php` com uma NF-e fictícia (`tests/Fixtures/nfe-exemplo.xml`)
- [x] Telas da E2 à E5 abertas no navegador em 360 px (celular) e 1280 px (computador): nenhuma estoura a largura e não há
      erro no console (04/12/2026)
- [x] PR da E5 e CI verde (PR #11)

### G2 · Dados de demonstração

Decisões (04/12/2026): listas fixas, sem Faker (a demonstração é sempre a mesma); as 58 peças da `vitrine-loja`
(LU-001 a LU-058, mesmo nome e preço do Pix), para as duas contarem a mesma história; trava `LOJA_DEMO=true` no
`.env`; com `APP_ENV=production` o comando ainda pede `--force`.

- [x] `App\Services\Demo\Catalogo`: as 58 peças da vitrine, com o tipo da gestão
- [x] `App\Services\Demo\DadosDeDemonstracao`: seis meses até hoje, gravados pelos mesmos serviços das telas (os
      triggers validam e auditam). Sorteio com semente: o mesmo "hoje" gera os mesmos dados
  - 3 fornecedores fictícios (CNPJ inventado com dígitos válidos); 1ª nota paga pelo dono, peças novas nos meses
    seguintes e reposição do que acabou
  - 24 clientes de nomes comuns, WhatsApp sempre `(11) 9 9999-9999`; vendas crescendo mês a mês, em todas as formas
  - repasses da maquininha com a taxa da faixa; crediário pago perto do vencimento, e três clientes com parcelas
    atrasadas
  - campanha passada "Queima de estoque" e "Semana Lume" vigente; meta do mês; uma perda (a LU-058, indisponível
    como no site), um brinde e uma venda apagada com motivo
  - caixa: aporte inicial, despesas do mês, saque da maquininha para a conta da loja, retirada do dono e contas a pagar
- [x] Comando `demo:recriar`: `migrate:fresh` pelo usuário `migra` e a loja de demonstração; as pessoas são apagadas
      junto (criar de novo com `loja:criar-usuario`; a entrada da demonstração é da G3)
- [x] Testes em `tests/Feature/Demo/`: a conferência dos registros fecha sem erro em três datas (meio do mês, dia 1,
      fim de fevereiro); a história esperada (campanha, meta, atraso, perda, venda apagada); só contatos de exemplo;
      as duas travas do comando
- [x] PR da G2 e CI verde (PR #14)

### G3 · Modo demonstração

Decisões (04/12/2026), tudo só com `LOJA_DEMO=true`:

- Entrada por um botão "Entrar na demonstração" na tela de login, numa pessoa fictícia única criada pelo
  `demo:recriar` (`demonstracao@example.com`, senha sorteada que ninguém usa). Todos os visitantes veem os mesmos dados.
- Papel `admin`, para Configurações e a Conferência dos registros aparecerem na demonstração.
- O visitante usa o app inteiro, com limites: não troca a senha, não envia foto (ocupa disco) e não muda premissas
  nem taxas; até 20 gravações por minuto por IP (o servidor é compartilhado).
- Os dados voltam ao original toda madrugada, às 04:00 (Brasília), depois da conferência das 03:30.

- [x] `App\Support\Demo` (a chave, a pessoa, as rotas bloqueadas e o limite) e o middleware `ModoDemonstracao`
- [x] Botão na tela de login (`POST /entrar/demonstracao`, 10 por minuto) e a ação de auditoria `LOGIN_DEMO`
- [x] Faixa "Demonstração com dados fictícios" no topo de todas as telas; "Trocar a senha" some do menu
- [x] `demo:recriar --force` agendado às 04:00; a pessoa da demonstração é recriada junto com os dados
- [x] Testes em `tests/Feature/Demo/ModoDemonstracaoTest.php`: desligado não muda nada; entrada, bloqueios, limite e
      agendamento
- [ ] PR da G3 e CI verde
- [ ] No servidor (G6): `LOJA_DEMO=true` no `.env` da demonstração e o cron do cPanel com `schedule:run`

### Sugestões de melhoria (a decidir)

1. Backup automático do banco (cron noturno, cópia fora do servidor). O mais importante para a loja real.
2. Contagem do estoque pelo celular: confere a peça física contra o sistema e gera os ajustes.
3. Lista "cobrar hoje", com as mensagens do WhatsApp prontas, em ordem de atraso.
4. Fechamento do mês para o contador: vendido, recebido, lucro, despesas e estoque.
5. Reposição: tipos e peças que mais vendem com pouco saldo.
6. Vitrine ligada à gestão (G7).
7. Aviso da conferência: hoje, quando o `loja:conferir` da madrugada acha erro, só fica no log, que ninguém abre.
   Guardar o resultado da última rodada (data e contagens, sem detalhe) e mostrar um aviso no painel para o admin.
8. Tela de conferência com "última rodada em DD/MM às HH:MM", para não precisar rodar a conferência a cada visita.

## Determinado

| Decisão | Data |
|---|---|
| Marca fictícia **Ateliê Lume**, a mesma da vitrine; prefixo de referência `LU-` | 30/11/2026 |
| Papéis `dono` e `admin` | 01/12/2026 |
| Premissas, taxas e categorias iniciais são exemplos; a loja ajusta em Configurações | 01/12/2026 |
| Fuso de exibição `America/Sao_Paulo` (UTC−3, como a origem); banco continua em UTC | 01/12/2026 |
| Fontes Fraunces e Manrope (`@fontsource`), no lugar das da marca de origem | 01/12/2026 |
| Licença MIT | 30/11/2026 |
| Repositório público desde já, como projeto em construção, depois da varredura da A1 | 03/12/2026 |
| Histórico recriado do zero: o plano interno estava em todos os commits e no PR da G1 | 03/12/2026 |
| README mantém "roda em produção numa loja real", sem nome da loja (com o ok da dona) | 03/12/2026 |
| Melhorias da loja feitas aqui primeiro e depois portadas para o app real | 03/12/2026 |
| Troca com a cliente: diferença acertada na hora (entra ou sai do caixa); a venda original não muda | 03/12/2026 |
| Troca com o fornecedor: a peça sai do estoque e outra entra no lugar, ligada à mesma nota, sem mexer no caixa | 03/12/2026 |
| Importar nota: pelo XML da NF-e (sem biblioteca nova); PDF só se algum fornecedor não mandar XML | 03/12/2026 |
| Conferência: só admin vê a tela; o detalhe nunca leva nome de cliente | 03/12/2026 |
| Importar nota pelo XML: código da peça = cProd (editável na conferência), fornecedor pelo CNPJ e XML não guardado | 04/12/2026 |
| Troca com a cliente: tabela `trocas_cliente` e a diferença como lançamento do caixa ligado à troca, em 2 categorias novas; peça nova pelo preço do dia (regra, mesma tabela Pix/cartão da venda); trava em cascata (venda com troca ativa não é apagada; desfazer só com a devolvida no estoque) | 04/12/2026 |
| Troca com o fornecedor: tabela própria `trocas_fornecedor` (a nota não muda), a peça nova herda o custo líquido da que voltou, e trava em cascata (nota com troca ativa não é apagada; desfazer só com a peça nova no estoque) | 04/12/2026 |
| Peça avulsa: coluna `avulsa` em `notas_fiscais` (validada no banco), fornecedor opcional ("Compra avulsa") e numeração AV-001 única para a loja, sem reaproveitar número de avulsa cancelada | 03/12/2026 |

## A determinar

- **Diferença da troca com a cliente no cartão.** Hoje a diferença só é acertada em Pix ou dinheiro, porque no cartão
  entraria a taxa da maquininha. Recomendação: manter assim até a loja pedir; se pedir, lançar como recebimento da
  maquininha com a taxa, como na venda.
- **Lucro da venda depois da troca.** O lucro do mês usa as peças da venda original; a troca muda a peça e o caixa,
  mas não o cálculo do lucro. Recomendação: tratar junto com o fechamento do mês (sugestão 4), se a loja usar muito
  a troca.

- **Juntar as migrations numa base limpa.** Hoje são 9 arquivos, na ordem em que o app cresceu. Como nenhuma foi
  aplicada fora daqui, dá para juntar. Recomendação: juntar na G5, junto com o modelo de dados, para o diagrama e as
  migrations contarem a mesma história; até lá, manter como está (a suíte cobre tudo).
- **Várias maquininhas cadastráveis.** Hoje a tabela de taxas é de uma maquininha por vez. Permitir várias muda
  regra de negócio (precisa de ok). Recomendação: deixar para depois da G3; não é necessário para a demonstração.
- **Endereço da demonstração (G6).** O `.cpanel.yml` aponta para `demo-gestao.crowstack.com.br`, a confirmar.
- **Biblioteca de testes de ponta a ponta (G4).** Recomendação: o plugin de navegador do Pest. Biblioteca nova:
  precisa de ok.

## Riscos

- **As versões vão se distanciar.** Correções no app de origem não chegam sozinhas aqui. Regra: esta versão é uma
  "foto"; melhorias passam à mão, só quando valerem para o portfólio, sempre sem dados reais.
- **Comentários com datas.** Os comentários guardam datas de decisões (outubro e novembro de 2026), anteriores ao
  repositório. Não são dados da loja; a G5 revisa o texto.
- **Repositório público em construção.** Todo PR passa pelo Gitleaks e pela regra de conteúdo (nada de dado real).
  Uma nova varredura completa fecha a G5.
- **Servidor compartilhado (G6).** A demo divide a hospedagem com outros apps; o limite de requisições da G3
  protege todos.

## Registro de atualizações

| Data | O que mudou | Próximo passo |
|---|---|---|
| 03/12/2026 | E1 concluída e mergeada (PR #6, CI verde: 239 testes, 1 pulado). Sugestões 7 e 8 | E2 · Peça avulsa |
| 03/12/2026 | E2 pronta para PR: decisões da peça avulsa, migration, serviço, tela e testes; suíte verde | PR da E2 |
| 04/12/2026 | E2 mergeada (PR #7); Laravel 13.45 (PR #8). E3 iniciada: decisões, tabela, serviço, tela e testes | PR da E3 |
| 04/12/2026 | E3 mergeada (PR #9). E4 iniciada: decisões, tabela, caixa, serviço, conferência, tela e testes | PR da E4 |
| 04/12/2026 | E4 mergeada (PR #10). E5 iniciada: leitura do XML, tela de importação, fornecedor pelo CNPJ, testes e telas conferidas no celular e no computador | PR da E5; depois, G2 |
| 04/12/2026 | E5 mergeada (PR #11). Auditoria de segurança e profissionalismo: meta de mês passado (PR #12) e ADRs (PR #13). G2 iniciada: catálogo, semeador, `demo:recriar` e testes | PR da G2 |
| 04/12/2026 | PRs #12, #13 e #14 mergeados (G2 concluída). G3 iniciada: decisões, entrada pelo botão, faixa, bloqueios, limite, agendamento e testes | PR da G3 |
