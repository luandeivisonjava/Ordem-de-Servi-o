# Gestão de Serviços e Produtos — etapa 09

## Arquitetura e acesso

Dois catálogos independentes, com modelos e tabelas próprios, integrados ao menu
administrativo horizontal. A interface compartilha componentes, controllers e
Form Requests por responsabilidade, com registro fechado de tipos em App\Support\Catalog.
O tipo do catálogo é definido pela rota; não é escolhido por um campo enviado pelo cliente.

Controllers: CatalogItemController, CatalogCategoryController e CatalogQuoteOptionsController.
Requests: CatalogRequest, ItemRequest, CategoryRequest e IndexRequest, em Requests/Catalogs.
Serviços: SaveCatalogRecord e QuoteCatalogItems, em Services/Catalogs.
CatalogPolicy é registrada explicitamente para os quatro models.

Nenhuma dependência foi instalada. Os layouts e a identidade visual global foram preservados.

## Models, campos e migrations

Migrations novas e reversíveis:
- 2026_12_08_000009_create_service_product_catalogs.php.
- 2026_12_08_000010_add_catalog_snapshots_to_quote_items.php.

Nenhuma migration anterior foi modificada. A expansão dos itens é aditiva:
campos existentes e seus valores são preservados. Não há backfill que reescreva preços,
descrições ou totais antigos.

| Model / tabela | Campos |
| --- | --- |
| ServiceCategory / service_categories | id, name, name_key único, description opcional, is_active, timestamps |
| ProductCategory / product_categories | id, name, name_key único, description opcional, is_active, timestamps |
| Service / services | id, service_category_id, code único, name, description opcional, estimated_duration_minutes opcional, price, reference_cost opcional, warranty_days opcional, is_active, timestamps |
| Product / products | id, product_category_id, code único, barcode opcional e único, name, description opcional, brand e model opcionais, unit_of_measure, reference_cost, sale_price, warranty_days opcional, technical_specifications opcional, is_active, timestamps |

Os preços/custos são decimal(12,2), com cast decimal:2 retornando strings.
As especificações técnicas de produtos são texto opcional de até 5.000 caracteres.
Índices cobrem códigos, nomes, marca, situação/data/id e referências de categoria.
As categorias usam name_key derivado de Str::slug para evitar duplicidade
por caixa, acentuação e espaçamento, independentemente do banco usado nos testes.

Service::category() pertence a ServiceCategory; Product::category() pertence a
ProductCategory. Cada categoria possui items(). Service e Product possuem quoteItems().
ServiceOrderQuoteItem possui service() e product(), ambos opcionais.
As chaves estrangeiras utilizam exclusão restrita. Não há endpoints de exclusão.

UnitOfMeasure define UN, PC, KIT, M, CM, L, ML, KG e G, com rótulos em português.

## Rotas

| Catálogo | Rotas |
| --- | --- |
| Serviços | GET/POST /admin/services; GET /admin/services/create; GET /admin/services/{record}; GET /admin/services/{record}/edit; PUT /admin/services/{record} |
| Produtos | GET/POST /admin/products; GET /admin/products/create; GET /admin/products/{record}; GET /admin/products/{record}/edit; PUT /admin/products/{record} |
| Categorias de serviços | GET/POST /admin/service-categories; GET /admin/service-categories/create; GET /admin/service-categories/{record}/edit; PUT /admin/service-categories/{record} |
| Categorias de produtos | GET/POST /admin/product-categories; GET /admin/product-categories/create; GET /admin/product-categories/{record}/edit; PUT /admin/product-categories/{record} |
| Pesquisa para orçamento | GET /admin/service-orders/{serviceOrder}/catalog-options?kind=services ou products&search=... |

Os nomes seguem admin.services.*, admin.products.*, admin.service-categories.*,
admin.product-categories.* e admin.service-orders.catalog-options.
IDs são numéricos. Não há rotas públicas de catálogo ou acesso pelo portal do cliente.

## Permissões

| Perfil | Catálogos e categorias | Inclusão/edição de itens no orçamento |
| --- | --- | --- |
| Admin | Gerenciamento completo | Sim, conforme fluxo da OS |
| Attendant | Consulta, cadastro, edição, ativação e inativação | Não; permissão anterior de elaboração de orçamento preservada |
| Technician | Consulta | Não |
| Finance | Consulta | Não |
| Viewer | Consulta | Não |
| Customer | Sem acesso administrativo | Não; mantém apenas a decisão do orçamento da própria OS no portal |

Policies são aplicadas no backend. Escritas usam CSRF e Form Requests.
SaveCatalogRecord revalida autorização dentro da transação, após reler o registro bloqueado.
A pesquisa de opções para orçamento exige a Policy quote da OS, mesmo que o perfil
tenha permissão de leitura do catálogo geral.

## Regras de cadastro e inativação

- Código obrigatório, normalizado em maiúsculas e sem espaços nas extremidades,
  único dentro do catálogo, inclusive entre inativos. Limite de 50 caracteres.
- Nome obrigatório; categorias são obrigatórias e devem estar ativas em novos cadastros
  ou na troca de categoria. A categoria inativa já vinculada pode ser mantida ao editar outros campos.
- Categoria inativa continua aparecendo nos registros existentes. A inativação da
  categoria não inativa automaticamente seus registros; itens ainda ativos continuam elegíveis para orçamento.
- Preços e custos não negativos, com ponto decimal e até duas casas; valor zero permitido.
  Faixa aceita compatível com o cálculo já existente: até 999999999.99.
- Duração, quando informada, é inteira entre 1 e 525600 minutos.
- Garantia, quando informada, é inteira entre 0 e 36500 dias.
- Produtos exigem unidade, custo de referência e preço de venda.
- Código de barras opcional, aparado, normalizado em maiúsculas e único quando preenchido.
  Vários produtos sem código de barras são permitidos. Não se trata de validação de dígito verificador de EAN.
- Inativar um registro ativo exige caixa de confirmação explícita na interface
  e deactivation_confirmed no backend. A regra é repetida após o bloqueio transacional.
- Registros inativos são consultáveis, mas não podem ser incluídos em novas versões de orçamento.
- Não há exclusão física pelo módulo, saldo, reserva, movimentação ou baixa de estoque.

SaveCatalogRecord bloqueia o registro existente e a categoria selecionada na
transação, conferindo novamente o estado da categoria. Unicidade também é garantida
no banco; conflitos concorrentes são apresentados como erro de validação.
Somente campos permitidos e validados entram no modelo; IDs e campos extras não são mass assigned.

## Listagem e interface

Paginação de 15 registros, eager loading da categoria e indicadores de ativos/inativos
derivados dos mesmos filtros. Pesquisa por código/nome nos serviços; por código,
barras, nome e marca nos produtos. Filtros de categoria e situação, incluindo inativos.
Ordenações permitidas: nome, código, mais recentes e mais antigos, com desempate por id.
Busca utiliza parâmetros e escape de curingas; filtros e paginação são validados.

Categorias usam listagem paginada com contagem agregada dos vínculos, sem consultas
por linha. Telas compartilham layout, formulário, estado, badges, cards e paginação.
Tabelas têm rolagem horizontal própria em telas pequenas, sem ampliar a página.

## Integração e fotografia histórica do orçamento

service_order_quote_items recebeu os campos opcionais:
- service_id e product_id, com FKs restritivas.
- catalog_code_snapshot, item_name_snapshot, item_description_snapshot e unit_of_measure_snapshot.

Os campos anteriores item_type, description, quantity, unit_price e total permanecem.
Para itens de catálogo, description recebe o nome do cadastro no momento da versão.
Para itens personalizados, continua sendo a descrição informada pelo usuário autorizado.

O formulário de elaboração de orçamento permite escolher origem personalizada,
serviço ou produto. A pesquisa autenticada retorna até vinte itens ativos e apenas
ID, código, nome, descrição, unidade, tipo e preço comercial. Não serializa custo
de referência ou especificações técnicas. Nomes são inseridos no DOM como texto.

A seleção preenche nome/descrição, tipo, unidade exibida, quantidade inicial 1 e preço.
O usuário que já possui permissão quote pode ajustar quantidade e preço unitário.
Isso é uma alteração comercial autorizada, não uma autorização para enviar totais,
snapshots ou vínculos arbitrários. Todos os valores e tipos são validados novamente.
Se o preço for omitido no backend para item de catálogo, utiliza o preço atual do cadastro;
se houver preço informado válido, ele representa a negociação autorizada daquela versão.

OrderQuotes mantém a transação e bloqueio da OS. QuoteCatalogItems:
1. Recusa service_id e product_id simultâneos.
2. Exige service_id com item_type=service e product_id com item_type=part.
3. Bloqueia serviços e produtos em ordem estável por tipo/id, evitando inversão de locks entre OS.
4. Revalida existência e situação ativa dentro da transação.
5. Lê nome, descrição, código e unidade do banco, ignorando a descrição enviada para itens vinculados.
6. Constrói os snapshots e entrega os dados ao cálculo monetário existente.

Quantidade continua inteira de 1 a 1000, preservando a regra atual das OS.
As unidades de produtos não introduzem fracionamento de quantidades nesta etapa.
OrderQuotes calcula preço x quantidade, subtotal, desconto e total em inteiros
de centavos, sem float; totais enviados pelo navegador não são usados.
O desconto não pode superar o subtotal. Publicação continua criando nova versão,
sem editar os itens de versões anteriores.

Consulta histórica usa exclusivamente os campos gravados no item, sem ler nome
ou preço atuais do catálogo. Alterar, reajustar ou inativar o cadastro não modifica
versões existentes. Uma versão antiga continua consultável e uma versão atual
pendente pode ser aprovada mesmo após a inativação da origem.

Itens legados têm campos novos nulos e usam description como fallback. A leitura
não depende de um catálogo existente. Custos internos não são copiados para o orçamento.
Itens personalizados continuam disponíveis ao administrador, inclusive sem JavaScript.
A pesquisa e seleção dinâmica do catálogo requerem JavaScript.

## Execução e validação

```powershell
php artisan migrate
npm run build
php artisan view:cache
php vendor/bin/pint --test
```

PHPUnit usa SQLite em memória e recusa qualquer outro banco antes de migrar.
Neste ambiente, use o PHP com SQLite já documentado no README:

```powershell
& 'C:/xampp/php/php-8.3.33-extracted/php.exe' -c C:/xampp/php/php.ini -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

Teste InnoDB isolado, executado explicitamente:

```powershell
php tests/Integration/mysql-concurrency.php --run-isolated
```

O executor foi ampliado para montar a estrutura anterior até a migration 000008,
gravar um orçamento legado, aplicar 000009/000010 e comparar todos os campos antigos.
Também publica versões concorrentes com serviço/produto, altera preços/nomes/unidades,
inativa os cadastros e verifica preservação dos snapshots e rejeição de novas inclusões.
As disputas anteriores de numeração, decisão, transição, recebimento e entrega continuam sendo executadas.

Servidor disponível: MariaDB 10.4.32/InnoDB/REPEATABLE READ. Oracle MySQL 8 não foi
executado neste ambiente. Bancos isolados os_audit_* são criados e removidos pelo executor;
nenhum dado fictício é inserido no banco principal.

Testes específicos: tests/Feature/ServiceProductCatalogTest.php, cobrindo cadastros,
duplicidades, dinheiro inválido, categorias inativas, confirmação, vínculos históricos,
perfis em todas as rotas, filtros, indicadores, paginação, eager loading, snapshots,
preços negociados, personalização, bloqueio de vínculos incompatíveis, permissões
de orçamento, leitura legada e rollback das migrations novas.

Resultado final: **201 testes e 1.481 asserções aprovados**, incluindo 38 cenários
novos de catálogo. Build Vite, compilação Blade, Laravel Pint e git diff --check
aprovados. O executor MariaDB também aprovou a reversão das migrations novas,
mantendo os valores antigos do orçamento legado. O navegador e o servidor de
revisão isolada foram encerrados após a inspeção visual.

Revisão visual no Chrome com SQLite externo ao projeto: desktop de 1440px e
viewport real de 390px, listagem, formulários, detalhes e categorias. Conferidos
busca e seleção de produto e serviço, preenchimento automático e funcionamento
em linha adicionada dinamicamente ao orçamento. Sem overflow horizontal da página.

As duas migrations foram aplicadas no banco local após testes isolados. Uma comparação
por hash dos campos antigos de usuários, clientes, equipamentos, histórico de proprietários,
OS, orçamentos, itens e histórico de OS confirmou preservação imediata dos valores existentes.

## Arquivos da entrega

Criados:
- app/Models/{Service,Product,ServiceCategory,ProductCategory}.php.
- app/Enums/UnitOfMeasure.php, app/Support/Catalog.php e app/Policies/CatalogPolicy.php.
- app/Http/Controllers/Admin/{CatalogItemController,CatalogCategoryController,CatalogQuoteOptionsController}.php.
- app/Http/Requests/Catalogs/{CatalogRequest,ItemRequest,CategoryRequest,IndexRequest}.php.
- app/Services/Catalogs/{SaveCatalogRecord,QuoteCatalogItems}.php.
- As duas migrations novas indicadas acima.
- resources/views/admin/catalogs/{layout,index,form,show,categories,category-form}.blade.php.
- resources/views/components/catalogs/{status,state-field,quote-picker}.blade.php.
- resources/js/modules/catalogs.js, tests/Feature/ServiceProductCatalogTest.php e este documento.

Modificados:
- app/Models/ServiceOrderQuoteItem.php para vínculos e campos históricos.
- app/Services/ServiceOrders/OrderQuotes.php e app/Http/Requests/ServiceOrders/OrderActionRequest.php.
- app/Providers/AppServiceProvider.php, app/Support/AdminNavigation.php e routes/web.php.
- resources/views/components/service-orders/{quote-form,quote}.blade.php.
- resources/js/{app.js,modules/service-orders.js}.
- tests/Integration/mysql-concurrency.php e README.md.
- public/build gerado, ignorado pelo Git.

Não houve commit ou push. .env, migrations anteriores, dependências e configurações
globais foram preservados. Nenhum módulo de estoque, compras, fornecedores, pagamentos,
financeiro ou multitenancy foi implementado.
