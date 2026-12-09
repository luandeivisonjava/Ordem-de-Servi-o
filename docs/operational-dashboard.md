# Etapa 14 — Fase 1: operação, portal e notificações internas

## Escopo e instalação

Esta fase integra dados reais nos dashboards, amplia o portal e prepara a caixa de notificações.
Não há envio automático, e-mail operacional, job, listener, alerta periódico ou notificação de demonstração.
Nenhuma dependência nova é necessária.

Foi criada somente `2026_12_08_000016_create_notifications_table.php`, depois de verificar as
migrations existentes. Ela não foi aplicada ao banco local. Antes de usar estas telas em um
ambiente autorizado, aplicar essa migration pelo processo normal de implantação. A aplicação
depende da tabela `notifications`; não mascara uma instalação incompleta com contadores fictícios.
As migrations anteriores e o .env permanecem intactos. Testes usam SQLite exclusivamente em memória.

## Dashboards e origem dos indicadores

`OperationalDashboard` reaproveita `ServiceOrderQueries`, `FinancialQueries`, `StockQueries`,
`Money` e a definição de carga aberta de `TeamAssignments`. A leitura ocorre na transação curta
de `ReportSnapshot::read`; não existe cache de indicadores sem estratégia de invalidação.

| Perfil | Conteúdo |
| --- | --- |
| Admin | OS por estado, carga aberta, atrasadas, prontas, clientes ativos, produtos ativos com estoque baixo, financeiro e eventos recentes |
| Atendente | OS abertas, em execução, aguardando aprovação/execução, prontas, carga, atraso e eventos autorizados; sem resumo financeiro global |
| Financeiro | Saldos a receber/pagar, vencidos, recebimentos/pagamentos líquidos e fluxo do período |
| Técnico | OS atualmente atribuídas, carga aberta, execução, aguardando execução, atraso e atividades próprias nas OS atuais; nenhuma consulta financeira |
| Visualizador | Indicadores operacionais/financeiros já permitidos pelas policies, sem operações de negócio |
| Cliente | OS próprias em andamento, aguardando decisão, prontas, últimas OS, equipamentos atuais e notificações não lidas |

Indicadores operacionais são posições atuais, sem filtro temporal implícito. Aberta = status
`open`; aguardando execução = `approved`; execução = `in_progress`; aprovação =
`awaiting_approval`; retirada = `ready_for_delivery`. Carga em andamento exclui `completed`,
`ready_for_delivery`, `delivered` e `cancelled`. Atrasada = carga aberta com previsão anterior a agora.
Últimas OS usam ID decrescente e paginação de cinco. Eventos/atividades recentes têm limite de oito.
Atividades técnicas exigem simultaneamente autoria do técnico e atribuição atual da OS.

Clientes ativos usam CustomerStatus::Active. Estoque baixo reutiliza a regra existente de saldo
disponível menor ou igual ao mínimo configurado, somente para produtos ativos.
Financeiro exige a policy `viewAny` de FinancialAccount: admin, finance e viewer.
Saldos pendentes excluem canceladas e contas sem saldo; vencidos usam vencimento anterior a hoje.
Os saldos são posições atuais, não contas emitidas no período. Caixa usa datas efetivas e sinais
de estorno de FinancialQueries::cash. Não há cálculo monetário em float.
O período financeiro aceita hoje, 7/30 dias, mês atual/anterior e personalizado; o limite de dez
anos permanece o do serviço financeiro. Datas exibem o fuso já configurado no projeto.

## Portal do cliente

Login e redirecionamento para `/portal/dashboard` reutilizam a autenticação existente.
O layout próprio possui Início, Minhas Ordens de Serviço, Meus Equipamentos, Orçamentos,
Financeiro, Notificações, Meu Perfil e saída via POST.

- OS: listagem existente com pesquisa, estados, filtros e paginação; detalhes/histórico,
  fotos compartilhadas e diagnóstico marcado como visível. A solução e o resultado final
  são disponibilizados após a conclusão registrada. Notas de trabalho internas não são expostas.
- Orçamentos: todas as versões próprias, filtro por situação e pesquisa de OS; o link da versão
  leva à OS com itens, valores, observações, decisões anteriores e formulário de decisão atual.
  A decisão continua exclusivamente em OrderQuotes::decide, com versão pendente atual e motivo
  de rejeição obrigatório. Aprovação não é duplicada por um serviço novo.
- Equipamentos: propriedade atual do cliente. O histórico de atendimentos cruza equipamento
  com cliente da OS. Uma transferência não concede ao novo proprietário as OS do anterior.
  O antigo proprietário mantém acesso às suas próprias OS, conforme a policy existente.
- Financeiro: apenas contas a receber do próprio cliente, inclusive avulsas autorizadas.
  Exibe composição, saldo, vencimento, movimentos, estornos, anexos privados e extrato PDF.
  Não exibe notas administrativas nem ações de liquidação, desconto, cancelamento ou estorno.
- Perfil: nome, telefone, WhatsApp e endereço. Nome/telefone são sincronizados entre User e
  Customer em transação com bloqueios. E-mail, documento, tipo, perfil, status, senha, IDs de
  vínculo e notas internas não são editáveis. Mesmo campos protegidos vazios não entram no fill.
  Mudanças de e-mail/documento são solicitadas à equipe; esta fase não altera credenciais.

## Rotas

Todas exigem autenticação, sessão válida e conta ativa. Rotas do portal exigem perfil customer.

| Método | Rota | Ação |
| --- | --- | --- |
| GET | /admin/dashboard | Dashboard por perfil interno, rota existente |
| GET | /portal/dashboard | Dashboard do cliente, rota existente |
| GET | /portal/service-orders | OS próprias, rota existente |
| GET | /portal/service-orders/{serviceOrder} | Detalhes existentes |
| POST | /portal/service-orders/{serviceOrder}/decision | Decisão existente |
| GET | /portal/equipments | Equipamentos próprios |
| GET | /portal/equipments/{equipment} | Equipamento e OS próprias |
| GET | /portal/quotes | Versões de orçamentos próprios |
| GET | /portal/finance | Contas próprias |
| GET | /portal/finance/{account} | Composição e movimentos |
| GET / PATCH | /portal/profile | Consultar/atualizar perfil autorizado |
| GET | /notifications | Caixa individual, todos os perfis |
| GET | /notifications/{notification}/open | Resolver referência e reautorizar destino |
| PATCH | /notifications/{notification}/read | Marcar somente a própria notificação |

Documentos e fotografias mantêm os endpoints privados anteriores e suas policies.
As listas novas têm paginação de quinze, desempate por ID e validação de página positiva até 100.000.
OS mantêm o Form Request existente. Não existem endpoints de criação de notificação pelo navegador.

## Notificações e permissões

Schema compatível com Laravel DatabaseNotification: UUID, type, notifiable_type/notifiable_id,
data, read_at e timestamps. A coluna adicional origin_key identifica o evento e possui unicidade
por destinatário. É nullable para compatibilidade estrutural com o canal nativo; o publicador
InternalNotifications exige origin_key. Publicações futuras precisam passar por essa fronteira
para obter deduplicação; chamar o canal nativo sem chave não oferece a mesma garantia.
O relacionamento é polimórfico nativo, sem FK para usuários. Não foi acrescentada exclusão de usuários.

O payload validado contém kind, title, message, entity_id (exceto geral) e origin_key.
Tipos: geral, OS, orçamento, equipamento e conta. O UUID não substitui autorização: todas as
consultas e atualizações são feitas pelo inbox do usuário autenticado. PATCH é idempotente,
preserva o primeiro read_at e exige CSRF. GET nunca marca como lida.

Não são aceitas URLs de destino no payload. O servidor reconstrói uma rota conhecida e aplica
novamente a policy/propriedade; referências removidas, transferidas ou não mais autorizadas
retornam 403. O endpoint final também verifica acesso. Título e mensagem são escapados no Blade.
O publicador valida destinatário ativo e referência, mas o conteúdo semântico deve vir de
templates confiáveis na Fase 2; não é uma API de mensagens livres exposta aos usuários.

O contador do header considera somente não lidas do usuário atual, com uma consulta agregada.
Filtros da caixa: lidas/não lidas e tipo. Marcar sua própria notificação é estado pessoal da
caixa, inclusive para viewer; não concede escrita em OS, estoque, equipe ou financeiro.
Técnico não recebe acesso financeiro por notificações. Cliente não recebe acesso administrativo.

## Preparação para a Fase 2 — somente recomendação

Recomenda-se evento de domínio publicado após commit, listener/job de entrega e Notifications
para templates e canais. Usar chave estável de evento + destinatário, reutilizando a unicidade
da caixa. Jobs devem ser idempotentes, ter retentativas limitadas, backoff e diagnóstico sanitizado.
Antes de enviar, revalidar conta ativa, dados de contato e permissões. Não incluir finanças em
templates técnicos nem histórico interno em mensagens de clientes.

`afterCommit` evita publicar transações revertidas, mas não resolve sozinho a morte do processo
entre commit e entrega à fila. Se a garantia comercial exigir não perder esse intervalo,
adotar outbox persistido na mesma transação e despachante idempotente. Não foi criada tabela
outbox, configuração de worker, listener, job, evento novo ou disparo nesta fase.
Também não foram configurados e-mail, servidor, filas ou scheduler globais.

## Validação e limitações

Testes novos: OperationalPortalTest e InternalNotificationsTest. Cobrem seis perfis, indicadores
reais, isolamento por cliente/técnico, propriedade após transferência, filtros, paginação,
perfil restrito, decisões de orçamento, financeiro/estornos, notificações individuais,
contagem, links reautorizados, escape HTML, deduplicação no serviço e constraint do banco.
Há orçamentos de consultas para dashboard (<40) e lista de equipamentos (<15), com múltiplos
registros e relações carregadas. Não foram adicionados caches ou consultas por linha da caixa.

Nenhuma fixture é publicada no banco local. A caixa fica vazia até um publicador autorizado
real ser implementado na Fase 2. O resultado final da suíte, build, Blade e Pint é registrado
na entrega. Validações SQLite não substituem homologação na versão exata de MySQL de produção.
Aplicação da migration local permanece pendente por restrição expressa desta fase.

## Inventário desta fase

Criados:

- `tests/Feature/OperationalPortalTest.php`
- `tests/Feature/InternalNotificationsTest.php`
- `docs/operational-dashboard.md`
- `resources/views/notifications/index.blade.php`
- `app/Http/Requests/DashboardRequest.php`
- `app/Support/PortalNavigation.php`
- `app/Support/OperationalDashboard.php`
- `resources/views/customer/quotes/index.blade.php`
- `resources/views/customer/profile.blade.php`
- `resources/views/customer/finance/show.blade.php`
- `resources/views/customer/finance/index.blade.php`
- `app/Http/Controllers/Portal/CustomerAreaController.php`
- `app/Http/Controllers/NotificationController.php`
- `resources/views/customer/equipments/show.blade.php`
- `resources/views/customer/equipments/index.blade.php`
- `app/Http/Requests/Portal/ProfileRequest.php`
- `app/Http/Requests/Portal/PortalIndexRequest.php`
- `app/Http/Requests/NotificationIndexRequest.php`
- `database/migrations/2026_12_08_000016_create_notifications_table.php`
- `app/Services/Notifications/InternalNotifications.php`
- `resources/views/components/dashboard/overview.blade.php`
- `resources/views/components/notifications/bell.blade.php`
- `app/Models/InternalNotification.php`

Modificados:

- `routes/web.php`
- `resources/views/layouts/customer.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/customer/service-orders/show.blade.php`
- `app/Http/Controllers/Portal/ServiceOrderController.php`
- `app/Http/Controllers/DashboardController.php`
- `resources/views/customer/dashboard.blade.php`
- `app/Models/User.php`
- `resources/views/admin/dashboard.blade.php`

Nenhum arquivo foi removido. Alterações anteriores do workspace foram preservadas.

## Resultado da validação desta entrega

- Suíte final isolada: 623 testes aprovados, 3.936 assertions, zero falhas (126,953 segundos).
- Novos cenários: 43 testes aprovados, 258 assertions. Incluem seis perfis e acessos diretos.
- Vite build, cache Blade, Pint --test e git diff --check aprovados; 137 rotas no ambiente local.
- Revisão de 22 páginas em desktop (1440) e mobile (390), sem exceções JavaScript ou overflow
  da página. Menu móvel e formulário POST/CSRF de saída conferidos em browser com banco externo.
- As 41 tabelas do banco principal foram comparadas por contagem/hash durante a validação final,
  sem mudanças. A migration 000016 foi executada apenas em SQLite de testes/revisão externo.
- .env preservado por SHA-256. Nenhuma dependência instalada ou atualizada.
- Git ao final: 25 arquivos rastreados modificados e 230 não rastreados, incluindo trabalho
  anterior; staging vazio, sem commit/push. A Fase 2 não foi iniciada.
