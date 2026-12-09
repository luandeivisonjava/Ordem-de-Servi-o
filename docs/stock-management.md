# Controle de Estoque — etapa 10

## Arquitetura

Um único estoque da empresa, exclusivamente para Product. Serviços não têm saldo.
StockService centraliza entradas, saídas, ajustes, reservas, consumo e devolução.
StockQuantity é a regra reutilizável de precisão e unidades. StockQueries reúne
consultas com eager loading e escopo de técnicos. StockPolicy e Form Requests
protegem o backend, além dos middlewares administrativos existentes.

Não existem múltiplos depósitos, compras, fornecedores, notas fiscais, pagamentos,
relatórios financeiros ou multitenancy nesta entrega. Custos registrados são
referências históricas, não uma implementação de custeio médio, FIFO ou contabilidade.

## Migration e tabelas

Nova migration reversível: 2026_12_08_000011_create_stock_tables.php.
Nenhuma migration anterior ou campo de orçamento foi modificado.
Não há backfill de saldo: produtos existentes continuam com zero até uma operação explícita.

| Tabela | Campos |
| --- | --- |
| stock_balances | id, product_id único, quantity_on_hand, quantity_reserved, minimum_quantity opcional, timestamps |
| stock_reservations | id, service_order_id, product_id, service_order_quote_item_id opcional, quantity, quantity_consumed, quantity_released, status, reserved_by, released_by opcional, consumed_at opcional, released_at opcional, notes, timestamps |
| stock_movements | id, product_id, movement_type, quantity, unit_cost e total_cost opcionais, service_order_id opcional, stock_reservation_id opcional, original_movement_id opcional, reference_type/id opcionais, document_number opcional, product_code_snapshot, product_name_snapshot, unit_of_measure_snapshot, description, performed_by, occurred_at, operation_key único, request_hash, timestamps |

Quantidades são DECIMAL(14,3); mínimo nulo significa não configurado.
Custos unitários usam DECIMAL(12,2) e totais DECIMAL(14,2).
Chaves estrangeiras são restritivas, incluindo a referência ao consumo original.
Índices cobrem produto/data/id, OS/tipo, tipo/data e reservas por OS/produto/situação.

CHECKs no MariaDB/MySQL e triggers equivalentes no SQLite impedem:
- Saldo físico/reservado negativo, reservado superior ao físico ou mínimo negativo.
- Reserva de quantidade não positiva ou consumo/liberação acumulados superiores ao original.
- Movimentações de quantidade não positiva e custos negativos.

O banco também garante um saldo por produto e unicidade da chave de operação.
As constraints foram exercitadas no banco isolado; não foram feitos testes destrutivos no banco principal.
Rollback da migration remove somente as estruturas novas; não execute rollback
com movimentos produtivos a preservar, sem procedimento e backup apropriados.

## Models e relacionamentos

- Product possui stockBalance (hasOne), stockMovements e stockReservations (hasMany).
- ServiceOrder possui stockMovements e stockReservations.
- StockBalance pertence a Product.
- StockReservation pertence a Product, ServiceOrder, quoteItem, reservedBy e releasedBy.
- StockMovement pertence a Product, ServiceOrder, reservation, originalMovement e performedBy.
  Possui returns(), para as devoluções do consumo original.

Saldo é inicializado com zero sob bloqueio apenas quando necessário para operação
ou configuração do mínimo. A simples consulta não cria saldo nem movimentação.
Após a criação do controle de saldo, a unidade do produto não pode ser alterada
pelo cadastro: isso impediria interpretar corretamente as quantidades históricas.
Nomes e custos podem mudar no catálogo, preservando os snapshots das movimentações.

## Unidades e precisão

| Unidade | Regra |
| --- | --- |
| UN, PC, KIT | Quantidade inteira |
| M, CM, L, ML, KG, G | Até três casas decimais |

Entradas textuais aceitam ponto ou vírgula decimal, sem separador de milhares.
Movimentações normais exigem quantidade positiva; zero só é aceito para configuração
de mínimo ou leitura dos valores de saldo. Frações em UN/PC/KIT, negativos,
notação científica, excesso de casas e números binários float são recusados.
APIs devem enviar quantidades e custos como strings decimais, não floats JSON.

StockQuantity converte strings para inteiros de milésimos e retorna strings com
três casas para persistência. O limite é 99999999999.999 por valor de quantidade.
Não há float no cálculo de saldo, reserva, consumo ou comparação de disponibilidade.

Custos são tratados em centavos inteiros usando a estratégia existente de OrderQuotes.
O total é calculado no servidor, com arredondamento de meio centavo para cima.
A multiplicação é decomposta e limitada antes de multiplicar, evitando overflow.
Devoluções parciais usam diferença entre custos arredondados acumulados: a soma
dos estornos de custo não ultrapassa o custo original por arredondamentos repetidos.
Consumo usa reference_cost atual do produto como referência; devolução usa o custo
gravado no consumo original. Totais enviados pelo navegador são ignorados.

Quantidades comerciais dos itens de orçamento continuam inteiras e inalteradas.
A quantidade física fracionária não reescreve quantidade ou valores de orçamento.

## Tipos de movimentação e saldo

| Tipo | Físico | Reservado |
| --- | --- | --- |
| initial_balance | Aumenta | Não muda |
| entry | Aumenta | Não muda |
| exit | Diminui, limitado ao disponível | Não muda |
| adjustment_in | Aumenta | Não muda |
| adjustment_out | Diminui, sem comprometer reservas | Não muda |
| reservation | Não muda | Aumenta |
| reservation_release | Não muda | Diminui |
| service_order_consumption com reserva | Diminui | Diminui |
| service_order_consumption direto | Diminui, limitado ao disponível | Não muda |
| service_order_return | Aumenta | Não muda |

Disponível = físico - reservado. Reservas não são uma saída física.
Saldo inicial só é permitido ao administrador antes da primeira movimentação.
Também é possível começar sem saldo e realizar uma entrada comum.
Movimentações são imutáveis pela interface: não há rotas de edição ou exclusão.
Correções usam novos movimentos de ajuste ou devolução, com justificativa.
Configurar estoque mínimo não altera saldo físico/reservado e não cria uma movimentação financeira/física.

Todos os movimentos exigem descrição e confirmação explícita. Autor é sempre o
usuário autenticado; datas de operações manuais podem ser informadas, sem datas futuras.
Datas de reserva/consumo/devolução são determinadas pelo servidor.

## Reservas

São ações explícitas; publicar ou aprovar orçamento não reserva automaticamente.
Reservas vinculadas exigem item de produto da versão atual aprovada da própria OS.
A unidade gravada no orçamento deve ser compatível com a do produto atual.
Reservas vinculadas são permitidas em approved e in_progress; os demais estados
do fluxo normal não possuem versão aprovada utilizável.

O administrador pode autorizar reserva sem item de orçamento em open, received,
under_evaluation, awaiting_approval, approved ou in_progress, com confirmação
unquoted_confirmed e justificativa. Isso é uma exceção explícita; atendentes não
podem usá-la para reservar itens pendentes sem aprovação.

Pode haver várias reservas do mesmo produto/OS. Cada uma tem ID, autor, quantidade
original, consumida e liberada. Quantidade restante = original - consumida - liberada.
Reservas não alteram as quantidades comerciais previstas no orçamento; a equipe
é responsável por conciliar necessidades físicas e negociação comercial.

Estados utilizados: active, partially_consumed, consumed e released.
Consumo parcial preserva o restante. Liberação encerra apenas o restante ainda
pendente e preserva quantidade e registros de consumo anteriores.

## Consumo e devolução

Consumo ocorre somente em in_progress. Usa a reserva correspondente, quando
informada, e não pode superar seu restante nem o saldo físico.
Se existe reserva ativa do produto na OS, o consumo direto é recusado: use a reserva.

Consumo direto sem reserva exige administrador, direct_confirmed, descrição e saldo
disponível suficiente. Não há exceção que retire estoque comprometido com outra OS.
Para consumir além de uma reserva, regularize a reserva e a disponibilidade por
operações explícitas; não existe ampliação silenciosa da quantidade reservada.

Devolução sempre se vincula ao consumo original da própria OS, exige justificativa
e não pode superar a parte ainda não devolvida. Devoluções acumuladas são conferidas
sob bloqueio, e não recriam automaticamente uma reserva. O status da OS não é reaberto.

Produtos inativos bloqueiam novas entradas, saídas, ajustes, reservas e consumos.
Liberação de reservas existentes e devolução de consumo histórico continuam
permitidas como encerramento/estorno de vínculos, sem autorizar novo uso do produto.
Essa exceção evita deixar compromissos presos após a inativação do catálogo.

## Integração com workflow e privacidade

OrderWorkflow chama StockService::releaseAll na mesma transação ao cancelar,
concluir, liberar para retirada ou entregar. Ao preparar devolução sem reparo
(rejected → quality_check), também libera as reservas pendentes.
Cada liberação registra movimentação, autor, justificativa e evento de histórico.
Não há liberação silenciosa. Se qualquer parte falhar, a transição e todas as
liberações são desfeitas, inclusive quando uma segunda reserva falha após liberar a primeira.

O técnico autorizado a concluir a OS pode acionar essa liberação pelo workflow;
isso não concede a ele uma ação administrativa geral de liberação manual.
Movimentos de estoque geram event_type=stock_movement no histórico interno.
O portal exclui esses eventos e não apresenta reservas, custos, consumo ou notas de estoque.

Seção Materiais aparece nos detalhes administrativos da OS e em página própria
reutilizando o mesmo componente: previsto, reservado, consumido, devolvido, restante
e histórico. Detalhes de produto também incluem saldo, mínimo, movimentos e reservas.
Consumos são identificados no histórico do produto pelo tipo e pela OS de referência.

## Permissões

| Perfil | Permissões |
| --- | --- |
| Admin | Todas as operações, mínimo, saldo inicial, ajustes e exceções sem reserva/orçamento |
| Attendant | Consulta, entradas, saídas manuais, reservas de itens aprovados e liberação |
| Technician | Consulta de saldos; movimentos sem OS e movimentos/reservas das OS atribuídas; consumo de reserva e devolução somente nas atribuídas |
| Finance | Consulta, sem escrita |
| Viewer | Consulta, sem escrita |
| Customer | Sem acesso ao estoque |

Ajustes e estoque mínimo são exclusivos de administradores. Técnicos não
consultam movimentos ou reservas de outras OS: o filtro está no servidor, inclusive
no histórico do produto. Visão agregada de saldos é global, sem expor os vínculos de outras OS.
Policies são repetidas no serviço após bloquear/reler a OS, quando aplicável.
IDs de reserva, consumo, produto e item do orçamento devem corresponder à mesma operação/OS.

## Idempotência e concorrência

Cada formulário inclui UUID operation_key. A combinação de chave única no banco
e request_hash (autor, operação, OS e payload ordenado) garante que reenvio idêntico
retorne o movimento existente sem novo efeito. Reutilizar a chave com outro
payload/autor é rejeitado. Uma nova operação intencional precisa de nova chave.
Mesmo que a reserva já esteja consumida ou a OS tenha avançado, um reenvio
autorizado idêntico não repete o efeito. Autorizações continuam sendo verificadas.

Ordem de locks: OS, quando aplicável → Product → StockBalance → reserva/consumo.
Inicialização do saldo usa upsert sem sobrescrever valores e UNIQUE(product_id).
Liberação de várias reservas usa ordem estável por produto/id, dentro de transação.
Validação de quantidade disponível ocorre após SELECT FOR UPDATE no saldo.
Saldo, reserva, movimento e histórico são gravados na mesma transação.

## Rotas

- GET /admin/stock — painel e filtros.
- GET /admin/stock/movements — histórico filtrado.
- GET /admin/stock/reservations — reservas no escopo do usuário.
- GET /admin/stock/operations/create e POST /admin/stock/operations — operações manuais.
- GET /admin/stock/products/{product} — detalhes de estoque.
- PUT /admin/stock/products/{product}/minimum — mínimo, administrador.
- GET /admin/stock/service-orders/{serviceOrder} — materiais da OS.
- POST /admin/stock/service-orders/{serviceOrder}/reserve, release, consume, return.

Nomes: admin.stock.*. Não há endpoints para atualizar/apagar histórico.
Filtros validam produto, categoria, situação, tipo, responsável, OS, número da OS,
período e ordenação permitida. Paginação de 15 na consulta geral; detalhes usam
paginação independente e eager loading. Não há envio de notificações externas.

Painel distingue estoque físico zerado de disponibilidade e usa disponível <= mínimo
para estoque baixo, somente quando mínimo estiver configurado. Reservado total é
apresentado por unidade, sem somar quilogramas, litros e peças entre si.

## Testes e execução

```powershell
php artisan migrate
npm run build
php artisan view:cache
php vendor/bin/pint --test
```

Os testes funcionais recusam migrations se não estiverem em SQLite em memória.
Comando neste ambiente, com o PHP SQLite já existente:

```powershell
& 'C:/xampp/php/php-8.3.33-extracted/php.exe' -c C:/xampp/php/php.ini -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

Testes específicos: tests/Unit/StockQuantityTest.php e tests/Feature/StockManagementTest.php.
Cobrem as nove unidades, frações proibidas, zero/negativos, precisão, custos/estornos,
entradas, saídas, ajustes, reservas, liberação, consumo parcial/total, retorno parcial/total,
reenvio, autorizações, técnico fora do escopo, campos forjados, confirmação,
constraints, unidade imutável, histórico e rollback de reservas/transições em falhas reais.

Concorrência real, fora da suíte SQLite padrão:

```powershell
php tests/Integration/mysql-concurrency.php --run-isolated
```

O executor cria/remove apenas um banco os_audit_* exclusivo e usa arquivos temporários
externos. Inclui migrations novas, rollback e orçamento legado, além das disputas anteriores de OS.
Quatro disputas de estoque, com oito workers/conexões independentes, verificam:
- Duas OS tentando reservar o mesmo disponível: somente uma aceita quando insuficiente para ambas.
- Entrada e saída simultâneas: execução serializável, saldo nunca negativo e conciliado com movimentos.
- Consumo versus liberação: sem consumo duplicado ou reserva negativa; consumo já realizado preservado.
- Reenvio simultâneo da mesma operação: um único movimento e efeito físico.

Os workers são observados em LOCK WAIT no InnoDB antes de liberar a barreira.
Também foram testados CHECK de saldo negativo e rollback provocado por trigger.
Servidor disponível: MariaDB 10.4.32/InnoDB/REPEATABLE READ. Oracle MySQL 8 não
foi executado; repetir o ensaio na versão/isolamento exatos de produção.

Revisão visual no Chrome: 1440px e viewport real de 390px; painel, formulário,
histórico, reservas, produto e materiais da OS, com dados exclusivamente em SQLite externo.
Nenhuma página ampliou horizontalmente o viewport; tabelas rolam dentro do próprio contêiner.

A migration foi aplicada no banco local após testes isolados. Hashes dos registros
preexistentes de usuários, clientes, equipamentos, histórico de proprietários, OS,
orçamentos, itens, histórico e catálogos foram comparados imediatamente antes/depois
e permaneceram iguais. Não foi criado saldo de demonstração no banco principal.

## Arquivos

Criados:
- app/Models/{StockBalance,StockMovement,StockReservation}.php.
- app/Enums/StockMovementType.php e app/Support/{StockQuantity,StockQueries}.php.
- app/Policies/StockPolicy.php e app/Services/Stock/StockService.php.
- app/Http/Controllers/Admin/StockController.php.
- app/Http/Requests/Stock/{StockRequest,StockIndexRequest}.php.
- database/migrations/2026_12_08_000011_create_stock_tables.php.
- resources/views/admin/stock/{layout,index,form,movements,reservations,product,order}.blade.php.
- resources/views/components/stock/{confirmation,movements,reservations,product-panel,order-materials}.blade.php.
- tests/Unit/StockQuantityTest.php, tests/Feature/StockManagementTest.php e este documento.

Modificados:
- Product e ServiceOrder para relacionamentos de estoque.
- AppServiceProvider, StockPolicy no registro, AdminNavigation e routes/web.php.
- OrderWorkflow e SaveCatalogRecord para liberação e proteção da unidade.
- Controllers administrativos de catálogo/OS, detalhes de produto/OS e histórico do portal.
- bootstrap/app.php para negações JSON genéricas nos caminhos de estoque.
- tests/Integration/mysql-concurrency.php e README.md.
- Assets Vite gerados em public/build, ignorados pelo Git.

Sem dependências novas, alterações no .env, mudanças em migrations anteriores,
commit, push ou módulos fora do escopo. O servidor principal existente não foi reiniciado.

## Limites operacionais

Verificação final desta entrega: **242 testes e 1.649 asserções aprovados**, incluindo
41 cenários novos de estoque/unidades. As quatro disputas novas de estoque (oito
workers) e as oito disputas anteriores de OS (vinte workers) passaram no MariaDB
isolado, incluindo constraints e rollback por falha provocada. Build Vite,
compilação Blade, Laravel Pint e git diff --check aprovados. A estrutura nova foi
conferida no banco local, sem saldos, reservas ou movimentos de demonstração.
O navegador e o servidor temporários de revisão foram encerrados.

- Um único estoque; sem lotes, depósitos, compras ou custeio contábil.
- Arredondamento de custo é de referência e não implementa financeiro.
- UUID impede reenvio da mesma operação; não substitui conferência humana de duas
  operações intencionais distintas com chaves novas.
- Ajustes são diferenciais positivos/negativos, com justificativa; não reescrevem histórico.
- Para unidade diferente após iniciar saldo, use outro cadastro de produto e os
  procedimentos explícitos de regularização, preservando o histórico anterior.
- Testes controlados não substituem carga prolongada e testes da infraestrutura produtiva.
