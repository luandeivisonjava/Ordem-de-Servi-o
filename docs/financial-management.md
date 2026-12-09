# Gestão Financeira — etapa 11

Implementação de 08/12/2026 no projeto Controle de Serviços. Entrada administrativa:
`/admin/finance`. Valores em BRL. Não foram instaladas dependências.

## Funcionalidades e arquitetura

O módulo reúne contas a receber e a pagar, recebimentos e pagamentos parciais ou
integrais, estorno integral de lançamentos individuais, desconto administrativo,
cancelamento justificado, comprovantes privados, categorias, histórico, dashboard
e fluxo de caixa. Os componentes e a navegação horizontal existentes são reutilizados.

`FinancialController` apresenta as telas e encaminha operações para
`FinancialService`. `FinancialRequest` autoriza e valida os dados de entrada.
`FinancialAccountPolicy` centraliza as permissões. `FinancialQueries` aplica filtros,
paginação, eager loading e agregações. `Money` converte, soma e apresenta centavos
inteiros, rejeitando floats, notação científica, valores negativos e formatos ambíguos.

As contas usam uma tabela com discriminador fechado `receivable` ou `payable`.
Isso compartilha as regras de saldo, pagamentos, comprovantes e auditoria sem
duplicar implementações. Clientes são os registros comerciais existentes; favorecidos
de contas a pagar são textos preservados em snapshot, sem criar módulo de fornecedores.

## Tabelas e relacionamentos

Migration nova: `2026_12_08_000012_create_financial_tables.php`.

| Tabela | Campos principais e integridade |
| --- | --- |
| `financial_categories` | nome, chave normalizada, tipo receita/despesa, descrição, situação; unicidade por tipo e chave |
| `financial_accounts` | tipo, cliente, OS, versão do orçamento, categoria, descrição, favorecido em snapshot, valores original/desconto/acréscimo/líquido/liquidado em BIGINT de centavos, emissão, vencimento, situação, observações, responsável, UUID/hash de criação |
| `financial_entries` | conta, lançamento original do estorno, tipo, centavos, forma, referência da transação, observação, data efetiva, responsável, UUID/hash, snapshots da conta/favorecido/categoria, caminho e MIME privados do comprovante |
| `financial_histories` | conta, lançamento opcional, responsável, evento, justificativa, snapshot completo da conta e data/hora |

- Customer possui muitas FinancialAccounts; FinancialAccount pertence ao cliente,
  categoria, responsável e, opcionalmente, à OS e à versão aprovada.
- ServiceOrder possui uma FinancialAccount; o índice único em `service_order_id`
  garante uma obrigação por OS e admite múltiplas contas avulsas com OS nula.
- FinancialAccount possui muitos FinancialEntries e FinancialHistories.
- FinancialEntry pertence ao responsável e à conta; seu `reversal_of_id` identifica
  o original. O índice único admite somente um estorno integral por lançamento.
- As chaves estrangeiras são restritivas. Categorias utilizadas não podem ser
  removidas fisicamente enquanto houver contas vinculadas. Não existem rotas DELETE.
- CHECKs no MariaDB/MySQL e triggers equivalentes no SQLite impedem valores
  negativos, liquidação acima do líquido, líquido inconsistente e tipos inválidos.
- Triggers impedem UPDATE/DELETE de lançamentos e históricos nos dois motores.
  Corrigir um pagamento exige registrar um novo estorno; o original é imutável.

Valores individuais respeitam o teto de 99.999.999.999.999 centavos. As agregações
são verificadas antes da conversão para inteiro; excesso da capacidade de 64 bits
gera validação em vez de arredondamento ou cálculo em float.

## Regras de conta e pagamento

O líquido é calculado no servidor: original − desconto + acréscimo.
O saldo é líquido − liquidado. Totais e campos internos enviados pelo navegador
são ignorados. Contas avulsas são editáveis somente antes do primeiro lançamento;
nem mesmo o estorno posterior libera sua edição. Contas vinculadas à OS preservam
os valores e a versão aprovada, sem edição comercial genérica.

O administrador autoriza descontos/acréscimos, cancelamentos e estornos. Financeiro
pode cadastrar, editar contas elegíveis e liquidar, mas não ultrapassa esses limites.
O desconto posterior não pode reduzir o líquido abaixo do já recebido/pago.
Na edição, financeiro pode preservar descontos/acréscimos autorizados, mas qualquer
mudança, inclusive sua remoção, exige administrador; não há bypass zerando esses campos.
O cancelamento exige justificativa, confirmação e valor liquidado zero.

Pagamentos exigem valor positivo, saldo suficiente, forma válida, justificativa,
confirmação explícita e data/hora efetiva. Não se admite data futura, anterior à
emissão ou estorno anterior ao original. Não foi criada exceção administrativa
para receber acima do saldo: o limite é sempre respeitado.

Cada liquidação bloqueia e relê a conta dentro da transação. Em contas de OS,
bloqueia primeiro a OS, mantendo a ordem de bloqueios da aprovação e do workflow.
Saldo, lançamento e histórico são gravados atomicamente. Estorno bloqueia também
o original e valida novamente conta, tipo e inexistência de estorno anterior.

O UUID único e o hash dos dados normalizados protegem o reenvio do formulário.
Repetir a mesma operação retorna o mesmo registro; reutilizar a chave com dados
diferentes é rejeitado. IDs da conta e do original, ação e usuário compõem o hash.
Comprovantes entram no hash pelo SHA-256 do conteúdo. UUID novo identifica uma
nova operação: não existe conciliação externa para reconhecer pagamentos bancários.

Situações persistidas: `pending`, `partially_paid`, `paid`, `cancelled`.
`overdue` é derivado de vencimento passado, saldo positivo e conta não cancelada;
não sobrescreve a situação original de pendente ou parcial.

Formas iniciais em `FinancialService::METHODS`: dinheiro, PIX, cartão de débito,
cartão de crédito, transferência bancária, boleto e outros. Trata-se do registro
administrativo de pagamentos já realizados, sem integração com adquirentes ou bancos.

## Integração com OS e estoque

A decisão de aprovação de um orçamento positivo chama `fromOrder` dentro da
transação já existente de aprovação. Aprovação, conta e histórico confirmam ou
revertem juntos. Orçamento rejeitado ou de valor zero não gera obrigação.
O hook também preserva orçamentos válidos de grande valor, sem reutilizar o limite
mais restrito do parser de preços unitários dos itens.

Uma OS anteriormente aprovada pode ser integrada pelo botão explícito na seção
financeira. Essa ação bloqueia a OS e retorna a conta existente, sem duplicação.
Nenhum dado financeiro fictício ou cobrança retroativa em massa é criado pela migration.

A conta recebe o cliente da própria OS, independentemente de transferências futuras
do equipamento. O total vem da versão aprovada armazenada no banco. Desconto do
orçamento já está incorporado no valor original da obrigação; o desconto financeiro
é uma autorização adicional, auditada separadamente.

Uma versão diferente nunca substitui silenciosamente a obrigação existente.
Recebimentos são bloqueados se a versão atual não estiver aprovada, não corresponder
à conta ou se a OS estiver cancelada. A divergência exige revisão administrativa;
o workflow atual não permite reorçar uma OS já aprovada por uma edição comum.

O sinal, pagamentos intermediários e quitação antecipada são permitidos após a
aprovação, inclusive antes da entrega. A entrega pode ocorrer com saldo pendente.
Entregar não gera pagamento nem altera situação financeira. Cancelar operacionalmente
uma OS não apaga sua obrigação; o administrador analisa eventual estorno e cancelamento
financeiro separadamente. Nenhuma mudança de status operacional foi acrescentada.

Na OS administrativa, a seção mostra orçamento aprovado, líquido, recebido, saldo,
situação e histórico cronológico paginado, com acesso ao registro de recebimento.
No portal, somente a própria OS apresenta resumo e lançamentos, sem justificativas
internas ou nomes dos operadores. Não foi criado um portal separado de contas avulsas.

Reservas, entradas, consumos, ajustes e devoluções de estoque NÃO geram caixa,
contas a pagar ou pagamentos. Custos de estoque não equivalem a despesas liquidadas.
Não há módulo de compras ou integração automática com fornecedores nesta etapa.

## Permissões no servidor

| Perfil | Leitura | Escrita |
| --- | --- | --- |
| admin | Financeiro completo | Contas, liquidação, desconto/acréscimo, estorno, cancelamento e categorias |
| finance | Financeiro completo | Contas elegíveis, liquidação e categorias; sem operações administrativas |
| viewer | Financeiro completo | Nenhuma |
| attendant | Conta e recebimentos vinculados à OS | Integração de OS aprovada e seus recebimentos |
| technician | Sem financeiro ou valores de orçamento | Nenhuma operação financeira |
| customer | Resumo e comprovantes das próprias OS no portal | Somente a decisão do próprio orçamento já existente |

Rotas administrativas mantêm auth, auth.session e middleware de papéis existentes.
Form Requests, controller e service repetem a autorização necessária. O acesso por
identificador direto não depende dos botões da interface. O download valida a Policy
da conta do lançamento. O técnico recebe apenas status/versão e itens materiais da
última cotação na tela operacional; valores não são carregados nem renderizados nessa tela.

## Comprovantes e segurança

Disco dedicado `financial_receipts`: `storage/app/private/financial`, local, privado,
`serve=false`, `throw=true`. O disco local pai continua sem rota pública de arquivos.
Não há URL pública, link simbólico ou URL temporária para documentos financeiros.

O servidor aceita somente um arquivo opcional PDF/JPEG/PNG/WEBP de até 10 MiB.
São verificados tamanho e MIME real; imagens passam por getimagesize, PDFs pelo
cabeçalho de conteúdo. Isso não equivale a antivírus ou validação semântica completa
de PDF. O download é anexo, com nome gerado, nosniff, cache privado/no-store e CSP
restritiva. O caminho interno e o hash não são serializados pelo model.

O arquivo original é preservado byte a byte em caminho aleatório. Falha de transação
remove somente o novo arquivo daquela operação. Não há retry automático após escrita
do comprovante, evitando arquivos órfãos em tentativas internas de deadlock. Reenvio
idempotente é verificado antes de armazenar o arquivo. Arquivos confirmados não têm
ação de alteração ou remoção.

Respostas 403/404 financeiras são genéricas, inclusive com debug local ligado.
Falhas SQL nas rotas financeiras retornam mensagem genérica, sem SQL, bindings ou
traces; o registro de log correspondente contém apenas texto fixo e classe da exceção.
Autenticação, CSRF, escaping Blade e mecanismos de sessão existentes foram preservados.

## Caixa, indicadores e filtros

Caixa usa `occurred_at`, a data efetiva, jamais o vencimento. Pendências não entram.
Recebimento soma entrada; pagamento soma saída. Estorno de recebimento é saída e
estorno de pagamento é entrada na data do próprio estorno. O movimento original
permanece visível. Os grupos de receitas/despesas mostram valores líquidos de estornos.

Filtros de hoje, 7 dias, 30 dias, mês atual, mês anterior e personalizado; período
personalizado limitado a dez anos. Forma e categoria filtram caixa e acumulado.
Acumulado considera todos os movimentos até o fim do período, com os mesmos filtros.
As tabelas usam índices, paginação e eager loading, sem carregar o histórico inteiro.
Evolução diária é agregada no banco e apresentada por componente de barras sem biblioteca.

O dashboard usa mês atual por padrão, aceitando os demais períodos. Mostra receitas,
despesas e saldo do período, posição atual global de contas em aberto/vencidas,
próximas pendências e movimentos recentes. Os indicadores de posição atual não são
um balanço histórico por vencimento e não se restringem ao período do caixa.

Contas permitem busca literal por descrição/cliente/favorecido, tipo, categoria,
situação, intervalo de vencimento e ordenação fechada (recentes/antigas/vencimento).
Datas, IDs, situação, ordenação e páginas são validados; não há interpolação de SQL
com dados do usuário. A pesquisa de cliente no cadastro tem limite de 50 resultados.

O projeto existente utiliza `config/app.php` com timezone UTC. Essa configuração foi
preservada e o fuso é informado nas telas financeiras. Os filtros, horários armazenados
e entradas datetime-local utilizam o mesmo fuso. Antes de produção, a empresa deve
definir o fuso de operação e planejar eventual conversão dos horários já existentes;
alterar apenas o fuso depois de gravar dados pode mudar a interpretação histórica.

## Execução, migration e seeder

Na raiz da aplicação:

```powershell
php artisan migrate --force
php artisan db:seed --class=FinancialCategorySeeder --force
npm run build
php artisan view:cache
php vendor/bin/pint --test
git diff --check
```

O seeder inclui quatro categorias de receita e dez de despesa. É idempotente e não
sobrescreve descrições, nomes ou inativações já configuradas. Não execute o seeder
genérico de exemplo para este módulo: ele não é necessário e cria usuário de teste.

A migration foi aplicada em `ordem`; o seeder específico foi executado duas vezes.
Hashes e contagens de 15 tabelas de negócio anteriores foram comparados imediatamente
antes/depois e permaneceram iguais. Apenas as quatro tabelas financeiras e as 14
categorias iniciais foram acrescentadas; não foram criados lançamentos fictícios.
Nenhuma migration anterior ou configuração de banco foi alterada, e `.env` permaneceu igual.

O PHP padrão local usa upload_max_filesize=2M, post_max_size=8M e memory_limit=128M.
Esses limites não suportam um comprovante de 10 MiB. Sem alterar configuração global,
execute um servidor de desenvolvimento em uma porta livre com limites por processo:

```powershell
php -d upload_max_filesize=10M -d post_max_size=224M -d max_file_uploads=20 -d memory_limit=512M -S 127.0.0.1:8002 -t public
```

O post_max_size acima também contempla o fluxo já existente de 20 fotografias de OS.
Somente para financeiro, 16M por requisição é suficiente. Em produção alinhar os
limites do PHP/FPM (php.ini ou pool), Apache/Nginx/proxy e Laravel; exemplos:
`client_max_body_size 224m` no Nginx ou `LimitRequestBody 234881024` no Apache.
Não foram modificadas configurações globais, `.env` ou o servidor de desenvolvimento existente.

## Testes e validações

Suíte padrão isolada SQLite em memória, protegida contra uso do banco principal:

```powershell
& 'C:/xampp/php/php-8.3.33-extracted/php.exe' -c C:/xampp/php/php.ini -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

O binário adicional já existente é usado porque o PHP padrão deste ambiente não
carrega corretamente as dependências do SQLite. Não foi instalado outro runtime.

`FinancialManagementTest`: 27 casos, incluindo matriz dos seis perfis. Abrange
cadastro, integral/parcial/múltiplos recebimentos, saldo exato em centavos, excesso,
reenvio, UUID com dados diferentes, estorno imutável, contas a pagar, cancelamento,
descontos administrativos, atraso derivado, períodos, permissões HTTP, isolamento
do cliente, uploads reais/forjados/grandes, download privado, rollback de arquivo,
histórico após alteração cadastral, categorias inativas, filtros inválidos, CHECKs,
triggers, views e aprovação financeira atômica, inclusive orçamento de grande valor.

Resultado da suíte completa: **269 testes, 1.816 assertions aprovados**, preservando
todos os testes anteriores. Build Vite, cache Blade, Pint e diff check são verificados
ao concluir a etapa.

Concorrência real, opt-in:

```powershell
php tests/Integration/mysql-concurrency.php --run-isolated
```

O runner foi ampliado, preservando os ensaios anteriores de OS/estoque. Cria um banco
`os_audit_YYYYmmddHHMMSS_hex` exclusivo, executa migrations/fixtures somente nele,
confere InnoDB e remove somente esse schema ao terminar. Cada worker é um processo
PHP com conexão própria; o coordenador observa todos em LOCK WAIT antes de liberar
o bloqueio real. Não se considera SQLite evidência de concorrência de produção.

Banco validado: **MariaDB 10.4.32, InnoDB, REPEATABLE READ**.

| Ensaio financeiro | Resultado |
| --- | --- |
| Dois recebimentos de 70 para saldo 100 | Um confirmado, outro rejeitado; saldo 30 |
| Dois pagamentos de 70 para saldo 100 | Um confirmado, outro rejeitado; saldo 30 |
| Mesmo UUID simultâneo | Mesmo lançamento retornado, uma liquidação |
| Dois estornos do mesmo original | Um estorno, sem restituição duplicada |
| Recebimento versus desconto | Ordem serial válida, líquido nunca inferior ao recebido |
| Integração simultânea de OS | Uma única conta e um único histórico de criação |

São seis disputas financeiras/12 workers; o runner completo cobre 18 disputas/40
workers de OS, estoque e financeiro. Também passaram rollback provocado por trigger,
integridade no banco, imutabilidade, agregação real de caixa, migração de legado e
rollback das migrations no schema isolado. O schema de auditoria foi removido.
Não havia Oracle MySQL 8 disponível; não se afirma validação nesse produto nem teste
de carga prolongada. O código utiliza transações, índices e FOR UPDATE compatíveis
com InnoDB; outro motor/versão deve ser homologado no destino.

Revisão responsiva por Chrome headless/CDP, com fixtures SQLite fora do repositório:
nove rotas em 1440 px e 390 px (18 verificações), status 200 e sem overflow horizontal
do documento ou erros JavaScript. Dashboard, contas, detalhe, formulário, caixa,
categorias, histórico, OS administrativa e portal. Tabelas mantêm rolagem interna.
Capturas desktop/dashboard e mobile/detalhe foram inspecionadas visualmente.
Artefatos ficam no diretório temporário externo `service-order-review-TMrtYX`.

## Arquivos desta etapa

30 novos arquivos, incluindo esta documentação:

```text
app/
  Http/Controllers/Admin/FinancialController.php
  Http/Requests/Finance/FinancialRequest.php
  Models/FinancialAccount.php
  Models/FinancialCategory.php
  Models/FinancialEntry.php
  Models/FinancialHistory.php
  Policies/FinancialAccountPolicy.php
  Services/Finance/FinancialService.php
  Support/FinancialQueries.php
  Support/Money.php
database/
  migrations/2026_12_08_000012_create_financial_tables.php
  seeders/FinancialCategorySeeder.php
resources/views/
  admin/finance/
    accounts.blade.php
    cash.blade.php
    categories.blade.php
    dashboard.blade.php
    form.blade.php
    history.blade.php
    layout.blade.php
    show.blade.php
  components/finance/
    balance.blade.php
    confirmation.blade.php
    daily-chart.blade.php
    entries.blade.php
    history-list.blade.php
    order-panel.blade.php
    period-filter.blade.php
    settlement-form.blade.php
tests/Feature/FinancialManagementTest.php
docs/financial-management.md
```

14 arquivos existentes adaptados nesta etapa:

| Arquivo | Alteração |
| --- | --- |
| `README.md` | Apresentação e link da etapa financeira |
| `app/Models/Customer.php` | Relação com contas |
| `app/Models/ServiceOrder.php` | Relação com a obrigação financeira |
| `app/Providers/AppServiceProvider.php` | Registro da Policy |
| `app/Support/AdminNavigation.php` | Navegação autorizada do financeiro |
| `bootstrap/app.php` | Erros financeiros sem SQL/bindings e respostas de autorização genéricas |
| `config/filesystems.php` | Disco privado de comprovantes |
| `routes/web.php` | Rotas financeiras e download autorizado |
| `app/Http/Controllers/Admin/ServiceOrderController.php` | Seção financeira e restrição de valores para técnicos |
| `app/Http/Controllers/Portal/ServiceOrderController.php` | Dados financeiros somente da própria OS |
| `app/Services/ServiceOrders/OrderQuotes.php` | Obrigação atômica na aprovação positiva |
| `resources/views/admin/service-orders/show.blade.php` | Seção financeira e restrição do orçamento |
| `resources/views/customer/service-orders/show.blade.php` | Resumo financeiro próprio |
| `tests/Integration/mysql-concurrency.php` | Ensaios financeiros, caixa, constraints e rollback |

## Limitações e preparação de produção

- Uma obrigação por OS, sem parcelamento contratual com vencimentos independentes.
  São possíveis múltiplas liquidações da mesma conta.
- Vencimento inicial da obrigação de OS é a data de geração. Não há configuração
  de prazo comercial nem alteração genérica de valores/versão de uma conta de OS.
- Estorno é integral por lançamento. Para corrigir valor, estorne e registre o
  pagamento correto, mantendo ambos no histórico.
- Sem gateway, emissão/validação de PIX ou boleto, taxas de cartão, conciliação,
  contas bancárias, saldos iniciais de banco, contabilidade fiscal ou compras.
- Relatórios são consultas paginadas/indicadores na interface; não foi solicitado
  exportador CSV/PDF ou serviço de envio de comprovantes.
- O prazo/forma de quitação da OS é política comercial: entrega com saldo é permitida.
- Homologar fuso, limites de upload, HTTPS, APP_DEBUG=false, permissões do storage,
  backups coordenados do banco e comprovantes e restauração em ambiente isolado.
- O usuário de migration precisa criar triggers; a conta de runtime não deve poder
  desativar constraints/triggers ou alterar o schema.
- Homologar antivírus/inspeção adicional de documentos se exigido pela operação.
- Arquivos e schema não compõem uma transação distribuída: a compensação cobre
  exceções normais; queda abrupta do processo após gravar arquivo exige conciliação
  operacional de órfãos em manutenção, sem remover comprovantes confirmados.

## Git e encerramento

As alterações anteriores foram preservadas. Não houve staging, commit, push ou
configuração de remoto. O último commit permanece `6f16304`.
Arquivos privados, builds, dependências, SQLite e artefatos temporários seguem ignorados.
O SQLite antigo de revisão de equipamentos não foi removido nem reutilizado.
O estado global esperado após esta etapa é 149 arquivos pendentes (12 rastreados
modificados e 137 não rastreados), incluindo todos os módulos anteriores.

Etapa encerrada para revisão. Não iniciar outro módulo sem nova solicitação.
