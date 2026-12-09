# Relatórios e indicadores gerenciais - Etapa 13

Acesso: `/admin/reports`. Consultas somente leitura, com HTML paginado, CSV e PDF
protegidos pelas mesmas Policies dos módulos integrados. Não há alteração de saldos,
liquidações ou regras operacionais por meio dos relatórios.

## Arquitetura

- `ReportRequest`: autorização e validação de filtros em todos os formatos.
- `ReportAccess`: composição das Policies existentes, sem ampliar privilégios.
- `ReportQueries` e `Support/Reports`: consultas e fórmulas compartilhadas.
- `ReportTable`: colunas, formatação, indicadores, gráficos e chaves de ordenação.
- `ReportRows`: keyset composto, blocos de 500 e limite superior de identidade.
- `ReportSnapshot`: captura consistente em arquivo privado, com transação limitada à leitura.
- `ReportController`: HTML e CSV; `ReportPdfController`: PDFs e extrato de conta.
- `ReportPdf` / `PdfAssembler`: renderização documental em blocos e reunião das páginas.
- `AccountStatement`: extrato integral de uma conta, com autorização individual.

As fórmulas não são reimplementadas em templates ou por formato. HTML, CSV e PDF
utilizam `ReportTable::cell`, as mesmas consultas e os mesmos filtros. Requisições
separadas podem refletir mudanças legítimas entre instantes diferentes; não existe
um documento persistente compartilhado automaticamente entre consultas sucessivas.

## Relatórios e rotas

Seções disponíveis: `overview`, `orders`, `financial`, `accounts`, `receivables`,
`payables`, `stock`, `movements`, `reservations`, `team`, `customers`, `equipment`
e `equipment-history`.

| Rota GET | Finalidade |
| --- | --- |
| `/admin/reports` | Dashboard gerencial |
| `/admin/reports/{section}` | Consulta HTML |
| `/admin/reports/{section}/export` | CSV completo dos filtros |
| `/admin/reports/{section}/pdf` | PDF completo dos filtros |
| `/admin/finance/accounts/{account}/statement` | Extrato PDF a partir da conta administrativa |
| `/financial-accounts/{account}/statement` | Mesmo extrato, com Policy individual, inclusive cliente proprietário autorizado |

Exports usam autenticação, verificação da sessão/conta ativa, autorização no servidor
antes da captura e throttle 20/minuto. Os relatórios administrativos mantêm o middleware
de perfis internos. Não há URL pública de documentos ou gravação em public/storage.

`receivables` e `payables` reutilizam o relatório de contas, impondo o tipo no backend.
Um tipo conflitante enviado pelo navegador é recusado. `equipment-history` complementa
os rankings com OS, cliente histórico, categoria, marca, modelo, série e datas.

## Períodos, filtros e datas

Hoje, 7 dias incluindo hoje, 30 dias, mês atual, mês anterior e personalizado.
Datas estritas Y-m-d, início não posterior ao fim, limites inclusivos e máximo de
3.660 dias de diferença. A faixa efetiva é resolvida uma vez para cada consulta,
e passada como intervalo fixo às consultas seguintes, evitando mudança de mês/dia
entre a geração de indicadores e detalhes. PDF registra datas efetivas em formato brasileiro.

O fuso continua `config('app.timezone')`, atualmente UTC. Não se converte silenciosamente
para Brasília. `.env` e configuração global da máquina não foram alterados.

OS, clientes e equipamentos por atendimento usam abertura por padrão, ou conclusão/entrega
quando selecionadas. Filtros: status atual, prioridade, tipo, cliente histórico e técnico
atual. Gráficos de abertura/conclusão usam a data do próprio evento, com os mesmos filtros
operacionais, sem restringir indevidamente o mês de conclusão ao mês de abertura.

Caixa usa occurred_at; contas usam vencimento. O financeiro também identifica separadamente
os saldos atuais de contas emitidas no período. Esses saldos não são filtrados por forma
de pagamento, pois obrigações pendentes ainda podem não ter uma forma de liquidação.

Posições de estoque, carga técnica e situação dos cadastros são atuais e identificadas
como tal. Período de movimentações usa occurred_at; reservas ainda ativas usam created_at;
atribuições usam started_at; atividades finalizadas usam work_finished_at.

Paginação HTML: 15, 30 ou 50; páginas 1 a 100.000. Ordenação asc/desc permitida, com
identidade única como desempate. Sugestões de cadastros limitadas a 100, incluindo o ID
selecionado; demais IDs autorizados podem ser informados. Técnicos recebem somente
referências de clientes/OS do próprio escopo. Campos incompatíveis são proibidos.

## Fórmulas operacionais e cancelamentos

- OS abertas no período: contagem pela abertura, distribuída pelo status atual.
- Conclusões operacionais: completed_at preenchido e status diferente de cancelled.
- Elegíveis para conclusão: todas as OS filtradas, exceto cancelled.
- Taxa de conclusão: conclusões operacionais / elegíveis x 100; denominador zero retorna 0%.
- Taxa de cancelamento: OS filtradas atualmente canceladas / todas as OS filtradas x 100.
- Tempo até conclusão: média abertura -> completed_at, somente pares válidos e OS não canceladas.
- Tempo de atendimento: média abertura -> recebimento, somente pares válidos.
- Cancelamentos no dashboard: OS distintas com evento transition para cancelled na data selecionada.
- Conclusões e entregas no dashboard: datas próprias do evento, excluindo canceladas.
- Serviços de orçamento concluídos: quantidades de itens service da última versão aprovada das
  OS concluídas, não canceladas, no período. É aproximação comercial, não execução por linha.
- Atividades finalizadas: registros reais de trabalho com fim no período, apresentados separadamente.

Uma OS concluída e depois cancelada permanece no histórico/listagem geral, mas deixa de
compor conclusão operacional, taxa de conclusão, média de conclusão e serviços concluídos.
Não se apaga sua data histórica. Cancelamentos continuam no indicador específico.

## Evidência de responsabilidade técnica

A migration incremental `2026_12_08_000015_record_order_event_assignments.php` acrescenta
completed_assignment_id e delivered_assignment_id, anuláveis, com FKs restritivas.
Não altera migrations anteriores, não reescreve históricos e não faz backfill de responsáveis.

O workflow já bloqueia a OS. Na mesma transação de conclusão/entrega, grava o ID da atribuição
ativa vigente. Transferências também bloqueiam a OS, portanto a referência é determinística
mesmo quando ambas as operações recebem o mesmo timestamp. Trocar o técnico posteriormente
não troca o responsável documentado no evento.

Eventos antigos sem referência usam apenas intervalos source=assignment estritamente anteriores
à data do evento e não encerrados antes dele. Se qualquer limite de atribuição coincidir com
o segundo do evento, a responsabilidade é tratada como não comprovada. Não há desempate inventado.

legacy_reference sozinho não comprova produtividade ou volume atribuído no passado. Um novo
fato de conclusão/entrega capturado explicitamente pelo workflow é evidência adicional do estado
naquele evento, mesmo se a origem antiga da atribuição era legada; não valida retroativamente
outros eventos. OS sem prova permanecem nos relatórios gerais, com classificação própria.
O painel de equipe mostra o total de conclusões sem responsabilidade comprovada.

Carga atual exclui completed, ready_for_delivery, delivered e cancelled, reutilizando
TeamAssignments::CLOSED. Atraso exige previsão anterior a agora. Volume atribuído conta OS
distintas com atribuição comprovada iniciada no período. Tempo técnico é a média por atividade
finalizada do próprio profissional; não é jornada ou medida contratual de produtividade.

## Financeiro e estoque

Recebimentos líquidos = liquidações a receber - estornos a receber.
Pagamentos líquidos = liquidações a pagar - estornos a pagar.
Entradas = recebimentos + estornos de pagamentos; saídas = pagamentos + estornos de recebimentos.
Fluxo líquido = entradas - saídas. Acumulado considera movimentos até o fim do intervalo.
Saldo atual da obrigação = net_cents - settled_cents; contas canceladas são excluídas das obrigações.
Atraso exige saldo positivo, vencimento anterior a hoje e conta não cancelada.

Cancelar uma conta não apaga seus movimentos reais: liquidações/estornos continuam na própria
data efetiva. Não se soma o valor nominal cancelado ao caixa. Orçamento, entrega e estoque não
representam pagamento. Money valida e formata centavos inteiros; não há float monetário.

Disponível = físico - reservado. Mínimo nulo não é zero. Alerta de mínimo usa disponível <= mínimo,
conforme a regra existente. Sem disponível inclui saldo integralmente reservado. Quantidades são
convertidas em SQL para milésimos inteiros, com três casas na apresentação. Não se somam unidades
incompatíveis. Reservas restantes = original - consumido - liberado. Consumo e devolução permanecem
como movimentos distintos, sem duplicação causada por JOINs.

Clientes são agrupados por service_orders.customer_id, inclusive após transferência do equipamento.
Recorrência = pelo menos duas OS no intervalo. Retorno para manutenção exige duas OS de reparo,
manutenção ou garantia; não presume retrabalho. Marca/categoria refletem o cadastro atual.

## Consistência e CSV

HTML executa indicadores/detalhes numa leitura consistente curta. Para exportações, a captura
usa REPEATABLE READ e READ ONLY no MySQL/MariaDB, com consultas consistentes sem bloqueio de
linhas operacionais. Metadados e detalhes pertencem à mesma visão. Um limite superior de identidade
é estabelecido no início; cada bloco avança por comparações lexicográficas das chaves de ordenação
e ID único. Não há OFFSET nos blocos. Agrupamentos usam a mesma estratégia sobre resultados derivados.

Os registros são materializados em NDJSON privado, em blocos de 500. A transação termina antes
de iniciar o download CSV ou a renderização PDF. Inserções e alterações posteriores não mudam o
conjunto capturado; não há transferência da transação para o cliente lento do download.

Limites em config/reports.php: 100.000 linhas CSV; 5.000 linhas por seção PDF; 30 segundos para
captura, verificados entre registros. O limite não interrompe uma consulta SQL já em execução.
Acima do limite, há erro de validação, sem exportação parcial ou truncamento silencioso.
Anexos de conta usam a mesma transação da captura principal, com limite por seção.

CSV: UTF-8 com BOM, separador ;, CRLF e escape padrão de aspas. Contém indicadores/gráficos e
detalhes completos, sem limitar à página HTML. Todas as células neutralizam fórmulas iniciadas
por =, +, -, @, inclusive após espaços/controles/BOM; tabulação/CR/LF iniciais também são protegidos.
Nomes de arquivo usam seções fechadas/IDs reais e timestamp. Não se exportam caminhos privados,
senhas ou dados completos de modelos. Respostas têm cache privado/no-store e nosniff.

Arquivos temporários são privados, sem rotas genéricas de acesso, e removidos ao concluir ou
falhar normalmente. Encerramentos abruptos do processo podem deixar órfãos privados; eventual
limpeza operacional deve conferir os arquivos antes de removê-los. Não há exclusão de dados de negócio.

## Autorizações

| Perfil | Escopo |
| --- | --- |
| admin | Todos os relatórios e extratos autorizados |
| finance | Financeiro e operacionais já permitidos, sem indicadores individuais de equipe |
| attendant | Operacionais/equipe; orçamento da OS; sem caixa/contas globais; extrato apenas de conta vinculada a OS |
| viewer | Leitura conforme Policies existentes, inclusive financeiro/equipe |
| technician | OS atualmente atribuídas e estoque no escopo existente; sem dinheiro ou produtividade de colegas |
| customer | Sem relatórios administrativos; extrato apenas de conta a receber do próprio Customer |

Extrato individual aplica FinancialAccountPolicy::view antes de qualquer geração. Histórico
administrativo/justificativas internas só integram documentos de perfis internos já autorizados;
clientes recebem composição e lançamentos da própria conta, sem esse anexo privado.
Valores de orçamento não são sequer selecionados para técnicos. Ações são protegidas no backend.

## PDFs

Consulte [Geração de PDFs](pdf-reports.md) para dependências, layout, extratos e medições.
Há botões Baixar PDF nas telas de relatórios e Gerar extrato PDF na conta e no painel financeiro
da OS, quando autorizado. O layout Dark SaaS e a navegação horizontal foram preservados.

## Testes e validação

ReportsManagementTest preserva os cenários anteriores de datas, cálculos, perfis, paginação,
CSV, transferências e N+1. O teste de blocos foi atualizado para exigir keyset, sem OFFSET.
ReportDocumentsTest cobre as quatro correções, documentos de todas as seções, matriz de perfis,
estados financeiros, cliente proprietário/terceiro, campos extensos, múltiplos blocos e renderização
sem SQL após captura. Quando REPORT_PDF_TEXT_BINARY aponta para pdftotext, também valida o texto extraído.

Os testes recusam RefreshDatabase fora de SQLite em memória. Ensaios opt-in:

```powershell
php tests/Integration/reports-mysql.php --run-isolated
php tests/Integration/mysql-concurrency.php --run-isolated
php tests/Integration/report-pdf-performance.php --run-memory 5000
```

Os dois primeiros criam/removem apenas schemas exclusivos de auditoria. O ensaio de relatórios
validou duas conexões com inserção/alteração durante captura, 503 OS únicas e nenhuma duplicação.
A concorrência executou 24 disputas / 52 processos, incluindo conclusão versus transferência.
Servidor disponível: MariaDB 10.4.32; repetir na versão exata do MySQL de produção.

## Inventário desta correção

Criados: migration 000015; Support/Reports/AssignmentEvidence; Support/ReportRows, ReportSnapshot,
ReportLabels; Services/Reports/ReportPdf, PdfAssembler, AccountStatement; ReportPdfController;
config/reports.php; views/reports/pdf/document; ReportDocumentsTest; ensaio report-pdf-performance;
esta documentação complementar pdf-reports.md.

Modificados: composer.json/lock; OrderWorkflow; ReportTable, ReportQueries, ReportCsv, ReportAccess,
ReportFilters; OrderReports, TeamReports, FinancialReports, StockReports; ReportRequest;
ReportController; routes/web.php; bootstrap/app.php; views/admin/reports/index e filters;
views/admin/finance/show; components/finance/order-panel; ReportsManagementTest;
os dois ensaios MySQL existentes; README e este documento. Nenhum arquivo funcional removido.
phpunit.xml recebeu limite de memória de 256 MB exclusivamente para a suíte ampliada de PDFs;
isso não altera o limite de memória da aplicação ou o php.ini da máquina.

Não há commit/push, atualização indiscriminada de pacotes, nova funcionalidade operacional
ou início da etapa 14. O relatório final registra os resultados efetivamente obtidos e o estado do banco/Git.

### Resultado final desta execução

Suíte integral: 570 testes aprovados, 3.639 assertions, zero falhas; 117 cenários em
ReportDocumentsTest. O extrator Poppler esteve habilitado para conferir o conteúdo real dos PDFs.
As 13 seções passaram no ensaio MariaDB isolado; duas conexões preservaram 503 registros,
sem duplicação e sem incorporar a inserção posterior ou a alteração concorrente.
Os bancos temporários dos dois ensaios foram removidos pelos respectivos scripts.
Foram verificadas 32 páginas em desktop/mobile sem overflow da página ou exceções JavaScript.
PDFs de extrato, tabelas extensas e textos longos foram renderizados e inspecionados visualmente.
Vite, cache Blade, Pint, 127 rotas, composer audit e git diff --check passaram.

A migration 000015 foi aplicada isoladamente. A comparação das 41 tabelas, projetando
somente os campos anteriores e excluindo a nova linha de controle de migration, permaneceu
idêntica entre a captura imediatamente anterior à migration e a conferência final.
Nenhum dado de negócio anterior foi alterado. O hash SHA-256 do .env permaneceu igual.
O Git terminou com 22 arquivos rastreados modificados e 205 não rastreados, incluindo
trabalho anterior à correção. Não houve staging, commit, push ou remoção de arquivos.
