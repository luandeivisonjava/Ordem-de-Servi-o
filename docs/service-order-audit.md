# Auditoria complementar — Ordens de Serviço

Data: 08/12/2026. Projeto: Controle de Serviços.

## Falhas reproduzidas e correções

### 1. Deadlock na sequência anual existente

Quatro processos PHP, com conexões distintas, foram liberados simultaneamente
contra a mesma sequência anual existente. O INSERT IGNORE adquiria bloqueios
compartilhados na linha duplicada, posteriormente promovidos por SELECT FOR UPDATE.
O ensaio reproduziu deadlock SQLSTATE 40001 e esgotamento das três tentativas de uma abertura.
Não houve comprovação de números duplicados, mas houve falha de disponibilidade da operação.

OrderWorkflow::open passou a usar upsert com atualização do próprio year.
No conflito, isso adquire bloqueio exclusivo sem sobrescrever last_number.
O SELECT FOR UPDATE, incremento, unicidade no banco, OS e histórico continuam
dentro da mesma transação. Nenhuma migration foi alterada.

Após a correção, o ensaio passou tanto para a sequência inexistente quanto existente.

### 2. Acesso alternativo às fotos pelo disco pai

O disco service_order_photos já era privado e não servia URLs, mas sua raiz estava
dentro da raiz do disco local. Este último registrava rotas genéricas GET/PUT em
/storage com assinatura, sem autenticação nem Policy da OS.

Um teste gerou uma assinatura válida para um arquivo privado e obteve HTTP 200
como visitante pela rota genérica. Isso permitiria contornar a Policy enquanto
a assinatura fosse válida, inclusive sem revalidar permissões do usuário.
Não foi encontrada emissão dessas URLs pelo código da aplicação; a rota alternativa
existia e foi reproduzida independentemente dessa ausência.

filesystems.disks.local.serve foi definido como false. As rotas genéricas foram
removidas. Fotos continuam acessíveis somente por service-order-photos.show,
com auth, auth.session e ServiceOrderPolicy::viewPhoto para inline e download.
O teste agora confirma 404 mesmo com assinatura válida. A asserção antiga de
negação de acesso direto passou de 403 para 404 porque a rota foi removida,
preservando o cenário de proteção e sem remover testes.

### 3. Rastros internos nas negações JSON em modo debug

Com app.debug=true, o teste de acesso negado encontrou trace na resposta JSON 403
do tratamento padrão do framework. As notas privadas não foram retornadas, mas
o rastro expunha detalhes internos desnecessários a quem não tinha autorização.

bootstrap/app.php agora trata respostas JSON 403/404 apenas dos caminhos de OS
administrativas, portal de OS e fotografias, com mensagem genérica em português.
Os testes forçam debug=true e verificam ausência de trace, exception e file,
inclusive para identificador inexistente. Isso não substitui APP_DEBUG=false
em produção: falhas inesperadas de outras classes ainda precisam desse controle.
O .env não foi alterado.

## Integração concorrente no servidor disponível

Comando explícito, fora da suíte SQLite padrão:

```powershell
php tests/Integration/mysql-concurrency.php --run-isolated
```

O executor cria um banco com nome aleatório os_audit_*, recusa nomes inválidos
ou iguais ao banco da aplicação, desativa DB_URL na conexão de teste e configura
InnoDB. Migrations, fixtures, triggers e gravações usam somente esse banco.
O nome não usa CREATE IF NOT EXISTS: um banco preexistente nunca é reutilizado.
No finally, remove apenas o banco criado por aquela execução.
Fotografias e resultados dos workers ficam em uma pasta temporária fora do projeto.
Nenhuma credencial é enviada como argumento de processo ou armazenada nos jobs.

Cada worker é um processo PHP independente, com CONNECTION_ID próprio.
Uma barreira coordena a partida. O pai segura o bloqueio da linha/intervalo
e só o libera após observar todos os workers em LOCK WAIT no INNODB_TRX.
O intervalo de amostragem respeita o cache das tabelas de diagnóstico do InnoDB.
Isso comprova disputa real pelo bloqueio, além da simples execução de chamadas em paralelo.

Servidor efetivamente testado: **MariaDB 10.4.32**, protocolo/driver MySQL,
InnoDB e isolamento **REPEATABLE READ**. Não é Oracle MySQL.

| Cenário | Conexões concorrentes | Resultado após correção |
| --- | --- | --- |
| Primeiro número do ano | 4 | Quatro números distintos, sem perda de aberturas |
| Sequência anual existente | 4 | Quatro números seguintes distintos, contador preservado |
| Publicação de versões de orçamento | 2 | Versões 1 e 2 preservadas, apenas uma pendente, dois eventos |
| Aprovação versus rejeição da mesma versão | 2 | Uma decisão, outra recusada, um evento; estado e autor consistentes |
| Conclusão versus retorno à execução | 2 | Apenas uma transição incompatível aceita |
| Repetição da mesma transição | 2 | Uma mudança e um evento |
| Recebimento duplicado | 2 | Um recebimento, cinco fotos e um evento; sem arquivos duplicados/órfãos no ensaio |
| Entrega duplicada | 2 | Uma entrega com data/autor e um evento |

Total: oito disputas, vinte conexões de workers, além da conexão bloqueadora
e da conexão de inspeção. Foi também provocada falha real de histórico por
trigger no banco isolado: a entrega e sua data foram desfeitas integralmente.

Orçamentos, decisões, recebimentos e transições relêem e bloqueiam a mesma OS
antes das validações. A decisão também bloqueia o orçamento atual. Os limites
únicos de número, versão por OS e recebimento por OS são defesas adicionais.
Não foram identificadas outras falhas de integridade nos cenários executados.

## Fotografias e permissões

- Originais preservados; nomes aleatórios, MIME e tamanho registrados.
- Validação combina tipo/MIME, limite de 10240 KiB e inspeção real por getimagesize.
- Conteúdo PHP disfarçado de JPEG, SVG e arquivo acima do limite são recusados.
- Mínimo de cinco e máximo de vinte fotos são validados no servidor.
- Não há link public/storage no ambiente inspecionado; a raiz das fotos está em storage/app/private/service-orders.
- A rota usa Policy para cada identificador, incluindo download=1.
- Clientes só acessam suas OS e fotos disponibilizadas. Transferência posterior
  do equipamento não muda o cliente histórico da OS.
- Técnicos acessam somente as OS atribuídas, incluindo seus arquivos.
- Não são retornados caminhos físicos ou nomes internos na resposta normal de arquivo.
- Headers de resposta incluem MIME validado, nosniff, CSP restritiva e cache privado sem armazenamento.

Os testes fazem requisições HTTP de backend, incluindo cliente consultando/decidindo
OS alheia, técnico fora do escopo, técnico em ações administrativas, financeiro em
operações técnicas, viewer em escrita e atendente em atribuição/cancelamento exclusivos.
São verificadas também as respostas JSON e a ausência de notas privadas no portal.

## Upload: ambiente atual e produção

CLI inspecionado: C:\xampp\php\php.ini.
O Apache local tem PHPINIDir C:/xampp/php em
C:\xampp\apache\conf\extra\httpd-xampp.conf, mas a configuração da SAPI de
produção deve ser confirmada no servidor efetivamente utilizado.

| Parâmetro | Atual no CLI | Necessário para o fluxo máximo |
| --- | --- | --- |
| upload_max_filesize | 2M | 10M |
| post_max_size | 8M | 220M ou limite superior compatível |
| max_file_uploads | 20 | Pelo menos 20 |
| memory_limit | 128M | Dimensionar para o processo; 256M é referência inicial para essa configuração, validando consumo real |
| upload_tmp_dir | Padrão do sistema | Diretório gravável com espaço suficiente e fora da raiz pública |
| max_input_time / timeouts HTTP | Dependem da SAPI/servidor | Ajustar ao envio de até 200 MiB em conexões reais |

Vinte arquivos de 10 MiB totalizam 200 MiB, sem contar o multipart. O limite de
220 MiB oferece margem para campos e metadados. Laravel usa a validação por arquivo
e quantidade do módulo, mais ValidatePostSize, que lê post_max_size do PHP.
O teste de corpo acima do limite verifica HTTP 413 sem criar recebimento/fotos.

Exemplo de desenvolvimento, sem alterar configurações globais:

```powershell
php -d upload_max_filesize=10M -d post_max_size=220M -d max_file_uploads=20 -d memory_limit=256M -S 127.0.0.1:8000 -t public
```

Use uma porta livre. O servidor principal já em execução não foi reiniciado.

Para produção, o operador deve configurar:
- PHP: php.ini da SAPI real ou configurações do pool PHP-FPM, conforme a hospedagem.
- Nginx, quando usado: client_max_body_size 220m no server/location adequado.
- Apache, quando usado: LimitRequestBody 230686720 no VirtualHost/Directory adequado;
  configuração em conf/extra/httpd-vhosts.conf no XAMPP, ou arquivo equivalente do host.
- Proxy/balanceador, se houver: corpo e timeouts compatíveis com os mesmos limites.
- DocumentRoot apontando para public; armazenamento e temporários fora da área pública.
- APP_DEBUG=false na configuração de produção e proteção das credenciais/configurações.
- Espaço, permissões privadas, backups e monitoramento do disco de fotos/temporários.

Nenhum .env, php.ini, configuração Apache/Nginx ou ajuste global foi modificado.

## Limites da auditoria

- Oracle MySQL 8 não está disponível neste ambiente; repetir o executor nessa
  versão e no isolamento exatos de produção antes de afirmar validação equivalente.
- O executor exige permissão para criar/remover apenas o banco isolado e inspecionar
  INNODB_TRX. Não executar com uma conta produtiva excessivamente privilegiada sem controle operacional.
- Oito disputas controladas não substituem um teste de carga prolongado.
- Não foi exercitado envio HTTP real de 200 MiB através do proxy/SAPI de produção,
  que não está disponível. O servidor local atual continua limitado a 2M/8M até ser reconfigurado/reiniciado pelo operador.
- Não foram simuladas falhas físicas de disco ou rede durante a compensação de arquivos.
- O teste inspeciona cabeçalho real/MIME e não implementa antivírus ou decodificação
  completa/recompressão de imagens. Originais não são executados nem publicados como código.

## Verificações finais

- Suíte completa: **163 testes, 1.159 asserções, todos aprovados**.
- Três novos testes de regressão/segurança, incluindo assinaturas válidas na rota
  genérica removida, JSON negado com debug ligado e excesso de fotos/corpo de requisição.
- Executor InnoDB final: oito disputas com vinte workers e rollback por falha de histórico, aprovado.
- Build do Vite, compilação Blade, Laravel Pint e git diff --check aprovados.
- Banco principal sem OS com o marcador de fixture do executor; nenhum os_audit_* permaneceu no servidor.
- Registros operacionais presentes no banco principal foram mantidos; a auditoria não executou comandos de escrita nesse banco.
- .env conferido por hash e preservado. Nenhuma migration, dependência ou configuração global alterada.
- Rota de fotografia conferida com web/auth/auth.session; rotas storage.local e storage.local.upload ausentes.
- public/storage ausente, armazenamento privado e SQLite de revisão continuam ignorados pelo Git.
- Commit inicial 6f16304 preservado; índice sem arquivos preparados e sem remoto/push.

## Arquivos desta auditoria

Correções: app/Services/ServiceOrders/OrderWorkflow.php, config/filesystems.php,
bootstrap/app.php. Regressões e permissões adicionais em
tests/Feature/ServiceOrderManagementTest.php. Executor novo:
tests/Integration/mysql-concurrency.php. Documentação neste arquivo e em
docs/service-orders.md/README.md.

O módulo anterior continua sem commit. Não foi criado commit, remoto ou push.
Nenhuma migration foi alterada e nenhum módulo novo foi iniciado.
