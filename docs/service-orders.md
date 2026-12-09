# Gestão de Ordens de Serviço — etapa 08

## Acesso e operação

- Administração: `/admin/service-orders`.
- Abertura: `/admin/service-orders/create`.
- Detalhes: `/admin/service-orders/{serviceOrder}`.
- Recebimento: `/admin/service-orders/{serviceOrder}/receipt`.
- Portal: `/portal` ou `/portal/service-orders`.
- Fotografias: `/service-order-photos/{photo}`, sempre com autenticação e Policy.

O menu administrativo e o dashboard do cliente possuem os acessos correspondentes.
As ações são operações de processo; não há atualização arbitrária de status,
edição de históricos, exclusão de OS ou exclusão de fotografias confirmadas.

## Tabelas novas

Migration: `2026_12_08_000008_create_service_order_tables.php`.
Nenhuma migration anterior foi alterada. O rollback remove as tabelas novas
na ordem inversa das dependências; não execute rollback em produção com dados a preservar.

Todas as referências a clientes, equipamentos e usuários utilizam chaves estrangeiras
com exclusão restrita. Todas as tabelas de registros têm id e timestamps, exceto
a sequência anual e o histórico de eventos, que possui apenas created_at.

| Tabela | Campos e restrições principais |
| --- | --- |
| service_order_sequences | year (PK), last_number; contador anual transacional |
| service_orders | order_number único, customer_id, equipment_id, assigned_technician_id opcional, opened_by, service_type, priority, status, reported_problem, initial_observations, technical_diagnosis, solution_description, internal_notes, estimated_completion_at, received_at, started_at, completed_at, delivered_at, completed_by, delivered_by, final_result, completion_notes, delivery_recipient, delivery_notes, quality_cycle |
| service_order_receipts | service_order_id único, received_by, received_at, physical_condition, functional_condition, reported_accessories, appearance_notes, customer_observations |
| service_order_photos | service_order_id, service_order_receipt_id, uploaded_by, original_name, file_path único, mime_type, file_size, photo_type, description, captured_at opcional, customer_visible |
| service_order_assessments | service_order_id, technician_id, identified_problem, diagnosis, probable_cause, recommended_services, required_parts, technical_notes, assessed_at, customer_visible |
| service_order_quotes | service_order_id + version únicos, subtotal, discount, total, status, notes, prepared_by, approved_by, approved_at, rejected_at, rejection_reason, decision_notes |
| service_order_quote_items | service_order_quote_id, item_type, description, quantity, unit_price, total |
| service_order_work_logs | service_order_id, technician_id, description, work_started_at, work_finished_at opcional, notes |
| service_order_quality_checks | service_order_id, checked_by, procedures, result, notes, checked_at, quality_cycle |
| service_order_status_histories | service_order_id, previous_status opcional, new_status, event_type, changed_by, notes, created_at |

Índices de OS cobrem status/data/id, técnico/status, cliente/data e prioridade/data.
O histórico tem índice composto por OS/data/id. As chaves estrangeiras possuem
índices adequados no MySQL. Orçamentos usam decimal(14,2); preço unitário, decimal(12,2).
Campos descritivos são text, com limites adicionais nos Form Requests.

## Models e relacionamentos

- ServiceOrder: pertence a customer, equipment, openedBy, assignedTechnician,
  completedBy e deliveredBy; possui receipt, assessments, quotes, latestQuote,
  workLogs, photos, qualityChecks, latestQualityCheck e statusHistories.
- ServiceOrderReceipt: pertence a serviceOrder e receivedBy; possui photos.
- ServiceOrderPhoto: pertence a serviceOrder, receipt e uploadedBy.
- ServiceOrderAssessment: pertence a serviceOrder e technician.
- ServiceOrderQuote: pertence a serviceOrder, preparedBy e decidedBy; possui items.
- ServiceOrderQuoteItem: pertence a quote.
- ServiceOrderWorkLog: pertence a serviceOrder e technician.
- ServiceOrderQualityCheck: pertence a serviceOrder e checkedBy.
- ServiceOrderStatusHistory: pertence a serviceOrder e changedBy.
- Customer e Equipment possuem serviceOrders.
- User possui assignedServiceOrders e openedServiceOrders.

O campo approved_by registra o usuário que registrou a decisão, inclusive quando
a decisão é rejeição. approved_at e rejected_at distinguem o resultado.
Decisões presenciais exigem uma observação que identifique quem informou a decisão.
Não se trata de assinatura digital ou prova independente da manifestação presencial.

## Fluxo e regras

Enums: ServiceOrderStatus, ServiceOrderPriority e ServiceOrderType.
Prioridades: low, normal, high, urgent. Tipos: repair, maintenance, diagnosis,
warranty, other. Todos os rótulos da interface estão em português.

Fluxo principal:

```text
open → received → under_evaluation → awaiting_approval → approved
     → in_progress → quality_check → completed → ready_for_delivery → delivered
```

- open → received só ocorre pelo recebimento com pelo menos cinco fotos válidas.
- received → under_evaluation inicia a avaliação.
- Avaliações são registros adicionais, sem apagar as anteriores.
- Elaborar orçamento exige avaliação e muda a OS para awaiting_approval.
- Uma nova versão pode ser criada em under_evaluation, awaiting_approval ou rejected.
- Versão pendente anterior passa a superseded, mantendo seus itens e valores.
- Só a versão mais recente e pendente pode ser aprovada ou rejeitada.
- Todo orçamento exige decisão explícita, inclusive gratuito ou de garantia.
- rejected permite reavaliar, elaborar nova versão ou preparar devolução sem reparo.
- Execução exige orçamento atual aprovado. Não existe endpoint de dispensa de aprovação.
- quality_check após execução exige atividade registrada e descrição da solução.
- Cada entrada no controle de qualidade incrementa quality_cycle. O teste aprovado
  deve pertencer ao ciclo atual; aprovações anteriores ao retrabalho não liberam conclusão.
- Em quality_check, é possível retornar a in_progress se o orçamento continua aprovado.
- Conclusão exige solução, resultado final e último controle de qualidade aprovado
  no ciclo atual. Registra completed_by e completed_at.
- Liberação para retirada exige conclusão. Entrega exige liberação, nome de quem
  recebeu e ausência de entrega anterior; registra delivered_by e delivered_at.
- delivered não pode ser reaberta ou cancelada por uma alteração comum.
- Cancelamento é exclusivo do administrador, exige justificativa e é terminal.
  Não confundir cancelamento administrativo com devolução física sem reparo.

### Devolução após rejeição

Uma OS rejeitada pode seguir diretamente para quality_check pela ação explícita
de preparar devolução sem reparo. A equipe registra que nenhum reparo foi executado,
confere o estado e acessórios e, após aprovação da conferência, conclui, libera e entrega.
Esse caminho não autoriza execução nem exige criar atividades fictícias de reparo.
Para equipamentos recebidos cuja retirada precisa ser registrada, prefira esse
fluxo à simples anulação administrativa da OS.

## Abertura e numeração

OrderWorkflow::open autoriza o perfil, bloqueia o equipamento e o cliente e valida
que ambos estão ativos e que o equipamento pertence ao cliente naquele momento.
O técnico atribuído deve ter o perfil technician.

A sequência anual é criada com upsert que preserva o contador e adquire bloqueio exclusivo, bloqueada com lockForUpdate e
incrementada na mesma transação da abertura e do histórico. Formato:
`OS-2026-000001`. Há ainda unicidade no banco. O número não usa diretamente o ID
do equipamento ou da OS e não é aceito como entrada do formulário.

O customer_id da OS representa o cliente daquele atendimento e não acompanha
transferências futuras de propriedade do equipamento. A transferência não reescreve
OS anteriores nem seus orçamentos, fotos ou históricos. O ID do equipamento é preservado.

## Recebimento e fotografias

OrderReceipt confirma um único recebimento por OS. Exige condição física e funcional
e aceita acessórios, aparência e observações do cliente. Data e responsável vêm do servidor.

- Mínimo de 5, máximo de 20 imagens por recebimento.
- JPEG, PNG e WebP; até 10 MB por arquivo.
- Validação de imagem, MIME e tamanho, mais inspeção do cabeçalho real com getimagesize.
- Arquivos renomeados não são aceitos apenas pela extensão fornecida.
- Disco service_order_photos: storage/app/private/service-orders; visibility private,
  serve false. Não é criado link público.
- Diretórios separados por OS/recebimento e nomes aleatórios gerados pelo Laravel.
- Os bytes originais são preservados, sem recompressão ou sobrescrita.
- Registrados nome original, MIME, tamanho, usuário e descrição individual.
- captured_at fica nulo quando não há informação confiável; a data de envio não é
  apresentada como data comprovada da captura.
- Fotos confirmadas não podem ser substituídas ou removidas pela interface comum.
- Banco e histórico são transacionais. Se houver falha, os novos arquivos escritos
  por aquela operação são removidos; arquivos preexistentes não são apagados.
- Falhas físicas de disco ou indisponibilidade durante a compensação ainda exigem
  verificação operacional de possíveis arquivos órfãos. O filesystem não é um banco transacional.

A rota de arquivo verifica ServiceOrderPolicy::viewPhoto antes de ler o disco.
Serve inline ou download com nome de resposta seguro, MIME validado, nosniff,
Cache-Control privado sem armazenamento e Content-Security-Policy restritiva.
Não expõe caminhos físicos, URLs públicas permanentes ou nome interno de armazenamento.

A interface oferece seleção múltipla, prévias, descrições, remoção antes da confirmação
e contador. O campo de câmera usa accept=image/* e capture=environment. A câmera
depende do navegador e dispositivo; arquivos existentes continuam disponíveis como alternativa.
Sem JavaScript, o envio múltiplo continua funcionando; recursos de prévia e remoção
individual antes do envio dependem de JavaScript. Em falhas, arquivos devem ser selecionados novamente.

## Avaliação, orçamento e execução

Avaliações mantêm problema identificado, diagnóstico, causa, serviços, peças,
notas técnicas, data e autor. Não há edição destrutiva de versões anteriores.
O diagnóstico só é apresentado no portal se a avaliação estiver marcada customer_visible.
Notas técnicas não são publicadas junto com o diagnóstico.

OrderQuotes calcula todos os valores no servidor usando inteiros em centavos.
Não usa float. Entradas monetárias aceitam ponto decimal e até duas casas.
Quantidades são inteiras entre 1 e 1000; orçamento tem de 1 a 30 itens.
Desconto não pode superar o subtotal. Totais enviados pelo navegador são ignorados.
Versões e itens anteriores são preservados; não há gateway, estoque ou baixa financeira.

OrderQuotes::decide bloqueia a OS e a versão atual e revalida autorização,
estado, versão e decisão. Aprovação e rejeição duplicadas são recusadas.
Rejeição exige motivo; decisão presencial exige observação mesmo na aprovação.

Atividades, avaliações e controles são anexados, sem endpoints de edição/exclusão.
O autor sempre vem do usuário autenticado. Técnicos só registram operações em OS atribuídas.
Entrega e transições usam bloqueio da OS e histórico na mesma transação.

## Permissões

| Perfil | Consulta | Operações |
| --- | --- | --- |
| Admin | Todas | Abertura, recebimento, atribuição, avaliação, orçamento, decisão presencial, execução, qualidade, conclusão, entrega e cancelamento |
| Atendente | Todas | Abertura, recebimento/fotos, decisão presencial, liberação e entrega |
| Técnico | Somente atribuídas | Avaliação, diagnóstico, execução, qualidade e conclusão das atribuídas |
| Financeiro | Todas | Consulta de OS e orçamentos, sem escrita |
| Viewer | Todas | Somente consulta |
| Cliente | Somente OS vinculadas ao seu Customer | Consulta e decisão do orçamento atual no portal |

Abertura pode atribuir um técnico existente. Redistribuição posterior é exclusiva de admin.
Os grupos administrativos e de portal continuam separados por middleware.
Form Requests e Services aplicam Policies; esconder botões não é a autorização.

## Portal e privacidade

O portal usa o Customer relacionado ao usuário autenticado para filtrar as consultas.
Detalhes, decisões e arquivos também verificam propriedade no servidor.
Cliente sem Customer vinculado vê lista vazia e não recebe acesso por coincidência de IDs.

Exibe número/status, equipamento, relato, datas, histórico público de eventos,
diagnóstico disponibilizado, versões de orçamento, decisão atual e conclusão/entrega.
Fotos ficam ocultas por padrão; o recebimento permite disponibilizá-las explicitamente.

Não renderiza notas internas, observações iniciais administrativas, notas técnicas,
observações de atividades/qualidade ou notas internas do histórico.
O texto do orçamento é identificado na interface como disponível ao cliente.
O histórico público não inclui autores nem observações internas.

## Consultas e interface

Busca parametrizada por número, cliente ou equipamento, com escape de curingas.
Filtros de status, prioridade, técnico, intervalo de abertura e ordenação permitida.
Índices, filtros, datas e página são validados. Listagem de 15 registros, eager loading
e indicadores derivados da mesma consulta filtrada e do mesmo escopo de autorização.
Avaliações, versões, atividades, testes e histórico possuem paginações independentes.
As ações usam o último orçamento/teste real, sem depender da página de histórico selecionada.

Abertura oferece pesquisa limitada e seleção dinâmica dos equipamentos do cliente,
com alternativa GET sem JavaScript. A seleção é revalidada com bloqueio no servidor.
Telas reutilizam layouts, cards, badges, formulários, botões e paginação existentes.
A identidade visual global não foi modificada.

## Execução e limites do ambiente

O PHP local está configurado com upload_max_filesize=2M e post_max_size=8M.
Para receber efetivamente até 20 imagens de 10 MB, o servidor deve permitir ao menos
10M por arquivo e um corpo de requisição acima de 200 MB, incluindo metadados.
Nenhum .env, php.ini ou configuração global foi alterado por esta etapa.

Exemplo de servidor local com limites adequados, executado na raiz do projeto:

```powershell
php -d upload_max_filesize=10M -d post_max_size=220M -d max_file_uploads=20 -S 127.0.0.1:8000 -t public
```

Use uma porta livre; não execute dois servidores na mesma porta.
Em produção, configure os limites equivalentes do PHP e do servidor HTTP/proxy,
além de espaço em disco, permissões e política de backup dos originais privados.
O servidor embutido do PHP é apenas para desenvolvimento.

Outros comandos:

```powershell
php artisan migrate
npm run build
php artisan view:cache
php vendor/bin/pint --test
```

Use o comando de PHPUnit com SQLite em memória documentado no README neste ambiente.
Não rode migrate:fresh, refresh ou testes destrutivos no MySQL principal.

## Testes e revisão

Resultado final desta etapa: 160 testes e 1.113 asserções aprovados, incluindo
35 cenários novos. Build do Vite, compilação Blade, Laravel Pint e git diff --check
aprovados. A migration foi aplicada no MySQL e as dez tabelas foram conferidas,
incluindo chaves estrangeiras e índices únicos. Nenhum dado de demonstração foi
inserido no banco principal; os dados anteriores foram comparados por hashes e preservados.
O .env e todas as migrations anteriores permaneceram inalterados.

Arquivo: tests/Feature/ServiceOrderManagementTest.php.
Os testes recusam qualquer banco que não seja SQLite em memória antes de migrar.
O disco de fotos é substituído por Storage::fake.

Cobertura: abertura/número único/histórico, cliente/equipamento inativos, propriedade,
perfis, atribuição, fotos mínimas, SVG/arquivo renomeado/limite de tamanho, originais,
autorização de arquivo e download, rollback de abertura/recebimento/decisão/transição/entrega,
limpeza de arquivos novos, avaliações, versões, centavos exatos, rejeição de versão antiga,
decisões duplicadas, execução sem aprovação, atividades e autores, qualidade por ciclo,
conclusão sem solução, entrega antecipada/duplicada, cancelamento justificado, devolução
sem reparo, CSRF, filtros, indicadores, paginação, eager loading e isolamento do portal.

Revisão no Chrome: desktop e viewport real de 390px, listagem, abertura, detalhes,
recebimento e portal. Conferidos seleção dinâmica de equipamentos, itens de orçamento,
cinco prévias com descrições e remoção antes da confirmação. Sem overflow horizontal da página.
Fixtures e SQLite de revisão ficaram em diretório temporário externo ao repositório.
Nenhum dado fictício foi inserido automaticamente no MySQL principal.
O navegador e o servidor temporários foram encerrados após a revisão.

As condições de corrida são protegidas com transações, bloqueios e restrições do banco.
Os testes funcionais usam SQLite. A auditoria complementar também executa processos
e conexões independentes contra InnoDB em banco isolado. O servidor disponível é
MariaDB 10.4.32; repetir contra a versão exata do MySQL de produção antes de operar em escala.
Consulte [a auditoria complementar](service-order-audit.md), incluindo a correção
da rota genérica de armazenamento e os requisitos de upload em produção.

## Inventário da entrega

Criados:
- app/Enums/ServiceOrder{Status,Priority,Type}.php.
- app/Models/ServiceOrder.php e ServiceOrder{Receipt,Photo,Assessment,Quote,QuoteItem,WorkLog,QualityCheck,StatusHistory}.php.
- app/Services/ServiceOrders/{OrderWorkflow,OrderReceipt,OrderQuotes}.php.
- app/Policies/ServiceOrderPolicy.php e app/Rules/SafeServiceOrderPhoto.php.
- app/Http/Requests/ServiceOrders/{OrderInputRequest,OrderIndexRequest,OrderStoreRequest,OrderActionRequest}.php.
- app/Http/Controllers/{Admin/ServiceOrderController,Portal/ServiceOrderController,ServiceOrderPhotoController}.php.
- app/Support/ServiceOrderQueries.php e a migration indicada acima.
- resources/views/admin/service-orders/{layout,index,create,show,receipt}.blade.php.
- resources/views/customer/service-orders/{layout,index,show}.blade.php.
- resources/views/components/service-orders/{input,status,table,timeline,photos,quote,decision,actions,assessment-section,quote-form,work-section}.blade.php.
- resources/js/modules/service-orders.js, tests/Feature/ServiceOrderManagementTest.php e este documento.

Modificados:
- app/Models/{Customer,Equipment,User}.php para relacionamentos inversos.
- app/Providers/AppServiceProvider.php, app/Support/AdminNavigation.php e routes/web.php.
- config/filesystems.php para o disco privado dedicado.
- resources/js/app.js para inicializar o módulo.
- resources/views/components/forms/model-field.blade.php para IDs opcionais compatíveis.
- resources/views/customer/dashboard.blade.php e README.md para acessos/documentação.
- public/build gerado pelo Vite, ignorado pelo Git.

Sem novas dependências, sem push e sem módulos de estoque, financeiro ou relatórios.
As alterações desta etapa permanecem sem commit para avaliação. O commit inicial
6f16304 foi preservado; o repositório continua sem remoto. A revisão dos arquivos
versionáveis não identificou credenciais reais. .env, fotos privadas e bancos locais
continuam ignorados, incluindo equipment-review-20261208.sqlite.
