# Controle de Serviços

Aplicação Laravel 13, PHP 8.3+, Blade, Tailwind CSS 4 e Vite.
A aplicação possui autenticação, controle de acesso e gestão de clientes e equipamentos para uma única empresa.
Não há multitenancy. Os módulos atuais abrangem Clientes, Equipamentos, Ordens de Serviço, Serviços e Produtos, Controle de Estoque, Gestão Financeira e Gestão da Equipe.

## Executar

Na raiz do projeto:

```powershell
composer install
npm ci
php artisan migrate
php artisan serve
```

Em outro terminal, use `npm run dev`. Para gerar assets de produção, use `npm run build`.
As configurações existentes de banco e e-mail são respeitadas. Nenhuma alteração automática em `.env`.
A migration de perfis foi aplicada no MySQL local durante esta etapa, após validação em testes.

## Administrador inicial

```powershell
php artisan app:create-admin
```

O comando exige entrada interativa e solicita nome, e-mail único, senha oculta e confirmação.
Não aceita execução não interativa, não usa senha padrão e não atualiza contas existentes.
Requisitos de senha: pelo menos 12 caracteres, letras maiúsculas e minúsculas, números e símbolos;
máximo de 72 bytes para evitar truncamento no bcrypt. A confirmação é obrigatória.
Em produção, execute após aplicar as migrations, por um operador autorizado com acesso ao terminal.
Nenhuma conta administrativa é criada automaticamente.

## Perfis e autorização

O enum `App\Enums\UserRole` representa os valores internos:

| Valor | Interface | Área inicial |
| --- | --- | --- |
| admin | Administrador | /admin/dashboard |
| attendant | Atendente | /admin/dashboard |
| technician | Técnico | /admin/dashboard |
| finance | Financeiro | /admin/dashboard |
| viewer | Consulta | /admin/dashboard |
| customer | Cliente | /portal/dashboard |

O middleware `role` faz a autorização no servidor, depois de `auth`.
Os painéis também utilizam `auth.session` para invalidar sessões após mudança da senha.
Clientes não acessam a área administrativa e funcionários não acessam o portal de clientes.
O Gate `manage-administration` é exclusivo de administradores.
Em futuras rotas, restrinja perfis com `role:admin,attendant`, por exemplo;
não use o grupo do dashboard como autorização indiscriminada para módulos novos.
Funções financeiras devem declarar seus perfis explicitamente; o perfil viewer não deve
receber ações de escrita. Nenhum desses módulos foi criado nesta etapa.

O campo role não é mass assignable. O cadastro público atribui customer no backend,
independentemente de valores role enviados pelo navegador. Usuários preexistentes recebem
customer na migration; não há promoção automática. O comando cria um novo administrador.

Recursos futuros do cliente devem ser consultados através do usuário autenticado
(`$request->user()`) e de suas relações, com Policies para verificar propriedade.
Não aceite customer_id do navegador como prova de autorização. O dashboard atual utiliza
apenas o usuário autenticado e não recebe identificadores de outros clientes.

## Rotas

| Método | Caminho | Nome | Acesso |
| --- | --- | --- | --- |
| GET | / | home | Público |
| GET / POST | /login | login / login.store | Visitante |
| GET / POST | /register | register / register.store | Visitante |
| GET / POST | /forgot-password | password.request / password.email | Visitante |
| GET | /reset-password/{token} | password.reset | Visitante |
| POST | /reset-password | password.update | Visitante |
| POST | /logout | logout | Autenticado |
| GET | /admin/dashboard | admin.dashboard | Funcionários |
| GET | /portal/dashboard | portal.dashboard | Cliente |
| GET | /demo/layouts/{context?} | demo.layouts | Apenas ambiente local |

Login normaliza o e-mail, usa Auth::attempt, aceita lembrar acesso e regenera a sessão.
O destino é sempre escolhido pelo enum, sem confiar em url.intended.
Falhas não revelam se o e-mail existe.
Após cinco falhas por combinação e-mail/IP, o acesso fica limitado por um minuto.
Há ainda limitação por IP nas rotas POST de login, cadastro e recuperação.
Logout é exclusivamente POST com CSRF e invalida a sessão.

## Cadastro

Nome, documento, telefone, e-mail, senha e confirmação são obrigatórios.
CPF e CNPJ têm os dígitos verificadores validados; o CNPJ alfanumérico também é aceito.
A validação é de formato e dígitos, não uma consulta à situação cadastral.
Referência: [Receita Federal — cálculo do DV do CNPJ](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/documentos-tecnicos/cnpj).

A formatação de documento/telefone é removida no backend. O telefone deve ser brasileiro,
com DDD e 10 ou 11 dígitos. Documento e e-mail possuem restrição de unicidade.
A senha é protegida com Hash do Laravel. O cadastro grava users e customers em uma transação,
vincula os registros, autentica e redireciona ao portal. Veja a etapa 05 ao final.
role, email_verified_at e outros campos não são recebidos do formulário.
Documento, telefone, senha e remember_token não aparecem na serialização padrão do User.

## Recuperação de senha e e-mail

O Password Broker nativo utiliza a tabela password_reset_tokens já existente.
Tokens expiram em 60 minutos, são de uso único e respeitam o intervalo de envio configurado
em config/auth.php. A redefinição troca o hash e o remember_token, revoga sessões persistidas
no driver database e exige novo login. A resposta de solicitação não revela a existência da conta.

O ambiente atual usa MAIL_MAILER=log: isso não entrega mensagens.
Nessa configuração, a interface informa indisponibilidade e não simula envio.
Para ativar entrega real, o responsável pelo ambiente deverá configurar um transporte real
(por exemplo SMTP), remetente, host, porta, autenticação e proteção de transporte conforme o provedor,
usando as opções já existentes em config/mail.php. Nenhuma credencial foi adicionada ao código.
Não use fallback para log/array como se fosse entrega em produção.

Configure também APP_URL com o endereço público correto (HTTPS em produção);
os links usam esse valor, em vez do cabeçalho Host da requisição.
Após alterar configurações no ambiente, reconstrua o cache conforme o processo de implantação.
O envio real não foi testado: a suíte usa Notification::fake, exclusivamente nos testes.

Referências: [autenticação Laravel](https://laravel.com/php/docs/13.x/authentication)
e [Password Broker](https://laravel.com/php/docs/13.x/passwords).

## Interface

Formulários de login e cadastro em components/auth são compartilhados entre telas e modais.
Erros são apresentados junto aos campos, com aria-invalid e aria-describedby.
Os bags login e register permitem reabrir o modal correto na landing page sem misturar erros.
Senhas e tokens não são preservados em old input.
Cards administrativos são explicitamente ilustrativos; o portal apresenta um estado vazio.
Os componentes e layouts anteriores foram preservados. Veja resources/views/README.md.

## Banco

Migration da etapa de autenticação:
`2026_12_08_000001_add_access_fields_to_users_table.php`.

Acrescenta role (enum com default customer), document (nullable, único) e phone (nullable)
à tabela users. Campos complementares são nullable para preservar usuários existentes
e permitir administrador sem cadastro público de cliente.
As migrations anteriores, users, sessions e password_reset_tokens não foram recriadas.
Não execute migrate:fresh ou rollback no banco utilizado pela aplicação.

## Testes e validação

```powershell
php vendor/phpunit/phpunit/phpunit --do-not-cache-result
npm run build
php artisan view:cache
php artisan view:clear
```

A suíte força SQLite em memória pelo phpunit.xml. Antes de executar migrations,
o teste de autenticação recusa qualquer conexão diferente de SQLite :memory: em testing.
RefreshDatabase cria as tabelas somente nesse banco efêmero.

O PHP principal deste ambiente não carrega SQLite por falta da DLL auxiliar no seu diretório.
Foi usada a cópia PHP 8.3.33 já instalada, com extensões ativadas apenas para o processo:

```powershell
& 'C:/xampp/php/php-8.3.33-extracted/php.exe' -c C:/xampp/php/php.ini -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

Não foi modificado php.ini, PATH persistente ou .env. Em outra máquina,
use um PHP com PDO SQLite disponível. Nenhum teste usa o MySQL configurado.

## Arquivos da etapa de autenticação

Criados:
- app/Enums/UserRole.php
- app/Rules/BrazilianDocument.php
- app/Support/PasswordPolicy.php
- app/Http/Middleware/EnsureUserRole.php
- app/Http/Controllers/Auth/{SessionController,RegistrationController,PasswordController}.php
- app/Http/Controllers/DashboardController.php
- app/Http/Requests/Auth/{AuthRequest,LoginRequest,RegisterRequest,PasswordEmailRequest,ResetPasswordRequest}.php
- app/Console/Commands/CreateAdmin.php
- database/migrations/2026_12_08_000001_add_access_fields_to_users_table.php
- resources/views/components/auth/{input-field,login-form,register-form,feedback,logout-form}.blade.php
- resources/views/auth/{login,register,forgot-password,reset-password}.blade.php
- resources/views/admin/dashboard.blade.php
- resources/views/customer/dashboard.blade.php
- resources/views/errors/{403,429}.blade.php
- tests/Feature/AuthenticationTest.php
- tests/Unit/BrazilianDocumentTest.php

Modificados:
- app/Models/User.php
- app/Providers/AppServiceProvider.php
- bootstrap/app.php
- routes/web.php
- phpunit.xml
- resources/js/modules/dialogs.js
- resources/views/public/home.blade.php
- resources/views/components/public/landing/access-modals.blade.php
- resources/views/components/public/footer.blade.php
- resources/views/README.md
- README.md
- assets compilados em public/build (ignorados pelo Git)

Nenhuma dependência nova foi instalada.

## Gestão de Clientes — etapa 05

O módulo está em `/admin/customers`, protegido por autenticação, sessão e CustomerPolicy.
Não há endpoints de exclusão, criação de conta pelo administrador ou troca de vínculo.

### Modelagem e preservação

- `Customer` representa a pessoa/empresa atendida; `User` representa a conta de acesso.
- `User::customer()` é hasOne e `Customer::user()` é belongsTo.
- `customers.user_id` é opcional, único e possui chave estrangeira. Se uma conta for removida
  por um fluxo futuro, o cliente comercial permanece com vínculo nulo.
- Os campos comerciais completos estão em customers: tipo, nome, documento, contatos,
  endereço, observações, status e timestamps.
- Enums: CustomerType (individual/company) e CustomerStatus (active/inactive).
- Não foi adotado soft delete: o módulo inativa por status e não remove registros.
- O documento é único também entre inativos, preservando a identidade e o histórico.
- Nome, tipo, documento e status são obrigatórios nos novos cadastros administrativos.
  Contatos, endereço e observações são opcionais. CPF/CNPJ, contatos e CEP são normalizados
  e validados no servidor; o tipo deve corresponder ao documento.
- document é nullable no schema exclusivamente para importar contas antigas sem documento.
  A edição desses registros exige preencher um documento válido.
- E-mails comerciais podem ser compartilhados entre clientes administrados, mas não são
  usados para vincular contas. O cadastro público bloqueia coincidências de e-mail/documento
  com registros existentes, inclusive clientes sem conta.
- As colunas antigas de users foram preservadas. Edição comercial não muda e-mail de login,
  senha, perfil nem dados legados da conta. A fonte comercial é customers.

Migrations novas:
1. `2026_12_08_000002_create_customers_table.php`
2. `2026_12_08_000003_backfill_customers_from_existing_accounts.php`

A segunda importa somente contas de perfil customer, em lotes, preservando dados e datas.
Ela não altera users, não mescla pessoas nem promove perfis. Reexecução não duplica vínculos.
Conflitos de integridade interrompem a importação em vez de descartar registros.
O rollback de dados não apaga cadastros importados.
No banco local havia uma conta e nenhum usuário customer antes da aplicação;
a conta existente foi preservada. Ambas as migrations foram aplicadas.

### Cadastro público

O fluxo agora grava User e Customer vinculado em uma transação.
Se qualquer gravação falhar, ambas são desfeitas e não há autenticação.
O perfil continua sendo customer; tipo e status comerciais são definidos no backend.
Nenhum campo user_id, role ou vínculo recebido do navegador é usado.
Os eventos de cadastro e a autenticação ocorrem depois da transação concluída.
Não é criada outra conta para um cliente que já possui acesso.
Não há vinculação automática a um cliente sem acesso por coincidência de CPF/CNPJ ou e-mail:
essa situação é rejeitada para tratamento seguro pela empresa em um fluxo futuro.

### Permissões

| Perfil | Listar / visualizar | Cadastrar / editar |
| --- | --- | --- |
| admin | Sim | Sim |
| attendant | Sim | Sim |
| finance | Sim | Não |
| viewer | Sim | Não |
| technician | Não | Não |
| customer | Não | Não |

A Policy é aplicada no servidor por Gate/Form Requests; ocultar botões não é a autorização.
`AdminNavigation` reutiliza a Policy para exibir o menu Clientes somente a quem pode consultar.
O status inactive é comercial: não bloqueia automaticamente uma conta de login vinculada.

### Rotas e telas

| Método | Rota | Nome |
| --- | --- | --- |
| GET | /admin/customers | admin.customers.index |
| GET | /admin/customers/create | admin.customers.create |
| POST | /admin/customers | admin.customers.store |
| GET | /admin/customers/{customer} | admin.customers.show |
| GET | /admin/customers/{customer}/edit | admin.customers.edit |
| PUT/PATCH | /admin/customers/{customer} | admin.customers.update |

Listagem com pesquisa por nome, documento, e-mail e telefone, filtros por tipo/status,
ordenação por data e id e paginação Laravel de 15 itens. Os filtros permanecem nos links.
A tabela permite rolagem horizontal no celular. Paginação tem texto em português.
As telas de criação e edição compartilham um formulário, dividido em dados principais,
endereço e informações adicionais. Detalhes mostram contatos, vínculo de acesso e
uma área reservada ao histórico; não há relacionamento com ordens de serviço nesta etapa.

### Arquivos principais

Criados:
- app/Enums/{CustomerType,CustomerStatus}.php
- app/Models/Customer.php
- app/Policies/CustomerPolicy.php
- app/Http/Controllers/Admin/CustomerController.php
- app/Http/Requests/Customers/{CustomerRequest,CustomerIndexRequest}.php
- app/Support/{CustomerData,AdminNavigation}.php
- database/factories/CustomerFactory.php
- As duas migrations mencionadas acima.
- resources/views/admin/customers/{layout,index,create,edit,show}.blade.php
- resources/views/components/admin/customers/{field,select-field,form,filters,status,detail,pagination}.blade.php
- tests/Feature/CustomerManagementTest.php

Modificados:
- app/Models/User.php
- app/Providers/AppServiceProvider.php
- app/Http/Controllers/Auth/RegistrationController.php
- app/Http/Requests/Auth/RegisterRequest.php
- routes/web.php
- resources/views/layouts/admin.blade.php
- resources/views/admin/dashboard.blade.php
- README.md e resources/views/README.md
- assets compilados em public/build (ignorados pelo Git).

As verificações usam o mesmo comando PHP com SQLite em memória documentado acima.
Os testes cobrem perfis em todas as rotas, edição sem alteração de credenciais, documentos,
campos opcionais, vínculo único, transação do cadastro público, importação idempotente,
pesquisa, filtros, ordenação, paginação e preservação dos fluxos de autenticação.
A revisão visual usa apenas fixtures isoladas, sem criar clientes de demonstração no MySQL.
Nenhuma dependência foi adicionada e nenhuma configuração de ambiente foi alterada.
Referência da autorização: [Policies do Laravel](https://laravel.com/php/docs/13.x/authorization).

## Gestão de Equipamentos — etapa 06

O módulo atende eletrodomésticos, eletrônicos e equipamentos gerais, comerciais e industriais.
Categorias são registros dinâmicos, não um enum de modelos de equipamentos.
A landing page e o fluxo de autenticação foram preservados.

### Modelagem

Migrations aplicadas:
- `2026_12_08_000004_create_equipment_categories_table.php`
- `2026_12_08_000005_create_equipments_table.php`

Relacionamentos:
- Customer::equipments() — hasMany.
- Equipment::customer() — belongsTo.
- Equipment::category() — belongsTo, usando equipment_category_id.
- EquipmentCategory::equipments() — hasMany.

Cliente e categoria são obrigatórios, com chaves estrangeiras restritivas.
Não há exclusão de equipamentos ou categorias neste módulo: a inativação mantém registros e vínculos.
Categorias inativas não podem ser escolhidas em novos equipamentos ou em uma troca de categoria;
o equipamento que já pertence a uma categoria inativa pode mantê-la e continuar sendo editado.
A criação/edição revalida a categoria dentro de transação com bloqueio, evitando corrida com inativação.
O status do equipamento também pode ser alterado para inactive e continua consultável pelos perfis autorizados.

EquipmentStatus representa active/inactive, compartilhado com categorias.
EquipmentVoltage representa 110v, 127v, 220v, dual e not_applicable; valores são exibidos em português.

### Série e proprietário

Número de série é opcional e normalizado em maiúsculas, sem espaços nas extremidades.
A chave única é (customer_id, serial_number), incluindo equipamentos inativos.
O mesmo número é permitido para clientes diferentes. Para um mesmo cliente não pode se repetir,
independentemente da marca; quando não houver identificação confiável, deixe a série em branco.
Vários equipamentos do mesmo cliente podem ter série nula.

O atendente não pode alterar o proprietário. O administrador pode fazê-lo selecionando
um cliente existente e confirmando explicitamente no formulário.
A regra é conferida novamente após obter bloqueio do equipamento na transação.
A chave única também é aplicada no destino da transferência, sem mesclar equipamentos.
Essa mudança não altera contas de acesso, dados do cliente ou categoria.

Na etapa futura de ordens de serviço, cada ordem deverá guardar seu próprio customer_id,
vinculado à autorização e ao recebimento daquele atendimento. Uma troca de proprietário do equipamento
não deve reescrever ordens antigas. Nenhuma tabela de ordem, histórico fictício ou fotografia foi criada.
Técnicos seguem sem acesso administrativo; sua futura consulta deve ser autorizada pelo vínculo com a ordem,
sem ampliar a autorização geral viewAny.

### Campos técnicos

- Nome, marca, modelo, série, patrimônio e cor em colunas próprias.
- Voltagem opcional.
- Capacidade decimal(12,3) com unidade separada: kg, l, btu ou other.
  Quando informar capacidade, selecione também a unidade.
- Potência em watts: decimal(12,2).
- Tamanho de tela em polegadas: decimal(6,2).
- Data de aquisição em coluna date, sem datas futuras.
- Descrição, acessórios e estado físico em campos text.
- Especificações adicionais em JSON, com cast array, até 20 pares name/value.
  Cada par preenchido exige nome e valor; ambos possuem limites de tamanho.
  Linhas vazias são ignoradas; valores como "0" são preservados.

Todos os campos técnicos específicos são opcionais. As categorias podem sugerir unidade
de capacidade através de um campo próprio, configurável pelo administrador.
A interface oferece a orientação sem esconder campos nem tornar características obrigatórias.
Categorias novas funcionam com os mesmos campos e especificações adicionais, sem alteração de código.

### Categorias iniciais

O seeder específico foi executado duas vezes no MySQL local, mantendo 31 categorias:

- Eletrodomésticos (16): Máquina de lavar, Geladeira, Freezer, Micro-ondas, Liquidificador,
  Batedeira, Cafeteira, Air fryer, Aspirador de pó, Ferro de passar, Ventilador,
  Ar-condicionado, Forno elétrico, Secadora, Purificador de água e Outros eletrodomésticos.
- Eletrônicos (11): Televisão, Monitor, Celular, Tablet, Notebook, Computador desktop,
  Impressora, Projetor, Caixa de som, Home theater e Outros eletrônicos.
- Outros (4): Equipamento industrial, Equipamento comercial,
  Equipamento eletrônico em geral e Outros.

Para executar apenas esse seeder:

```powershell
php artisan db:seed --class=EquipmentCategorySeeder
```

Ele não cria contas ou equipamentos e preserva nomes, status e demais edições de categorias existentes.
Nome normalizado (name_key) e slug possuem unicidade no banco.
O nome normalizado evita duplicidades por caixa/acentuação, mesmo com outro slug.
Os ícones vêm do componente SVG já existente, com opções controladas e sem imagens externas.
Não execute o DatabaseSeeder genérico para esta etapa: seu conteúdo anterior foi preservado.

### Telas, rotas e navegação

Equipamentos:
- GET /admin/equipments — listagem.
- GET /admin/equipments/create — formulário.
- POST /admin/equipments — gravação.
- GET /admin/equipments/{equipment} — detalhes.
- GET /admin/equipments/{equipment}/edit — edição.
- PUT/PATCH /admin/equipments/{equipment} — atualização.

Categorias:
- GET /admin/equipment-categories — consulta.
- GET /admin/equipment-categories/create — cadastro.
- POST /admin/equipment-categories — gravação.
- GET /admin/equipment-categories/{category}/edit — edição.
- PUT/PATCH /admin/equipment-categories/{category} — atualização.

Todas são nomeadas sob admin.equipments.* ou admin.equipment-categories.*.
Há dois endpoints GET internos para pesquisa de opções:
admin.equipment-options.customers e admin.equipment-options.categories.
São autenticados, autorizados e limitados a 20 resultados. Não são APIs externas.

A listagem pesquisa nome, marca, modelo e série; filtra cliente, categoria e status;
ordena por cadastro/id e pagina em 15 registros. Eager loading de cliente/categoria evita N+1.
Filtros, opções e páginas mantêm os parâmetros selecionados.
Cliente/categoria podem ser pesquisados sem carregar todos os registros.
No formulário, a pesquisa tem fallback GET sem JavaScript; pesquise antes de preencher os demais campos.
Na listagem sem JavaScript, use Filtrar para atualizar as opções, depois selecione e filtre novamente.

Os detalhes do cliente agora incluem contagem e lista paginada de equipamentos próprios,
incluindo inativos, com acesso ao cadastro previamente preenchido.
Detalhes do equipamento mostram identificação, cliente proprietário, características e
estado vazio para futuro histórico de ordens de serviço.

### Permissões

| Perfil | Consultar equipamentos | Cadastrar / editar / inativar | Trocar proprietário | Consultar categorias | Gerenciar categorias |
| --- | --- | --- | --- | --- | --- |
| admin | Sim | Sim | Sim, com confirmação | Sim | Sim |
| attendant | Sim | Sim | Não | Sim | Não |
| finance | Sim | Não | Não | Apenas opções de filtro | Não |
| viewer | Sim | Não | Não | Apenas opções de filtro | Não |
| technician | Não | Não | Não | Não | Não |
| customer | Não | Não | Não | Não | Não |

A autorização é aplicada por EquipmentPolicy e EquipmentCategoryPolicy no backend.
Form Requests verificam permissões, existência, enumerações, números, datas e estrutura JSON.
Somente campos validados entram no modelo. Escritas usam CSRF.
A navegação reflete as Policies, sem substituir os bloqueios no servidor.

### Arquivos da etapa

Criados:
- app/Models/{Equipment,EquipmentCategory}.php
- app/Enums/{EquipmentStatus,EquipmentVoltage}.php
- app/Policies/{EquipmentPolicy,EquipmentCategoryPolicy}.php
- app/Http/Controllers/Admin/{EquipmentController,EquipmentCategoryController,EquipmentOptionsController}.php
- app/Http/Requests/Equipments/{EquipmentRequest,EquipmentIndexRequest,EquipmentFormRequest,EquipmentOptionsRequest}.php
- app/Http/Requests/EquipmentCategories/{CategoryRequest,CategoryIndexRequest}.php
- app/Support/{EquipmentFields,EquipmentOptions}.php
- database/factories/{EquipmentFactory,EquipmentCategoryFactory}.php
- database/seeders/EquipmentCategorySeeder.php e as duas migrations acima.
- resources/views/admin/equipments/{layout,index,create,edit,show}.blade.php
- resources/views/admin/equipment-categories/{index,create,edit}.blade.php
- resources/views/components/admin/equipments/{form,table,lookup,option-search,specifications,status,customer-section,category-form}.blade.php
- resources/views/components/forms/{model-field,select-field}.blade.php
- resources/views/components/navigation/pagination.blade.php
- resources/js/modules/equipments.js
- tests/Feature/EquipmentManagementTest.php

Adaptados:
- Customer model, CustomerController e detalhes do cliente.
- Policies registradas em AppServiceProvider; rotas em routes/web.php.
- AdminNavigation e resources/js/app.js.
- Componentes antigos de campos/paginação de clientes delegam aos componentes compartilhados,
  preservando sua interface. O detalhe compartilhado aceita o valor zero.
- README.md, resources/views/README.md e assets de build.

### Validação e ambiente

Testes usam SQLite em memória e recusam outro banco antes de migrar.
A revisão no navegador utilizou banco SQLite separado, sessão própria e porta 8001,
sem criar contas, clientes ou equipamentos de teste no MySQL da aplicação.
Foram conferidos desktop/mobile (390 px), busca assíncrona, sugestão de unidade
e adição de especificações. A instância de revisão foi encerrada.

O banco principal manteve a conta original, nenhum cliente e nenhum equipamento de teste;
recebeu apenas as tabelas e 31 categorias iniciais.
Não houve instalação de dependências, alteração de .env ou alteração do fluxo de autenticação.

A limpeza do arquivo privado de teste equipment-review-20261208.sqlite foi bloqueada
pela revisão automática ("blocked by policy"). Ele permanece separado do banco principal,
sem servidor de revisão ativo.

## Histórico de proprietários e Git — etapa 07

O histórico está nos detalhes do equipamento, em uma linha do tempo decrescente,
com 15 eventos por página e eager loading dos clientes e do administrador.
O acesso reutiliza EquipmentPolicy; não existem endpoints públicos ou de edição do histórico.

Novas migrations (nenhuma migration anterior foi modificada):
- `2026_12_08_000006_create_equipment_ownership_histories_table.php`
- `2026_12_08_000007_backfill_equipment_ownership_histories.php`

A tabela `equipment_ownership_histories` contém id, equipment_id, previous_customer_id
(opcional), new_customer_id, transferred_by (opcional), event_type, notes e timestamps.
Todas as referências possuem integridade por chave estrangeira e exclusão restrita.
O índice equipment_ownership_timeline_index cobre equipamento, data e id.
O model EquipmentOwnershipHistory relaciona equipamento, cliente anterior, novo cliente
e administrador responsável. Equipment::ownershipHistories() fornece o relacionamento inverso.

O cadastro pelo módulo grava `initial_registration` na mesma transação do equipamento.
No cadastro por atendente, transferred_by fica nulo: ele não é apresentado como administrador.
A migration de dados registra apenas o proprietário conhecido dos equipamentos sem histórico,
em lotes e com bloqueio. É idempotente e não inventa proprietários anteriores.
Usa created_at do equipamento como referência e registra expressamente em notes que essa
data não comprova aquisição nem transferência real. Seu rollback não apaga os registros reconstruídos.

Na transferência, a transação bloqueia e relê o equipamento, confere administrador e
transfer_confirmed, rejeita confirmação para o mesmo proprietário e valida o destino.
Grava o novo proprietário e o evento com os dois clientes, administrador e observação opcional.
Qualquer falha desfaz ambas as gravações. Edições comuns sem troca não criam eventos.
O ID e os demais vínculos do equipamento são preservados.

Testes específicos: `tests/Feature/EquipmentOwnershipHistoryTest.php`.
Incluem registro inicial, reconstrução idempotente, transferências, permissões, mesmo cliente,
rollback provocado por falha real no banco isolado, relacionamentos, integridade referencial,
ordenação, paginação, escape de observações e estado vazio.

O Git é local, inicializado na raiz da aplicação, sem remoto.
Antes de adicionar novos arquivos, confira `git status`, `git diff --cached` e `git check-ignore`.
O .gitignore exclui ambientes privados (preservando .env.example), dependências, builds,
caches, logs, SQLite, dumps SQL, backups, temporários e chaves/certificados locais.
As regras internas de storage preservam somente os .gitignore necessários à estrutura.
O arquivo equipment-review-20261208.sqlite permanece privado e ignorado; não foi removido.
Credenciais devem continuar em variáveis de ambiente, nunca no código ou em commits.
Nenhum remoto ou push faz parte desta etapa.

## Gestão de Ordens de Serviço — etapa 08

Módulo operacional em `/admin/service-orders`, integrado ao portal em `/portal`.
Inclui abertura, recebimento com cinco fotografias privadas obrigatórias, avaliação,
orçamentos versionados, aprovação/rejeição, execução, qualidade, conclusão e entrega.
O cliente do atendimento é preservado em transferências futuras do equipamento.

Consulte [a documentação completa de ordens de serviço](docs/service-orders.md)
para modelagem, fluxo, permissões, arquivos, testes, armazenamento e limites de upload.
Há uma nova migration reversível; nenhuma migration antiga ou .env foi alterado.
O PHP local limita uploads a 2M/arquivo e 8M/requisição; o documento explica como
executar o servidor local com limites compatíveis com até 20 imagens de 10 MB.

Auditoria complementar: [concorrência, segurança e configuração de produção](docs/service-order-audit.md).
O ensaio InnoDB isolado é executado explicitamente com
`php tests/Integration/mysql-concurrency.php --run-isolated`.
Ele cria e remove somente um banco os_audit_* exclusivo; não faz parte da suíte SQLite padrão.

## Serviços e Produtos — etapa 09

Catálogos administrativos em `/admin/services` e `/admin/products`, com categorias
independentes, pesquisa, filtros, confirmação de inativação e integração ao orçamento.
Os itens gravam snapshots para preservar nomes, unidades e valores históricos.
Consulte [a documentação de Serviços e Produtos](docs/services-products.md) para
campos, permissões, rotas, regras comerciais, migrations, testes e limitações.

## Controle de Estoque — etapa 10

Painel em `/admin/stock`, integrado aos produtos e aos materiais das OS.
Inclui entradas, saídas, ajustes, mínimo, reservas explícitas, consumo parcial,
devoluções e liberação pelo workflow, com histórico e idempotência.
Consulte [a documentação de estoque](docs/stock-management.md) para modelagem,
unidades inteiras/fracionárias, permissões, concorrência e procedimentos de execução.

## Gestão Financeira — etapa 11

Módulo em `/admin/finance`, com contas a receber e a pagar, pagamentos parciais,
estornos, comprovantes privados, categorias, dashboard e fluxo de caixa efetivo.
A aprovação de orçamento positivo gera uma conta única por OS na mesma transação.
A entrega não recebe valores nem quita contas automaticamente; o estoque não movimenta caixa.
Consulte [a documentação financeira](docs/financial-management.md) para arquitetura,
permissões, migrations, testes, concorrência, arquivos e cuidados de produção.

## Gestão da Equipe — etapa 12

Módulo em `/admin/team`, com cadastros profissionais, contas internas, técnicos,
especialidades configuráveis, disponibilidade, atribuições auditadas e carga de trabalho.
A área técnica em `/admin/dashboard` apresenta somente as próprias OS ativas.
Contas inativas ou cadastros profissionais suspensos/inativos não acessam o sistema;
mudanças de acesso também revogam sessões anteriores.
Consulte [a documentação de equipe](docs/team-management.md) para arquitetura,
permissões, migrations, segurança, testes, concorrência, arquivos e limitações.

## Relatórios e Indicadores Gerenciais — etapa 13

Área somente leitura em `/admin/reports`, com indicadores e relatórios de OS,
caixa/contas, estoque, equipe, clientes e equipamentos. Filtros por período e
exportação CSV preservam as permissões dos módulos e o cliente histórico das OS.
Nenhuma nova migration ou dependência. Consulte [a documentação de relatórios](docs/reports-management.md)
para fórmulas, datas, perfis, testes, precisão, exportação e limites de desempenho.
Ensaio MySQL/MariaDB opt-in: `php tests/Integration/reports-mysql.php --run-isolated`;
migrations e fixtures são executadas exclusivamente em um schema temporário próprio.

Correções da etapa 13: referências de atribuição nos eventos, exclusão de canceladas
da conclusão operacional, tratamento conservador do legado e exportação por snapshot/keyset.
A migration incremental 000015 acrescenta somente referências anuláveis, sem backfill.
PDFs e extratos individuais estão descritos em [Geração de PDFs](docs/pdf-reports.md).
Não há transação de banco aberta durante renderização/download; PDFs extensos são
renderizados em blocos e reunidos em um documento privado, sob os mesmos filtros e Policies.
