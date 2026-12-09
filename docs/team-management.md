# Gestão de Usuários, Funcionários e Técnicos — etapa 12

Implementação em 08/12/2026. Entrada: `/admin/team`. A área administrativa mantém
Blade, Tailwind 4, Vite, componentes Dark SaaS e navegação horizontal. Não há sidebar.
Nenhuma dependência foi instalada. Não há folha, ponto, dados trabalhistas sensíveis
ou módulo de RH nesta etapa.

## Arquitetura e responsabilidades

`User` continua responsável por autenticação, nome, e-mail, telefone e perfil.
Esses dados não foram duplicados em `employees`. `Employee` reúne os dados profissionais.
`TechnicianProfile` complementa o funcionário; especialidades são registros configuráveis
em relacionamento muitos-para-muitos, sem enum ou lista fechada de áreas técnicas.

`TeamController` e `TeamRequest` apresentam e validam o módulo. `EmployeePolicy`
autoriza as ações de equipe. `TeamService` grava usuários/cadastros e sua auditoria.
`TeamAssignments` é a única operação de atribuição utilizada pelo workflow existente,
tanto na abertura da OS quanto em transferências posteriores. `TeamQueries` concentra
consultas de diretório, carga e histórico. Não foi criado outro workflow operacional.

`EnsureAccountActive` verifica contas em todas as requisições web com sessão.
A entrada técnica em `/admin/dashboard` reutiliza o layout existente e mostra apenas
as próprias OS ativas, com atalhos para avaliação, execução, qualidade e conclusão.

## Migrations, tabelas e relações

Novas migrations, ambas aplicadas:

1. `2026_12_08_000013_create_team_tables.php`: estrutura, campos de acesso e referências de legado.
2. `2026_12_08_000014_enforce_assignment_active_key.php`: reforço explícito da chave ativa,
   pois CHECK SQL aceita UNKNOWN quando uma comparação envolve NULL. Essa correção
   é incremental e não reescreve a migration já aplicada.

| Tabela/campos | Responsabilidade |
| --- | --- |
| `users.is_active`, `users.access_version` | Situação de acesso e versão para revogar sessões antigas |
| `service_orders.assignment_version` | Controle otimista contra atribuições concorrentes obsoletas |
| `employees` | user_id único, código único, celular profissional opcional, cargo, departamento, ingresso opcional, notas, situação e timestamps |
| `technician_profiles` | employee_id único, descrição técnica, capacidade opcional, disponibilidade, notas e timestamps |
| `technical_specialties` | Nome/chave normalizada únicos, descrição, situação e timestamps |
| `technician_specialty` | Pivot com PK composta e FKs restritivas |
| `service_order_assignments` | OS, técnico anterior/novo, responsável, início/fim, motivo, exceção de disponibilidade, origem e chave ativa única |
| `team_histories` | Usuário, responsável, evento, motivo, snapshot profissional/de acesso e instante |
| `team_security_locks` | Linha de coordenação `accounts` para alterações administrativas concorrentes |

Relações: User hasOne Employee; Employee belongsTo User e hasOne TechnicianProfile;
TechnicianProfile belongsToMany TechnicalSpecialty; ServiceOrder hasMany
ServiceOrderAssignment. Uma atribuição referencia OS, técnico anterior, novo técnico
e usuário que a registrou. TeamHistory referencia o usuário alterado e o responsável.
Todas as FKs novas preservam registros associados com restrictOnDelete.

Não existem endpoints de exclusão de usuários, funcionários, perfis, especialidades
ou históricos. Registros profissionais e técnicos permanecem quando o acesso é
inativado ou o perfil de usuário é alterado.

## Preservação de contas e vínculos existentes

A migration cria uma referência profissional para cada conta interna já existente,
com código `USR-ID` preenchido com zeros. Usa os dados reais de User e deixa cargo,
departamento, ingresso e demais informações desconhecidas sem preenchimento.
Para técnicos existentes cria o complemento com disponibilidade inicial compatível
com o comportamento anterior, sem inventar especialidades ou capacidade.

Para OS com responsável conhecido, registra uma referência desse vínculo. Não
inventa o administrador que fez a atribuição: `assigned_by` fica nulo. O instante
de abertura da OS é apenas uma referência, e a observação informa expressamente
que não comprova a data real da atribuição. Eventos antigos de status continuam intactos.

O banco principal não recebeu funcionários, clientes, técnicos, especialidades ou OS
fictícios. As referências de implantação correspondem exclusivamente a contas/vínculos
reais existentes. A linha de coordenação é configuração técnica, não dado de demonstração.

Foram comparadas imediatamente antes/depois da primeira migration as contagens e
hashes das colunas preexistentes em **24 tabelas** (inclusive usuários, OS, catálogos,
estoque e financeiro). Permaneceram iguais. Os campos novos são aditivos.
Nenhuma migration anterior à etapa foi alterada; `.env` e configurações do banco
foram preservados.

## Contas internas e autenticação

Somente administrador cria/edita funcionários e contas internas. Perfis aceitos:
admin, attendant, technician, finance e viewer. Customer permanece exclusivo do
cadastro público; o módulo não converte cliente em funcionário nem funcionário em cliente.
As telas de usuário podem consultar clientes, mas sua edição/conversão é bloqueada.
Os campos sensíveis de perfil/situação não foram adicionados ao fillable público de User.

O administrador não altera o próprio perfil. O último administrador com conta e
cadastro profissional ativos não pode ser inativado, suspenso ou removido do acesso.
Alterações administrativas usam transação, linha de coordenação bloqueada e releitura
do ator/usuário. A contagem final de administradores ativos é conferida antes do commit.

Estado profissional: `active`, `inactive` ou `suspended`. Estado da conta é independente.
O acesso requer conta ativa e cadastro profissional ativo, quando houver. O estado
`is_available=false` do técnico limita novas atribuições; não impede login ou consulta
às OS antigas enquanto a conta e o cadastro profissional continuarem ativos.

Login continua usando o guard e o fluxo existentes, com `attemptWhen` para recusar
contas inativas sem revelar se o e-mail existe. Não houve alteração de destinos de
autenticação, senhas de usuários existentes ou regras de cadastro público.

Alterar perfil, e-mail, situação da conta ou situação profissional incrementa
`access_version`, renova remember_token e invalida tokens pendentes de redefinição.
Sessões persistidas em banco são revogadas. Para outros drivers, a versão guardada
na sessão é comparada em cada requisição com o registro atual; reativar a conta não
ressuscita uma sessão antiga. Sessões de legado usam versão inicial 1. Novas sessões
legítimas via remember-me recebem a versão atual depois de validar o token vigente.

## Senhas e redefinição segura

Não existe campo para consultar senha atual nem senha padrão compartilhada.
Uma nova conta interna recebe segredo aleatório de 48 caracteres, imediatamente
processado pelo cast hashed e nunca exibido ou registrado no histórico.

O administrador solicita o link pelo Password Broker já existente. O funcionário
estabelece sua senha no formulário de redefinição existente, com expiração, confirmação,
hash e revogação de sessões já implementados. O pedido administrativo exige confirmação,
motivo, conta interna ativa e sofre throttle. A auditoria registra o pedido sem token,
hash de senha ou conteúdo sensível de transporte.

Transportes `log`/`array` ou ausentes não enviam links administrativos: retornam
orientação para configurar e-mail seguro, sem escrever tokens em logs. É necessário
SMTP ou outro transporte real antes de distribuir acessos. Nenhum e-mail real foi
enviado nesta implementação; os testes utilizam Notification::fake.

## Técnicos e especialidades

O formulário de funcionário contém a seção técnica. Um novo técnico precisa de
especialidades ativas válidas; IDs repetidos, inexistentes ou inativos são rejeitados.
Capacidade aceita inteiros positivos até 1.000 e pode ficar vazia, sem valor fictício.
Disponibilidade é explícita. Especialidades são criadas/editadas/inativadas por admin.
Não foi necessário seeder: as áreas reais devem ser cadastradas pela empresa.

Especialidades inativas continuam vinculadas e visíveis nos perfis existentes. Novas
seleções/edições técnicas exigem especialidades ativas; o cadastro não elimina histórico
de técnicos quando um perfil deixa de ser technician. Para retirar esse perfil, é
necessário transferir antes as OS ativas. A consulta é uma leitura bloqueante atual,
evitando snapshot antigo do REPEATABLE READ diante de uma atribuição concorrente.

## Atribuição, transferência e histórico

Admin e attendant atribuem/transferem; somente admin retira uma atribuição. Technician,
finance, viewer e customer não escrevem atribuições. O atendente não pode usar exceção
de disponibilidade. A abertura da OS também passa pelo mesmo serviço de atribuição.

A operação bloqueia OS, relê e autoriza o ator, bloqueia usuário técnico, funcionário
e perfil e valida novamente os estados atuais. Requer perfil technician, conta e
cadastro profissional ativos. Não se atribui OS entregue/cancelada. Uma atribuição
igual à atual é rejeitada para não gerar eventos sem alteração.

Se indisponível, somente admin pode continuar, com checkbox explícito e justificativa
própria, além do motivo normal. O evento armazena responsável, instante, motivo e flag
da exceção. Técnicos inativos não são liberados por essa exceção.

Cada formulário envia `assignment_version`. Se outra operação já alterou a OS, a
versão é rejeitada e a tela deve ser atualizada. Chamadas internas antigas ao workflow
usam a versão do objeto carregado antes do bloqueio, sem permitir sobrescrita silenciosa.

Na transação: encerra o intervalo anterior, limpa sua chave ativa, atualiza somente
responsável/versão da OS, cria novo registro e mantém o evento operacional já usado.
Remoção cria evento com novo técnico nulo e intervalo encerrado no mesmo instante.
Cliente, equipamento, orçamento e demais dados da OS não são alterados pela transferência.

O índice único e o CHECK da chave ativa impedem intervalos correntes conflitantes,
inclusive o caso de chave nula. Triggers impedem exclusão e alteração do conteúdo
histórico; apenas o encerramento único de um intervalo aberto é permitido pelo banco.
TeamHistory é imutável por UPDATE/DELETE. Correções de responsável são novos eventos.

Inativar técnico com trabalho pendente preserva as OS e o histórico. Não existe
transferência automática ou escolha fictícia de outro responsável. Admin/atendente
identifica as pendências no painel e redistribui o trabalho.

## Matriz de acesso

| Perfil | Equipe/cadastros | Atribuições | Acesso operacional |
| --- | --- | --- | --- |
| admin | Completo; usuários, profissionais, técnicos, especialidades e auditoria | Atribui, transfere, retira e autoriza exceção | Mantém permissões anteriores |
| attendant | Dashboard, diretório operacional, carga e especialidades em consulta; sem contatos/notas profissionais privados | Atribui e transfere, sem retirar ou excepcionar | Mantém atendimento/recebimento/entrega existentes |
| viewer | Diretório/carga/especialidades/histórico de atribuição em leitura; sem gestão de usuários ou notas privadas | Somente leitura | Mantém consultas anteriores |
| finance | Sem diretório ou gestão de equipe | Sem escrita; identifica o responsável nas OS que já pode consultar | Financeiro preservado |
| technician | Sem diretório de outros funcionários | Não atribui nem altera o responsável | Somente suas OS, avaliação, execução, qualidade e conclusão existentes |
| customer | Sem equipe administrativa ou atribuições internas | Nenhuma | Portal próprio preservado |

Policies, Form Requests, middleware e services aplicam essas regras no servidor.
O técnico não recebe a lista de outros técnicos nos filtros/tela da OS. A linha do
tempo interna de atribuições não é enviada ao portal nem à área técnica. Eventos
de orçamento/decisão e notas de redistribuição são filtrados do histórico técnico.

Além do financeiro já bloqueado, os catálogos mantêm leitura técnica de nomes,
descrições e especificações, com projeção de colunas no servidor que exclui preços
e custos. As respectivas colunas e detalhes monetários não são renderizados ao técnico.
Permissões de escrita de estoque, financeiro e workflow continuam as existentes.

Respostas 403/404 da equipe em JSON são genéricas. Falhas SQL em rotas de equipe
não retornam SQL/bindings/trace; o log contém apenas texto fixo e classe da exceção.
Históricos administrativos não armazenam senhas ou tokens. CSRF, escaping Blade e
mecanismos existentes de autenticação/sessão foram mantidos.

## Dashboard e carga de trabalho

Dashboard admin/atendente: funcionários ativos, técnicos ativos/disponíveis/indisponíveis,
OS ativas atribuídas/sem técnico, distribuição atual e dez atribuições recentes.
Cada funcionário e OS pode ser consultado conforme a permissão.

Carga considera o responsável atual em service_orders. Exclui `completed`,
`ready_for_delivery`, `delivered` e `cancelled` do trabalho técnico ativo. Conta
avaliação, execução, qualidade/aguardando conclusão e atraso. Atraso requer
`estimated_completion_at` efetivamente cadastrado e anterior ao instante atual.
OS sem previsão não recebe prazo inventado.

Filtros: técnico, especialidade, disponibilidade e período de abertura da OS. Os
indicadores representam a situação atual das OS criadas no período, não um balanço
histórico de ocupação. Capacidade é referência visual, não limite automático de agenda.
Consultas usam agregações no banco, índice existente `(assigned_technician_id,status)`,
eager loading e paginação; não consultam uma OS por item da listagem.

Usuários: busca literal por nome/e-mail, perfil, situação da conta, ordenação por
nome/novos/antigos e páginas. Funcionários: busca por nome/e-mail/código, perfil,
situação profissional e ordenação por código/novos/antigos. IDs, datas, páginas e
ordenações passam por regras fechadas. Não há SQL dinâmico com nomes vindos do usuário.

## Execução e verificação

Na raiz da aplicação:

```powershell
php artisan migrate --force
npm run build
php artisan view:cache
php vendor/bin/pint --test
php artisan route:list --path=team
git diff --check
```

As duas migrations já foram aplicadas. Não há seeder necessário nesta etapa, nem
necessidade de executar o DatabaseSeeder de exemplo. Configure as especialidades
reais pela interface e complete as referências profissionais dos usuários existentes.

Suíte SQLite isolada, com guarda contra utilização do banco principal:

```powershell
& 'C:/xampp/php/php-8.3.33-extracted/php.exe' -c C:/xampp/php/php.ini -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

Utiliza o runtime já existente com dependências SQLite funcionais. Nenhum PHP novo
foi instalado. UserFactory cria cadastros profissionais coerentes para fixtures
internas; adapta a criação ao schema legado usado nos testes de migração. O helper
antigo dos testes de OS passou a enviar a versão de atribuição obrigatória, sem
remover ou enfraquecer as assertions anteriores.

`TeamManagementTest`: 29 casos incluindo os data providers. Cobre cadastro, edição,
código/e-mail únicos, conversão proibida de clientes, próprio perfil, último admin,
login inativo/suspenso, revogação de sessões, reativação, técnicos/especialidades,
disponibilidade/exceção, atribuição inicial/transferência/retirada, versão obsoleta,
rollback, imutabilidade, chave ativa nula, perfil com trabalho pendente, carga real,
OS encerradas, área técnica, seis perfis, filtros, renderização, redefinição segura
e exclusão de preços/custos da leitura técnica no servidor.

Suíte da implementação inicial: **298 testes e 1.981 assertions aprovados**, incluindo os módulos
anteriores. Vite, Blade, Pint, rotas e diff check também foram verificados.

### Concorrência real

```powershell
php tests/Integration/mysql-concurrency.php --run-isolated
```

Banco comprovado: **MariaDB 10.4.32, InnoDB, REPEATABLE READ**. O runner mantém os
ensaios anteriores de OS, estoque e financeiro e usa processos/conexões independentes.
O coordenador observa os dois workers em LOCK WAIT antes de liberar a linha bloqueada.
Cria e remove somente schema aleatório `os_audit_*`, sem usar dados principais.

| Novo ensaio | Resultado |
| --- | --- |
| Duas atribuições da mesma versão | Uma confirma; a outra recebe conflito de versão |
| Transferência contra retirada | Uma confirma; histórico/intervalo corrente permanecem consistentes |
| Atribuição contra inativação | Ordem serial válida; conta inativa não aceita atribuições posteriores |
| Atribuição contra retirada do perfil técnico | Não deixa trabalho ativo vinculado a usuário sem perfil técnico |
| Inativação simultânea dos dois últimos admins | Um permanece ativo; a segunda operação reverte |

Cinco disputas novas, dez workers; runner completo: 23 disputas e 50 workers. Também
passaram falha de trigger com rollback de responsável/versão/intervalo, bloqueio de
alteração histórica, migração de dados legados e rollback incremental das duas migrations.
O schema isolado foi removido ao terminar. SQLite não é utilizado como prova de
concorrência MariaDB. Oracle MySQL 8 e carga prolongada não foram validados neste ambiente.

### Revisão visual

Chrome headless/CDP com fixtures exclusivamente no SQLite externo de revisão.
Foram verificadas 13 rotas em 1440 px e 390 px: 26 respostas 200, sem erros JavaScript
ou overflow horizontal do documento. Tabelas mantêm rolagem interna. Inclui painel,
diretório, cadastro, edição técnica, detalhes profissional/usuário, usuários,
especialidades, carga, histórico, atribuição, OS integrada e dashboard técnico.
Capturas de dashboard desktop, cadastro mobile e operação técnica mobile foram
inspecionadas visualmente. Artefatos em diretório temporário externo
`service-order-review-TMrtYX`, sem arquivos de revisão no repositório.

## Arquivos criados

32 arquivos, incluindo este documento:

```text
app/
  Http/Controllers/Admin/TeamController.php
  Http/Middleware/EnsureAccountActive.php
  Http/Requests/Team/TeamRequest.php
  Models/Employee.php
  Models/TechnicianProfile.php
  Models/TechnicalSpecialty.php
  Models/ServiceOrderAssignment.php
  Models/TeamHistory.php
  Policies/EmployeePolicy.php
  Services/Team/TeamService.php
  Services/Team/TeamAssignments.php
  Support/TeamQueries.php
database/migrations/
  2026_12_08_000013_create_team_tables.php
  2026_12_08_000014_enforce_assignment_active_key.php
resources/views/
  admin/team/
    layout.blade.php
    dashboard.blade.php
    employees.blade.php
    form.blade.php
    show.blade.php
    users.blade.php
    user.blade.php
    specialties.blade.php
    workload.blade.php
    assignments.blade.php
    assignment.blade.php
    technician.blade.php
  components/team/
    workload-table.blade.php
    assignments.blade.php
    assignment-form.blade.php
    history.blade.php
tests/Feature/TeamManagementTest.php
docs/team-management.md
```

## Arquivos existentes adaptados

25 arquivos desta etapa, além das alterações pendentes anteriores preservadas:

| Arquivo | Motivo |
| --- | --- |
| `README.md` | Descrição e documentação do módulo |
| `app/Models/User.php` | Relação profissional, casts e elegibilidade de acesso |
| `app/Models/ServiceOrder.php` | Histórico de atribuições |
| `app/Providers/AppServiceProvider.php` | Policy de equipe |
| `app/Support/AdminNavigation.php` | Item de equipe conforme permissão |
| `app/Support/Catalog.php` | Colunas permitidas à leitura técnica |
| `bootstrap/app.php` | Middleware de conta ativa e erros protegidos |
| `routes/web.php` | 16 rotas de equipe |
| `app/Http/Controllers/Auth/SessionController.php` | Recusa de inativos e versão da sessão |
| `app/Http/Controllers/DashboardController.php` | Operação própria do técnico |
| `app/Http/Controllers/Admin/ServiceOrderController.php` | Escopo de técnicos, histórico interno e atribuições |
| `app/Http/Controllers/Portal/ServiceOrderController.php` | Exclui atribuições internas do portal |
| `app/Http/Controllers/Admin/CatalogItemController.php` | Projeção sem valores monetários para técnico |
| `app/Http/Requests/ServiceOrders/OrderActionRequest.php` | Versão, motivo, exceção e autorização de retirada |
| `app/Http/Requests/ServiceOrders/OrderStoreRequest.php` | Atribuição inicial com mesmas regras |
| `app/Services/ServiceOrders/OrderWorkflow.php` | Delega atribuição ao serviço único |
| `app/Policies/ServiceOrderPolicy.php` | Permite atribuição/transferência por atendente |
| `database/factories/UserFactory.php` | Fixtures profissionais e compatibilidade com schema legado |
| `resources/views/admin/dashboard.blade.php` | Área técnica com dados reais |
| `resources/views/admin/catalogs/index.blade.php` | Exclui coluna de preço para técnico |
| `resources/views/admin/catalogs/show.blade.php` | Exclui preços/custos para técnico |
| `resources/views/admin/service-orders/show.blade.php` | Linha do tempo das atribuições |
| `resources/views/components/service-orders/actions.blade.php` | Formulário comum e link de atribuição |
| `tests/Feature/ServiceOrderManagementTest.php` | Payload compatível com controle de versão |
| `tests/Integration/mysql-concurrency.php` | Novas disputas e verificações MariaDB |

## Limitações e preparação de produção

- Configurar transporte real de e-mail/HTTPS antes de distribuir acessos; por segurança
  não há envio de links por log ou entrega de senha temporária em tela.
- Completar os dados profissionais reais e cadastrar especialidades. Dados desconhecidos
  de contas antigas permanecem vazios; não equivalem a admissões inventadas.
- Capacidade é informativa, sem agenda, turnos, férias, escala, folha ou controle de ponto.
- A inativação preserva trabalho pendente e exige redistribuição humana; não escolhe
  automaticamente um técnico nem altera o status operacional das OS.
- O período da carga filtra abertura de OS; não reconstrói retrospectivamente a carga
  exata de um técnico em qualquer instante passado.
- O fuso UTC já usado pelo projeto foi preservado. Definir o fuso operacional em
  homologação e planejar conversões históricas antes de qualquer troca.
- Homologar no banco/versão de destino, manter InnoDB, permissões de migration para
  triggers e backups/restauração coordenados. Runtime não deve desativar constraints.
- Como em outros módulos, manter APP_DEBUG=false, HTTPS e sessão segura em produção.
- O bootstrap excepcional de recuperação administrativa por acesso direto ao banco/CLI
  não é uma funcionalidade nova da interface. Não há exclusão física ou autoadministração
  de perfis por funcionários.

## Git e encerramento

Nenhum staging, commit, push ou remoto foi criado. O último commit permanece
`6f16304`. Alterações das etapas anteriores foram preservadas. Estado global final:
185 arquivos pendentes na entrega inicial, sendo 16 rastreados modificados e 169 não rastreados, incluindo
todos os módulos anteriores. Arquivos privados, SQLite e artefatos de revisão continuam
fora dos commits. O SQLite antigo de revisão de equipamentos não foi removido/reutilizado.

Etapa entregue para revisão. Não iniciar novos módulos sem nova solicitação.

## Correções dos três achados da auditoria

Revisão de 08/12/2026, restrita à segurança dos links de senha, rastreabilidade
do pedido e isolamento do filtro de responsáveis do estoque. Não há novas tabelas,
migrations ou dependências. Nenhuma migration foi executada no banco principal.

### 1. Transporte de redefinição sem caminho para logs

**Causa:** a validação anterior examinava somente o transporte principal. `failover`
ou `roundrobin` podiam conter um `log` em outro nível. Além disso, o logger padrão
dos transportes compostos Symfony pode receber exceções SMTP com conteúdo sensível.

`PasswordResetMailer` valida recursivamente a configuração efetiva, incluindo aliases,
filhos aninhados e overrides de URL, da mesma maneira que o Laravel resolve o driver.
`log`, `array`, drivers desconhecidos, referências ausentes, ciclos, listas vazias,
árvores excessivamente profundas e adulteração do mailer reservado são rejeitados.
Drivers-folha permitidos: SMTP, sendmail, SES/SES v2, Postmark, Resend e Mailgun.
Novos drivers exigem revisão explícita, não recebem permissão automaticamente.

O mailer reservado `password_reset` usa `secure_password_reset`. A mensagem continua
sendo a notificação ResetPassword do Laravel, com a mesma URL, expiração, hash,
validação de senha e consumo único do token. Os transportes são construídos para
essa finalidade; os compostos usam NullLogger. O transporte efetivamente construído
também é inspecionado para rejeitar LogTransport, ArrayTransport e compostos ocultos
sob uma configuração de folha. A instância dedicada é reconstruída em cada pedido,
evitando configuração antiga em cache.

A origem padrão é `mail.default`, depois de validada. Pode-se definir em config/mail.php:

```php
'password_reset_source' => 'smtp',
```

Isso permite manter, por exemplo, `smtp → log` para mensagens comuns, usando somente
SMTP para links de senha. O default e os demais mailers não são reconfigurados pelo
fluxo. Também são permitidos failover/roundrobin dedicados com todos os ramos seguros.
O modo legado `mail.driver` não é aceito para esse envio; deve-se usar configuração
explícita de mailers. Nenhum segredo é necessário no código: credenciais permanecem
nas configurações de ambiente existentes, que não foram alteradas nesta correção.

A validação ocorre antes da emissão do token. Configuração insegura não inicia
tentativa de envio, não cria token e retorna mensagem segura. A proteção foi aplicada
ao pedido administrativo e ao formulário público para não manter um segundo caminho
desprotegido para o mesmo link.

### 2. Responsáveis conforme o escopo operacional do técnico

**Causa:** a consulta dos registros era limitada por OS, mas a lista do filtro ainda
buscava todos os usuários internos.

`StockQueries::responsibleUsers` centraliza as opções autorizadas. Para technician,
inclui somente o próprio usuário e responsáveis por movimentações que ele já pode
consultar: OS atualmente atribuídas a ele e movimentações manuais compartilhadas
do estoque, cuja consulta já era permitida. A autoria histórica de uma movimentação
de OS transferida é vínculo operacional legítimo; não libera acesso às demais OS
do mesmo autor.

A consulta retorna apenas id e name. `StockIndexRequest` utiliza a mesma subconsulta
para validar performed_by; IDs inexistentes ou fora do escopo são rejeitados, inclusive
quando digitados diretamente na URL. A busca das movimentações continua aplicando
o escopo de OS independentemente desse filtro. A interface identifica o responsável
como autorizado. Admin, finance e os demais perfis mantêm os filtros anteriores;
customer continua sem acesso à rota.

### 3. Solicitação e resultado do envio rastreáveis

**Causa:** a notificação era enviada antes do primeiro evento de auditoria. Falha
nesse evento deixava um link válido enviado sem registro correspondente.

`PasswordResetRequests` agora executa o fluxo comum das duas entradas:

1. Valida a configuração segura do mailer.
2. Persiste `password_reset_requested`, com referência UUID e origem admin/public,
   antes de emitir token ou enviar notificação. Se falhar, nenhum envio começa.
3. Bloqueia a conta, relê sua elegibilidade e usa o Password Broker padrão, mantendo
   seu throttle. Todos os pedidos da aplicação compartilham esse bloqueio.
4. Após retorno do transporte, grava `password_reset_sent`. O estado significa
   aceitação pelo transporte, não comprovação de chegada à caixa do destinatário.
5. Se houver falha, preserva a solicitação e registra `password_reset_failed`, com
   resultado controlado: envio não iniciado, não confirmado ou aceito com falha de
   persistência do resultado. Não apresenta confirmação administrativa de sucesso.

A solicitação inicial usa sua própria transação e é confirmada antes da etapa de
envio. A etapa seguinte não possui retry automático: repetir uma transação após SMTP
aceitar a mensagem poderia duplicar e-mails. A transação protege o token e o registro
de resultado; **não desfaz o e-mail**. Se o resultado falhar depois do envio, o e-mail
pode chegar com um novo link inválido, e a auditoria registra essa condição.

O rollback elimina o novo token do banco; há também compensação condicional por
token, sob bloqueio da conta, para resultado de commit ambíguo. Ela não apaga um
token mais novo de outro pedido. Um link anterior legítimo pode permanecer válido
se a nova operação reverter; ele não é um token abandonado da operação malsucedida.

Se o banco continuar indisponível e nem o evento de falha puder ser gravado, o evento
inicial permanece pendente. Um diagnóstico contém somente referência UUID e código
fixo de estado, sem exceção, conteúdo SMTP, token, derivado do token ou URL completa.
O mesmo cuidado vale para falha de compensação. Esses estados exigem conciliação
operacional; não se promete atomicidade entre banco e servidor de e-mail.

As rotas atuais chamam o serviço fora de transações externas de negócio. Esse contrato
deve ser preservado: envolver todo o fluxo em outra transação impediria a confirmação
independente do evento inicial. Durante o envio síncrono, a conta permanece bloqueada;
é importante configurar timeouts adequados de SMTP em produção.

O formulário público mantém texto condicional idêntico para endereço inexistente,
conta inapta, throttle, envio aceito ou falha individual. Não promete entrega nem
revela existência da conta. Mantém também o tempo mínimo do Timebox para endereços
desconhecidos. Erro global de configuração é apresentado igualmente para todos.
O painel administrativo mostra os estados registrados e a referência de auditoria.

### Regressões e verificações desta correção

Novos arquivos:

```text
app/Services/Auth/PasswordResetMailer.php
app/Services/Auth/PasswordResetRequests.php
tests/Feature/PasswordResetSecurityTest.php
tests/Feature/StockResponsibleIsolationTest.php
```

Arquivos existentes alterados:

```text
app/Services/Team/TeamService.php
app/Http/Controllers/Auth/PasswordController.php
app/Providers/AppServiceProvider.php
config/mail.php
app/Support/StockQueries.php
app/Http/Requests/Stock/StockIndexRequest.php
app/Http/Controllers/Admin/StockController.php
resources/views/admin/stock/movements.blade.php
resources/views/components/team/history.blade.php
tests/Feature/AuthenticationTest.php
docs/team-management.md
```

O teste existente de renderização da notificação passou a declarar SMTP seguro na
fixture; suas assertions de URL e texto foram preservadas. Não foram removidos testes
ou relaxadas verificações de autorização.

As duas novas classes executam **25 casos/224 assertions**: log direto e por alias,
SMTP falho com fallback para log, failover aninhado, roundrobin com log, ciclos,
filhos ausentes, árvore vazia, driver futuro, URL com override inseguro, mailer reservado
adulterado, SMTP seguro, composição segura com falha parcial e exceção contendo corpo
da mensagem, origem dedicada sem alterar outros mailers, runtime disfarçado de log,
revalidação após cache, falhas de auditoria inicial/resultado/ambos os resultados,
token invalidado, resposta pública genérica e isolamento de responsáveis.

No estoque, os testes exercitam técnico na listagem, colega sem vínculo, autor com
histórico autorizado, URL manual, filtro combinado com OS de outro técnico, admin,
finance e bloqueio de customer. Conferem também a projeção somente id/name e ausência
de valores financeiros na página.

Resultado da suíte completa após a correção: **323 testes/2.205 assertions aprovados**.
Execução por `php artisan test --do-not-cache-result`, com SQLite em memória e runtime
PHP já existente; a configuração temporária de extensões fica fora do projeto.
Build Vite, Pint em modo teste, listagem de rotas e git diff --check aprovados.

O runner existente MariaDB/InnoDB foi reexecutado exclusivamente em schema os_audit_*
temporário e passou: 23 disputas/50 workers dos módulos anteriores. O banco isolado
foi removido. Nenhuma migration foi aplicada ao banco principal. Os novos cenários
de envio/auditoria foram exercitados com transporte controlado e SQLite em memória,
sem e-mail real ou uso do transporte de log para armazenar links.

### Limitações restantes

- Aceitação SMTP não comprova entrega final; notificações de bounce/entrega não foram
  adicionadas nesta correção.
- Falha prolongada do banco ou queda abrupta do processo pode deixar uma solicitação
  sem evento final. A referência inicial e os diagnósticos seguros apoiam conciliação.
- Não há outbox/worker de reconciliação novo; isso seria outro escopo.
- Configurações e extensões de transporte devem permanecer sob controle administrativo.
  Novos drivers exigem revisão; o guard não autoriza código arbitrário de terceiros.
- A configuração SMTP real, timeouts, infraestrutura de logs e autenticação do provedor
  devem ser homologados antes de produção. `.env` não foi modificado.
- Nenhum staging, commit ou push foi realizado; todas as alterações anteriores foram
  preservadas. Não foram criados dados de demonstração no banco principal.
