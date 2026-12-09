# Fase 2.1 — notificações internas com outbox e fila

## Auditoria inicial e decisão de arquitetura

A central existente usa InternalNotification/DatabaseNotification, inbox polimórfico e
InternalNotifications::record com origin_key único por destinatário. Seus controllers autorizam
consulta/leitura e resolvem links novamente no backend. Não havia jobs, listeners ou entrega
automática. Essas estruturas foram preservadas; o publicador ganhou apenas a referência `product`,
autorizada pela policy de gestão de estoque, para os alertas internos.

OrderWorkflow e TeamAssignments já gravam históricos dentro da transação da OS; OrderQuotes
reutiliza esse workflow. FinancialService::record grava liquidações/estornos e histórico na mesma
transação. Esses são os pontos de integração. Não foi utilizado observer genérico de atualização,
nem duplicado disparo em controllers, Jobs ou listeners adicionais. Eventos Laravel novos e
Listeners novos não são necessários nesta implementação; os fatos são os históricos reais.

A configuração de fila database já existia, com retry_after=90 por padrão. O after_commit global
permanece inalterado. Nenhum job é enviado durante a transação de negócio: o dispatcher lê
somente registros confirmados. Isso também cobre a morte do processo entre commit e publicação,
que um callback afterCommit sozinho não resolveria.

## Persistência e fluxo

Migration nova e reversível: `2026_12_09_000017_create_notification_outbox_table.php`.
Dependência estrutural: users; a entrega usa também notifications da migration 000016.
Nenhuma migration anterior foi alterada. A nova migration não foi aplicada ao banco principal.

Uma linha de notification_outbox representa uma entrega de um evento para um destinatário.
Contém UUID, event_key, event_type, recipient_id, actor_id, subject_type/subject_id, contexto
restrito a IDs, status, tentativas, disponibilidade, marca de envio à fila, lease/token,
resultado, erro sanitizado e auditoria de reprocessamento. O destinatário possui FK restritiva.
Não há nome, e-mail, observação livre, valor financeiro, senha, token de acesso ou conteúdo de
documento no evento. Os outros identificadores são referências históricas, sem cascata de exclusão.

1. A operação modifica o negócio e seu histórico na transação existente.
2. OutboxRecorder determina os destinatários no backend, exclui o autor e grava as entregas.
3. Qualquer falha nessa gravação também reverte a operação de negócio.
4. O dispatcher periódico marca uma reserva de publicação e envia somente o UUID à fila.
5. ProcessNotificationOutbox adquire o evento com bloqueio e token de lease.
6. OutboxDelivery recarrega usuário e registro, revalida perfil, atividade, propriedade e policy.
7. A notificação e a conclusão da outbox são confirmadas na mesma transação de banco.

O registro exige transação ativa. A chave de eventos de OS deriva do ID de histórico; no
financeiro deriva do ID imutável do lançamento. Índice único (event_key, recipient_id) evita
repetir entregas. O origin_key da central é `outbox:<UUID da entrega>`, reutilizando sua constraint.
Repetição de job não cria uma segunda notificação. A entrega transacional requer outbox e central
na mesma conexão/banco, como nesta arquitetura. Não há entrega a serviços externos.

## Eventos e destinatários

| Evento | Destinatários ativos, exceto autor |
| --- | --- |
| Abertura de OS | Admin e atendentes |
| Atribuição ou troca de técnico | Técnico atualmente designado |
| Avaliação e conclusão | Admin e atendente autor da abertura; sem atendente vinculado, equipe de atendimento |
| Orçamento disponibilizado | Usuário cliente vinculado ao cliente da OS |
| Aprovação/recusa de orçamento | Admin e atendimento responsável |
| Pronto para retirada | Cliente da OS |
| Cancelamento | Admin, atendimento responsável, técnico atual e cliente da OS |
| Pagamento/estorno | Admin e financeiro |
| Conta vencida | Admin e financeiro |
| Estoque baixo | Admin e atendente, responsáveis atuais pela gestão de estoque |

Não existe campo de atendente responsável dedicado: opened_by, quando atendente ativo, é usado
como referência. Não foram acrescentadas regras de atribuição ou campos novos à OS para isso.
Viewer não recebe automaticamente esses eventos; suas permissões de consulta permanecem.
Financeiro não recebe conteúdo técnico. Técnico não recebe eventos financeiros nem atribuições
alheias. Cliente não recebe valores, nomes de funcionários ou notas internas nos templates.
As mensagens são fixas e genéricas, com link autorizado para consultar os detalhes permitidos.

Usuário inativo, suspensão, mudança de papel, perda de propriedade e remoção do registro podem
suprimir a entrega. Orçamentos substituídos/decididos antes da entrega, atribuições superadas e
retiradas já encerradas também são descartados quando não fazem mais sentido. A linha termina
processed com outcome de descarte, sem notificação. O link continua sendo reautorizado quando aberto.
Nenhum destinatário ou texto de notificação é aceito do navegador para a automação.

A listagem da central também reautoriza as referências atuais, com consultas agrupadas por
tipo de entidade para a página de 15 itens. A mesma regra resolve os links individuais.
Referências removidas, inválidas ou não autorizadas recebem título e mensagem neutros e não
exibem botão de abertura. A neutralização usa cópias em memória: preserva conteúdo original,
data, estado de leitura, filtros e paginação no banco. Notificações gerais continuam visíveis.

## Alertas observados periodicamente

notifications:scan usa as regras existentes de saldo, vencimento e estoque mínimo:

- Conta vencida: saldo positivo, não cancelada, vencimento anterior a hoje; deduplicação por
  conta, vencimento e destinatário, sem repetir diariamente a mesma pendência.
- Estoque baixo: produto ativo com disponível <= mínimo configurado; até uma entrega por
  produto, dia e destinatário. Não há uma notificação para cada movimentação/campo alterado.

A verificação roda por hora, com leitura em blocos de 100 e confirmação da condição sob bloqueio
na transação que registra o evento observado. Condições que aparecem e desaparecem entre scans
podem não ser notificadas. Não se afirma captura histórica de cada cruzamento do estoque mínimo.
Alertas resolvidos antes do worker são descartados. Datas usam o fuso atual do sistema.

Na entrega de estoque, a ordem de bloqueio é produto e depois a sua linha de stock_balances,
como nos escritores do módulo. A leitura do saldo usa FOR UPDATE e comparação inteira em
milésimos, incluindo reservas, mínimo e atividade do produto. Assim observa reposições já
confirmadas mesmo se leituras anteriores estabeleceram um snapshot MySQL REPEATABLE READ.
Não inicializa saldo nem bloqueia indiscriminadamente a tabela.

## Estados, concorrência e recuperação

- pending: aguarda available_at e publicação na fila.
- processing: tentativa em andamento, com UUID de lease e locked_until.
- processed: entrega confirmada ou descartada por segurança/obsolescência.
- failed: orçamento de tentativas esgotado; exige reprocessamento administrativo.

Bloqueios FOR UPDATE serializam publicadores/consumidores concorrentes. Uma tentativa antiga
não pode concluir uma entrega após perder o token; o registro é novamente bloqueado e conferido
antes de publicar. A escrita da central e status processed é atômica. Não há chamada de rede
nessa transação. Deadlocks da entrega têm repetição transacional limitada.

Se o processo morrer após claim, o lease expira e o dispatcher/worker recupera o evento.
Se morrer depois de reservar a publicação mas antes de enfileirar, dispatched_at expira e
permite nova publicação. Duplicatas na fila são toleradas; processamento válido não é duplicado.
Uma entrega cujo processo morre na última tentativa acaba failed ao ser recuperada, sem
ultrapassar max_attempts. Processos permanentemente lentos podem consumir tentativas; monitorar.

config/notification_outbox.php define conexão database, fila notifications, lote 100,
cinco tentativas, backoff de 30/120/600/1800 segundos, lease de 180 segundos e timeout de 60.
O job usa tries=1 no transporte; o orçamento e o agendamento de retentativas pertencem à outbox,
persistindo mesmo com novos jobs ou reinício do worker. total_attempts nunca é zerado.
Tentativas normais com falha são reconhecidas pelo job e ficam disponíveis ao dispatcher após
o backoff. Quedas abruptas/timeouts são recuperados pelo lease; failed_jobs também deve ser monitorado.

O dispatcher rejeita filas síncronas/nulas e retry_after menor ou igual ao timeout. O timeout
do job é limitado a 60 segundos, e leases têm mínimo de 120. Para SQS, configurar visibility
timeout no provedor acima do timeout do job; para os outros transportes, validar retry_after.
Fila indisponível mantém pending com código queue_dispatch_failed e permite nova tentativa.
Erros de entrega usam delivery_failed, sem mensagem/stack/SQL sensível no diagnóstico da outbox.
Logs contêm somente UUID da entrega e código. A recuperação não depende de cache compartilhado.

## Operação

Antes de ativar o scheduler/worker, aplicar a migration nova em implantação autorizada.
Nenhuma execução de migration padrão foi feita nesta fase. Não é necessário modificar .env
para os defaults acima; configurações específicas da outbox ficam em config/notification_outbox.php.

```sh
php artisan notifications:dispatch --limit=100
php artisan notifications:status
php artisan notifications:status --failed
php artisan notifications:scan
php artisan queue:work database --queue=notifications --timeout=60 --tries=1
php artisan notifications:retry UUID --actor=ID_ADMIN --confirm
```

Scheduler: dispatcher a cada minuto e scan a cada hora, preservando a limpeza de PDFs existente.
O servidor precisa executar schedule:run a cada minuto e supervisionar o worker. Monitorar
pendências antigas, failed, jobs/failed_jobs e indisponibilidade do scheduler. Reprocessamento
valida administrador ativo no banco, exige evento failed e confirmação explícita, registra
retried_by, retried_at e retry_count e reinicia apenas o orçamento corrente de tentativas.
Não reabre processed nem dispara imediatamente dentro da transação administrativa.
O CLI é uma fronteira de operador confiável: acesso ao terminal deve ser restrito; --actor
identifica o administrador responsável e não substitui autenticação do sistema operacional.

notifications:dispatch distingue encontrados, publicados e falhas. Sem eventos disponíveis,
ou com todas as publicações bem-sucedidas, retorna zero; falha parcial ou total retorna código
não zero e mantém as entregas recuperáveis. Exceções continuam sanitizadas. O serviço mantém
dispatch(int): int para chamadores existentes; dispatchWithResult(int) fornece as três
contagens. Encontrados representa os candidatos do lote antes da disputa de locks: outro
dispatcher pode assumir um candidato, portanto encontrados pode exceder publicados + falhas.

Não há tela administrativa nova, e-mail, WhatsApp, SMS ou Fase 2.2. Publicações antigas já
registradas na central permanecem. A nova automação só registra fatos futuros e estados atuais
detectados pelo scan, sem inventar eventos retroativos.

## Validação

NotificationOutboxTest usa SQLite em memória, migrations somente no banco efêmero e conexões
sem a transação externa de RefreshDatabase para exercitar commits/rollback reais e a fila database.
O guard recusa qualquer outro banco antes de migrar. A limpeza não depende do down das migrations
anteriores. Os cenários cobrem rollback, idempotência, backoff, orçamento, abandono, falhas de
fila, atomicidade da entrega, autorização administrativa, revogação, orçamento/retirada reais,
estoque, financeiro, destinatários e ausência de conteúdo privado nos templates.

`tests/Integration/notification-outbox-mysql.php --run-isolated CAMINHO_JSON` aceita somente
host loopback, porta não padrão, banco outbox_audit_<12 hex> e usuário outbox_audit. Não lê o
.env do projeto. O JSON externo contém host, port, database, user e password do contêiner exclusivo.
Dependências são migradas só nesse schema. O executor não cria nem remove bancos de terceiros.
Sua preparação Docker e remoção de contêiner/volume são responsabilidade do operador.
O MySQL de teste precisa permitir a criação das triggers financeiras das dependências; foi usada
a opção de inicialização log-bin-trust-function-creators=1 somente no contêiner descartável.

No MySQL Community Server 8.4.11, duas conexões independentes processaram concorrentemente a
mesma entrega: um único claim/tentativa e uma notificação. Também passaram worker real em outro
processo, rollback de negócio, recuperação de lease e rollback/recriação da migration 000017.
Isso não homologa todas as versões MySQL/MariaDB nem substitui ensaio de carga na produção.

O teste de integração exige MySQL 8.4.11 e confirma REPEATABLE READ em cada processo. Além
dos cenários anteriores, pausa a entrega após criar um snapshot com saldo zero, repõe estoque
em outro processo pelo serviço real e comprova que a leitura comum continua vendo zero.
A leitura bloqueante deve descartar o alerta após reposição para cinco unidades (mínimo dois)
e entregar após reposição para uma unidade. Reexecutar o evento não duplica a notificação.

Validação inicial desta fase: 29 testes específicos com 139 assertions; suíte completa com
668 testes e 4.185 assertions, todos aprovados. Pint --test e git diff --check também passaram.
O contêiner, volume e arquivos externos com credenciais do MySQL descartável foram removidos.
Nenhuma dependência foi instalada; .env e banco principal permaneceram intactos.

Após as três correções da auditoria: 105 testes específicos da central, outbox, portal e
estoque com 639 assertions; suíte completa com 679 testes e 4.264 assertions, todos aprovados.
Os dois cenários de reposição concorrente passaram no MySQL Community Server 8.4.11 com
REPEATABLE READ, assim como concorrência entre consumidores, worker real, rollback e recriação.
Pint --test e git diff --check passaram. O segundo contêiner descartável, seu volume e os
arquivos externos com credenciais e barreiras de sincronização também foram removidos.

## Limitações de produção

O scheduler é necessário para recuperação e backoff; não basta iniciar apenas o worker.
Não há garantia de latência imediata, entrega externa ou leitura pelo destinatário.
Os scans percorrem condições atuais por blocos, mas o tempo total deve ser dimensionado para
o volume real. A contagem de novas linhas informada pelo scan é operacional e pode variar
com outros produtores concorrentes; as constraints, não essa contagem, garantem deduplicação.
Outbox processada não é apagada automaticamente: definir retenção/auditoria e manutenção antes
de grande volume. O histórico de tentativas armazena contadores, datas e último código, não
uma linha por exceção. Não foram alteradas infraestrutura global, permissões ou dados principais.
