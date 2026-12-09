# Fase 2.2 — e-mails operacionais

## Análise anterior à implementação

A central interna usa InternalNotification e InternalNotifications, com origin_key único por
destinatário e reautorização das referências. NotificationOutbox registra uma entrega por
histórico/destinatário na transação do negócio. Seus consumidores confirmam notificação e
estado processed na mesma transação, com locks, token de lease e tentativas persistidas.
O dispatcher periódico publica apenas UUIDs em fila durável; não há SMTP nesse mecanismo.

OrderWorkflow::event é compartilhado pela equipe e pelos orçamentos. Os fatos selecionados
já existem: assigned, quote_prepared, quote_decided e transition para ready_for_delivery.
estimated_completion_at e TeamAssignments::CLOSED já sustentam os indicadores de atraso;
o novo scan observa essa condição real, sem criar transições ou alterar regras de negócio.

User possui email/email_verified_at, atividade, perfil e relações Customer/Employee.
Customer.email é cadastro comercial, não identidade autenticada: o destinatário é sempre
User.email do usuário atualmente vinculado. As policies da OS e os endpoints protegidos
continuam sendo a fronteira de consulta. O modelo User não implementa MustVerifyEmail;
esta fase não acrescenta nem simula um fluxo de verificação de endereço.

A fila database, cache de aplicação e scheduler já existiam. A recuperação de senha usa
PasswordResetMailer próprio e filtros contra log/failover inseguro. Nada nesse fluxo foi
modificado. A auditoria TeamHistory tem snapshots próprios da equipe; não foi reutilizada
para e-mails, evitando armazenar dados pessoais desnecessários em histórico de envio.

## Decisão de arquitetura

Outbox de e-mail separada: email_deliveries, email_delivery_attempts e email_delivery_actions.
A migration 000018 também cria communication_preferences. É nova e reversível; nenhuma
migration anterior foi alterada ou aplicada ao banco principal nesta fase.

SMTP é uma operação externa: não pode ser confirmado atomicamente com uma transação SQL.
Reutilizar a transação de entrega interna repetiria efeitos externos em deadlocks/rollback.
Os canais têm tabelas, filas, jobs, estados, contadores e comandos independentes.
Falhas SMTP não afetam a central nem marcam notificações como lidas.

1. O workflow grava os registros internos e de e-mail na transação existente do negócio.
2. O evento de e-mail só se torna visível após commit; rollback elimina o registro.
3. emails:dispatch reserva a publicação e enfileira somente o UUID na fila emails.
4. O worker adquire uma tentativa, reautoriza a referência e prepara a conexão SMTP.
5. Reautoriza novamente após a preparação, marca a transmissão e confirma essa marca.
6. Envia fora de transações de negócio e registra aceitação, supressão ou falha.

Uma indisponibilidade do banco durante a gravação dos eventos reverte a operação principal:
não se confirma o negócio descartando silenciosamente seu evento. Isso é diferente de
indisponibilidade SMTP, que ocorre somente no consumidor independente, após o commit.

## Eventos e destinatários

| Evento | Destinatário atual |
| --- | --- |
| Orçamento disponibilizado | Cliente da OS, com usuário vinculado |
| Orçamento aprovado ou recusado | Cliente da OS, inclusive quando autor da decisão |
| Equipamento pronto para retirada | Cliente da OS |
| Nova atribuição ou troca de técnico | Técnico atualmente atribuído |
| Prazo vencido de OS aberta | Técnico atualmente atribuído |

A confirmação da decisão é deliberadamente enviada ao próprio autor cliente, por ser
confirmação operacional. As exclusões de autor da central interna continuam inalteradas.
Não são enviados e-mails financeiros, de estoque, abertura de OS, campanhas ou mensagens
para toda a equipe. Se não houver usuário cliente/técnico vinculado, não existe destinatário
de e-mail para aquele fato; vinculação futura não cria evento histórico retroativo.

O scan de atraso roda por hora, em blocos de 100, excluindo concluídas, prontas, entregues e
canceladas, como os indicadores existentes. A chave inclui OS e prazo; a constraint também
inclui destinatário/canal. Mesmo prazo e técnico não recebem alertas repetidos por execução.
Troca de prazo/técnico pode registrar nova entrega. Não há novo histórico artificial da OS.

## Preferências e autorização

CommunicationPreferences controla preferências individuais. Sem registro, comunicações
operacionais são permitidas; o próprio usuário pode desativá-las pelo serviço update,
que recarrega atividade sob lock e não permite alterar outro usuário. Não há tela ou novo
endpoint nesta fase. Integrações futuras devem chamar esse serviço com o usuário autenticado,
nunca usar destinatário ou actor fornecido livremente pelo navegador.

Comunicações não essenciais permanecem desabilitadas, inclusive sem registro. O serviço
recusa sua habilitação, não presume consentimento e não contém campanhas de marketing.
Preferências não são consultadas pela recuperação de senha ou por mensagens de segurança.

O envio exige User ativo, Employee ativo quando existente, endereço válido e email_verified_at
preenchido. require_verified é true por padrão. Não preencher essa data artificialmente:
validar o processo de verificação dos usuários antes da ativação em produção. A ausência
de verificação cancela o envio operacional, preservando a operação e a central interna.

A correção da auditoria centraliza a normalização e invalidação no atributo email de User.
Ao mudar o endereço de um usuário existente, o mesmo UPDATE grava o endereço normalizado
e email_verified_at=null. O mutator compara o endereço original e o novo após trim/lower:
mesmo endereço ou diferença apenas de caixa não invalida a verificação. Também se aplica
a update, atribuição seguida de save e saveQuietly, sem depender de observers.
Na aplicação, a edição administrativa de equipe é o caminho de troca de endereço existente;
cadastro público cria uma conta, perfil do cliente proíbe trocar e-mail e reset só altera senha.
Não há escrita bulk/SQL direta de User.email nesses fluxos; futuras integrações não devem
contornar o model. A alteração não marca o novo endereço como verificado e não adiciona
um mecanismo de verificação: esse processo legítimo continua pendente de homologação.

EmailAuthorization usa leituras atuais bloqueantes para OS, usuário, cadastro profissional,
cliente e orçamento. Confere propriedade, perfil, policy, versão do orçamento, estado de
retirada e atribuição atual; atrasos também exigem prazo ainda vencido e OS aberta.
Uma revogação antes da autorização final cancela a entrega. Alterações após o início do
handoff SMTP não podem recolher uma mensagem já transmitida; por isso o conteúdo é mínimo,
e abrir o link continua exigindo autenticação e autorização atuais no servidor.

E-mails de atribuição carregam assignment_version, já incrementado sob lock por TeamAssignments
na mesma transação que atualiza técnico, encerra o intervalo anterior e grava o histórico.
Não foi criada versão paralela. A entrega exige versão inteira positiva e igual à atual,
além do técnico correto. O ciclo A -> B -> A cancela os dois eventos antigos e permite somente
o terceiro. A segunda autorização após prepare também confere a versão, bloqueando trocas
ocorridas durante o processamento. Eventos duplicados não sobrescrevem o contexto original.
Eventos antigos sem versão, ou com versão inválida, são cancelados: não há inferência pelo
ID do técnico, preenchimento retroativo ou alteração dos dados existentes.

Assunto e corpo usam apenas o tipo do evento e texto institucional. Não incluem nomes,
diagnósticos, notas, valores, fotos, documentos ou comprovantes. Há HTML com CSS inline,
texto simples, botão e endereço alternativo. Os links são de rotas existentes protegidas,
sem tokens, credenciais ou URLs públicas de arquivos privados. A outbox guarda apenas
identificadores, estado e contexto de IDs/prazo; não guarda endereço, corpo ou assunto.
lease_token é exclusivamente um token interno de coordenação, não um token de autenticação.

## Estados, tentativas e resultado incerto

- pending: aguarda publicação/disponibilidade.
- processing: reserva exclusiva com token e lease, inicialmente preparando.
- sent: o transporte aceitou a mensagem; não comprova chegada/leitura na caixa postal.
- failed: limite atingido ou handoff de resultado incerto, exigindo revisão.
- cancelled: referência, destinatário, preferência ou estado inválido; ou envio suprimido.

A constraint (event_key, recipient_id, channel) deduplica o evento no banco. Leases e tokens
impedem dois consumidores de iniciar normalmente a mesma entrega e impedem a conclusão por
um worker antigo após perder sua propriedade. A publicação na fila tem reserva recuperável;
jobs duplicados não equivalem a novos envios. Message-ID deriva do UUID da entrega e host
do sistema, permanecendo estável para a mesma entrega/configuração. Não é uma garantia de
deduplicação oferecida pelo servidor SMTP.

Cada tentativa tem registro próprio, número monotônico, início/fim, estado e código de erro.
Há cinco tentativas por ciclo, backoff de 30/120/600/1800 segundos, timeout de job 60 segundos,
lease 180 segundos e timeout SMTP por operação de 20 segundos. O job usa tries=1: o orçamento
persistente da outbox governa retentativas, não os contadores transitórios da fila Laravel.

Falhas de conexão/TLS/autenticação ocorrem em prepare antes de transmitir qualquer mensagem:
preparation_failed pode voltar a pending com backoff. Uma preparação abandonada também
pode ser recuperada, respeitando o limite e encerrando a tentativa anterior como abandoned.

SMTP não permite garantir exatamente uma entrega após aceitação remota seguida de queda
antes da confirmação local. transmitting_at é persistido antes da transmissão. Exceção após
esse ponto ou abandono durante a transmissão produz smtp_outcome_unknown e failed, sem
reenvio automático. Isso também cobre falha SQL depois de aceitação. Uma queda imediatamente
antes do envio pode gerar falso incerto; é uma escolha conservadora para evitar duplicidade.

Reenvio desse estado só é autorizado com administrador ativo, --confirm e
--acknowledge-duplicate-risk. Antes disso, interromper/verificar o worker antigo e consultar
os registros do servidor SMTP; pode haver uma mensagem já aceita. Reconhecer o risco não
elimina a possibilidade de duplicação. Não há promessa de exactly-once para SMTP externo.
Para garantias superiores seria necessário contrato de idempotência/consulta de provedor,
que não é introduzido nesta fase.

O retry preserva tentativas anteriores, total_attempts e ações administrativas append-only,
registrando administrador, data e reconhecimento do risco. Não reabre sent ou cancelled.
Logs próprios contêm somente UUID e código; exceções SMTP/SQL não são copiadas para os logs
ou para failed_jobs pelo job de e-mail. Falhas de persistência deixam a reserva/lease para
recuperação e devem ser acompanhadas por pendências antigas e processing expirado.

## SMTP e operação

O canal começa desabilitado: OPERATIONAL_MAIL_ENABLED=false, inclusive em .env.example.
O .env real não foi modificado. Configurar no ambiente de implantação:

```dotenv
OPERATIONAL_MAIL_ENABLED=false
MAIL_SCHEME=smtp
MAIL_HOST=smtp.example.invalid
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=servicos@example.invalid
MAIL_FROM_NAME="Controle de Serviços"
```

Usar MAIL_SCHEME=smtp com STARTTLS obrigatório ou smtps com TLS implícito e porta apropriada.
Somente após homologação, definir OPERATIONAL_MAIL_ENABLED=true no ambiente de produção.
O mailer operational é dedicado, exige SMTP/TLS e ignora o mailer default/log/failover e
MAIL_URL. Não há fallback automático. MAIL_MAILER continua atendendo aos outros fluxos,
inclusive recuperação de senha, sem mudanças de comportamento nesta fase.

Aplicar a migration nova somente na implantação autorizada, antes de ativar os consumidores.
Configurar APP_URL com domínio HTTPS correto e certificado confiável antes de gerar links.

```sh
php artisan emails:status
php artisan emails:status --failed
php artisan emails:dispatch --limit=100
php artisan emails:dispatch --recover-only
php artisan emails:scan-overdue
php artisan emails:retry UUID --actor=ID_ADMIN --confirm
php artisan emails:retry UUID --actor=ID_ADMIN --confirm --acknowledge-duplicate-risk
php artisan queue:work database --queue=emails --timeout=60 --tries=1
```

O terminal é fronteira confiável: --actor identifica o administrador responsável, não autentica
o operador do sistema operacional. Restringir acesso ao CLI. Status/falhas exibem no máximo
50 registros e somente UUID, tipo, contadores e código. Parâmetros de lote aceitam 1 a 1000.
Falha parcial/total na publicação retorna código não zero, preservando os eventos recuperáveis.

O scheduler publica a cada minuto e verifica atrasos por hora, preservando os agendamentos
existentes. Executar schedule:run a cada minuto e manter workers separados para emails e
notifications, supervisionados e reiniciados após deploy. retry_after precisa ser maior que
60; SQS exige visibility timeout equivalente. Usar cache compartilhado para queue:restart.
O modo recover-only não publica jobs e pode recuperar estados mesmo com o canal desabilitado.

Monitorar pending antigo, processing expirado, failed/unknown, tentativas e falhas do scheduler.
Dimensionar lote/workers, retenção dos históricos e limites do SMTP. Não há limpeza automática
do histórico de e-mail nesta fase. Falha SMTP não deve levar à paralisação da fila notifications.

## Validação isolada

OperationalEmailTest usa SQLite em memória, guard antes das migrations e Mail::fake.
Não há teste ou comando de envio real. A suíte cobre também central/portal e fluxos anteriores.

tests/Integration/operational-email-mysql.php --run-isolated CAMINHO_JSON aceita apenas
loopback, porta não padrão, schema outbox_audit_<12 hex> e usuário outbox_audit com credenciais
exclusivas. Não lê o .env do projeto. Usa MySQL Community Server 8.4.11 e confirma
REPEATABLE READ; os dois processos também usam Mail::fake antes de processar qualquer job.
Valida rollback, deduplicação, dois consumidores independentes com uma única mensagem fake,
recuperação de preparação, bloqueio de lease ativo, não repetição de handoff incerto e
rollback/recriação da migration 000018. O operador prepara e remove contêiner, volume,
credenciais externas e arquivos de sincronização.

O executor anterior de notificações também foi preservado e adaptado para rollback das duas
migrations finais no banco descartável; isso mantém seu teste significativo após a nova
migration, sem alterar migrations anteriores. SMTP real, credenciais, reputação, entrega em
caixa postal e toda versão de banco de produção permanecem sujeitos a homologação posterior.

Resultado executado nesta fase: 31 testes específicos de e-mail com 135 assertions e suíte
completa com 710 testes e 4.399 assertions, todos aprovados. Inclui montagem de MIME HTML/texto
em transporte de memória, sem SMTP. Pint --test e git diff --check passaram.
No MySQL Community Server 8.4.11, os consumidores usaram conexões independentes 15 e 16 e
produziram uma única mensagem fake; recuperação e rollback/recriação também passaram.
O executor anterior de notificações passou novamente, incluindo leitura atual de estoque.
Contêiner, volume, credenciais externas e arquivos de sincronização foram removidos.
O hash do .env permaneceu inalterado e o banco principal não foi acessado.

Após a correção dos achados de verificação/atribuição: 20 testes específicos com 71 assertions
e suíte completa com 730 testes e 4.470 assertions, todos aprovados. A regressão direcionada
de e-mail, equipe e recuperação de senha também passou. O teste de reset percorre solicitação
e redefinição de senha com Notification::fake, após troca de endereço e opt-out operacional.
As regras reais de autorização e TeamAssignments são usadas no ciclo A -> B -> A, no rollback,
na verificação de versões inválidas e na troca durante a preparação; somente a fronteira de
transporte é simulada, sem substituir a policy ou a autorização por mocks.

No MySQL Community Server 8.4.11 com REPEATABLE READ, passaram ciclo A -> B -> A, preservação
do histórico, rollback de atribuição, invalidação de verificação, disputa entre conexões
independentes 9 e 10, recuperação e rollback/recriação da migration de e-mail no schema isolado.
Pint --test e git diff --check passaram. As migrations existentes permaneceram inalteradas;
esta correção não cria migration, não habilita o canal nem modifica dados locais existentes.
Contêiner, volume e arquivos temporários exclusivos foram removidos. Nenhum e-mail real foi
enviado; verificação legítima de novos endereços e homologação SMTP continuam pendentes.

## Inventário desta fase

- Migration 000018 e config/operational_email.php.
- Models CommunicationPreference, EmailDelivery e EmailDeliveryAttempt.
- Services CommunicationPreferences, EmailRecorder, EmailAuthorization, EmailDispatcher,
  EmailProcessor e OperationalMailer em app/Services/Email.
- Mailable OperationalEventMail e job ProcessOperationalEmail.
- Comandos DispatchOperationalEmail, OperationalEmailStatus, RetryOperationalEmail e
  ScanOverdueOrderEmails.
- Templates HTML/texto em resources/views/emails/operational.
- tests/Feature/OperationalEmailTest.php e tests/Integration/operational-email-mysql.php.
- Alterados OrderWorkflow, config/mail.php, routes/console.php, .env.example e o executor
  MySQL de notificações. Nenhuma dependência nova, envio real, commit ou push nesta fase.
