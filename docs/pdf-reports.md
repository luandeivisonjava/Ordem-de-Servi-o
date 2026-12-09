# Geração de relatórios PDF e extratos de conta

## Documentos disponíveis

Todos os relatórios administrativos têm PDF: visão gerencial, OS, financeiro/fluxo de caixa,
contas gerais, contas a receber, contas a pagar, posição de estoque, movimentos, reservas,
equipe, clientes, equipamentos e histórico de atendimentos dos equipamentos.

O PDF representa as mesmas colunas e fórmulas do HTML/CSV. Novas colunas documentais também
foram incluídas nas consultas compartilhadas: entrada/saída financeira, composição de contas,
responsável/observação dos movimentos e responsável comprovado na conclusão da OS.
O histórico de equipamentos complementa os rankings sem substituir ou remover essa funcionalidade.

Não é gerada cobrança, movimentação financeira, reserva, alteração de status ou outro efeito
operacional ao baixar um documento.

## Dependências e compatibilidade

| Pacote direto | Versão instalada | Responsabilidade |
| --- | --- | --- |
| dompdf/dompdf | 3.1.6 | Renderizar HTML UTF-8 das páginas |
| setasign/fpdi | 2.6.11 | Importar e reunir páginas dos blocos gerados no servidor |
| setasign/fpdf | 1.8.2 | Backend do documento reunido e numeração global |

Transitivos novos: dompdf/php-font-lib 1.0.2, dompdf/php-svg-lib 1.0.2,
masterminds/html5 2.13.0 e sabberworm/php-css-parser 9.5.0.
Não houve atualização ou remoção de pacotes anteriores. O composer.lock registra as versões.

A integração não depende de um wrapper específico de Laravel: classes Composer são chamadas
pela camada Services/Reports, compatível e testada com Laravel 13 e PHP 8.3.33. Composer
selecionou FPDF 1.8.2 compatível com a plataforma sem GD; versões mais novas do pacote exigem
essa extensão. Não foi ignorado requisito de plataforma nem alterado php.ini.
FPDI importa apenas PDFs intermediários produzidos pela própria aplicação; não processa PDFs
arbitrários enviados por usuários ou URLs. Composer audit deve continuar sendo executado nas atualizações.

## Fluxo de geração

1. Middleware e Form Request autenticam, autorizam e validam filtros.
2. A captura revalida usuário ativo/versão de acesso e Policy com os registros atuais.
3. Indicadores e detalhes são lidos na mesma visão REPEATABLE READ/READ ONLY no MySQL/MariaDB.
4. Detalhes avançam por keyset de 500, com identidade única e limite superior inicial.
5. Snapshot NDJSON fica em storage/app/private/report-temporary; a transação é encerrada.
6. Dompdf recebe blocos de até 100 linhas, também limitados por volume de texto. Gráficos longos
   são divididos em blocos de até 100 referências. Nenhum DOM recebe todo o relatório extenso.
7. FPDI reúne as páginas e FPDF acrescenta numeração global. São produzidos bytes do PDF final.
8. A resposta oferece download privado/no-store e nosniff; temporários da requisição são removidos.

A captura e o CSV são processados por blocos. **O PDF final não tem streaming real**: páginas,
objetos importados e bytes finais ficam em memória. O uso cresce com o tamanho do documento final,
embora o DOM e os registros de banco não sejam carregados integralmente de uma só vez.
A renderização, inclusive anexos, não executa SQL. Não há transação de banco aberta durante a renderização
ou o download, nem arquivos financeiros gravados em diretórios públicos.

Limites em config/reports.php: 5.000 linhas por seção PDF, 100.000 CSV e 30 segundos de captura,
verificados entre registros. Limites excedidos retornam validação; não há corte silencioso de dados.
A verificação de tempo não cancela SQL já em execução. Extratos têm limite por seção/anexo.
Encerramentos abruptos são tratados pela limpeza periódica descrita abaixo.

## Limpeza automática dos temporários privados

O comando `php artisan reports:clean-temporary` está agendado a cada dez minutos em
`routes/console.php`. Em produção, o scheduler Laravel precisa estar ativo: executar
`php artisan schedule:run` a cada minuto pelo cron/agendador do servidor, com o mesmo usuário
e permissões de armazenamento da aplicação. Nenhuma configuração global foi alterada nesta etapa.

A retenção padrão é de uma hora, configurável em `config/reports.php` pela chave
`temporary_retention_seconds` (mínimo efetivo: 60 segundos). O prazo é contado a partir da
criação da geração, sem depender da data dos dados financeiros. Uma geração inativa expirada
será removida na próxima execução; gerações recentes permanecem até expirar.

Cada captura usa `storage/app/private/report-temporary/generation-<identificador aleatório>`
para o `snapshot.ndjson`. Cada renderização usa
`storage/app/private/report-pdf-cache/generation-<identificador aleatório>` para partes PDF,
cache de fontes e temporários internos do Dompdf. PdfAssembler importa essas partes e não cria
outra área de armazenamento. Nada é colocado em diretórios públicos.

Cada geração mantém um bloqueio exclusivo de arquivo `.lease` desde sua criação até o fim do
uso. A limpeza tenta adquirir esse bloqueio sem esperar: **uma geração ativa é preservada mesmo
após o prazo de retenção**. O sistema operacional libera o bloqueio após a morte do processo;
uma futura execução pode então remover os órfãos expirados. A limpeza normal no encerramento
da requisição continua ocorrendo imediatamente, incluindo o cache específico daquela geração.

Um bloqueio permanente `.cleanup.lock` por raiz serializa criação e remoção. Dois limpadores
podem executar juntos sem remover arquivos em uso ou causar conflitos na remoção; a geração
ativa não mantém o bloqueio da raiz durante a renderização. Estes bloqueios exigem filesystem
local com suporte coerente a `flock`; storage compartilhado entre servidores deve ser validado
antes de uso. Os pequenos arquivos `.cleanup.lock` são infraestrutura e não são removidos.

Somente as duas raízes fixas e pastas de geração reconhecidas com `.lease` são elegíveis.
Links simbólicos, junctions e caminhos redirecionados são recusados; documentos permanentes,
arquivos de usuários e entradas avulsas não são candidatos. Arquivos planos da implementação
anterior (`snapshot-*`, `pdf-part-*`, nomes abreviados `sna*.tmp`/`pdf*.tmp` no Windows
e antigo cache compartilhado) não possuem lease e são
preservados: sua remoção exige identificar a finalidade e garantir que os workers antigos
tenham terminado. Não se presume inatividade desses arquivos pela idade.

Falhas de permissão ou remoção não interrompem as outras gerações: o comando contabiliza falhas,
retorna código 1 e registra aviso genérico, sem caminhos, nomes de arquivos, exceções completas,
valores ou dados pessoais. A pasta com falha permanece elegível para nova tentativa.
O comando retorna somente contagens agregadas. Sem falhas, retorna código 0.

Os testes cobrem expiração, retenção configurável, arquivos recentes e ativos, processo externo
mantendo lease, morte desse processo, dois limpadores simultâneos, isolamento de diretórios,
links/junctions, falha de remoção simulada e repetição. Uma renderização real também executa
a limpeza enquanto os arquivos PDF e o snapshot estão ativos e valida o documento resultante.

Validação desta alteração: suíte completa com 580 testes aprovados, 3.676 assertions e zero
falhas. A verificação específica final de limpeza passou em 10 testes/39 assertions, incluindo
junction real no Windows e processos concorrentes. Pint, `schedule:list` e `git diff --check`
também passaram. A falha de permissão é simulada de forma determinística, sem alterar ACLs
do armazenamento da aplicação.

## Aparência e paginação

Fundo branco, texto escuro, azul, DejaVu Sans Unicode, identificação Controle de Serviços,
nome do documento, datas efetivas, filtros, horário/fuso e numeração global das páginas.
Não foram inventados razão social, CNPJ, endereço ou logotipo de empresa: esses dados não
estão configurados no projeto. A identificação disponível é a do sistema.

Tabelas repetem cabeçalhos nas páginas seguintes. Formato A4 para documentos menores e A3
para muitas colunas, com paisagem quando necessário. Para preservar legibilidade, documentos
A3 devem ser impressos nesse formato ou ter a escala de impressão revisada.

Dinheiro usa Money e centavos inteiros, com formato R$ 1.234,56; estoque conserva três casas.
Células extensas são identificadas na tabela e apresentadas integralmente abaixo, em texto
paginável, sem truncamento. Sequências muito longas recebem oportunidades invisíveis de quebra;
valores monetários não são divididos. O conteúdo é escapado como texto, sem aceitar HTML de usuário.

Dompdf tem PHP, JavaScript e recursos remotos desabilitados; chroot é restrito ao cache privado
necessário e às fontes da biblioteca. Não se importam comprovantes privados ou caminhos físicos
para dentro do documento.

## Extrato individual de conta

Entradas: `/admin/finance/accounts/{account}/statement` e
`/financial-accounts/{account}/statement`. A Policy view da conta é aplicada antes de iniciar
a captura e novamente sobre a conta e o usuário atuais dentro da leitura consistente.
Isso impede utilizar uma instância antiga autorizada depois da troca de proprietário da conta.

Apresenta: ID, contraparte, descrição, categoria, origem avulsa/OS, criação, vencimento,
situação atual, original, desconto, acréscimo, líquido, liquidações brutas, total de estornos,
liquidação efetiva, saldo restante e saldo exigível. Cancelamento não é pagamento: a liquidação
não é inventada; o saldo contábil sem liquidação pode continuar positivo, com saldo exigível zero
na conta cancelada. Vencimento usa a regra overdue já existente.

Todos os lançamentos da conta aparecem cronologicamente por occurred_at/id, com tipo,
descrição, valor, forma, responsável e ID do original estornado. Não se limita à página visível.
Perfis internos já autorizados também recebem anexo cronológico do histórico administrativo:
cadastro/edição, descontos, cancelamento, liquidações, estornos e justificativas.
Esse anexo usa a mesma transação da captura principal e não é entregue a clientes.

Cliente só acessa conta a receber do próprio Customer. Atendente só acessa conta vinculada a OS.
Financeiro, admin e viewer seguem as Policies existentes. Técnico não acessa extratos financeiros.
O documento não substitui o histórico financeiro completo do cliente.

## Medições realizadas

Ensaio reproduzível com SQLite em memória e fixtures isoladas, PHP 8.3.33, limite 128 MB,
Windows. Tempos de uma execução local, sem carga simultânea; não são garantia para produção:

| OS no documento | Captura | Renderização/reunião | Pico PHP total | Tamanho PDF |
| --- | --- | --- | --- | --- |
| 500 | 13,68 ms | 5,19 s | 96.468.992 bytes | 291.875 bytes |
| 5.000 | 122,50 ms | 60,48 s | 102.760.448 bytes | 2.893.502 bytes |

O custo da renderização não prolongou a transação. O conjunto tem campos usuais de OS e múltiplas
páginas; textos excepcionalmente extensos e outros relatórios podem consumir mais tempo/memória.
O benchmark não representa milhões de registros, vários usuários simultâneos ou tempos de rede.

```powershell
php tests/Integration/report-pdf-performance.php --run-memory 500
php tests/Integration/report-pdf-performance.php --run-memory 5000
```

O script exige --run-memory, recusa o banco se não for SQLite :memory:, não usa dados principais
e salva amostras apenas no diretório temporário do sistema. Neste Windows, usar o executável PHP
com pdo_sqlite funcional, conforme instruções do README.

## Testes e inspeção

ReportDocumentsTest valida Content-Type, nome do arquivo, assinatura/EOF, conteúdo não vazio,
perfis por URL direta, estados financeiros, estornos, múltiplos pagamentos, dados compartilhados,
blocos, textos longos e ausência de SQL durante renderização. Asserções anteriores foram preservadas.

REPORT_PDF_TEXT_BINARY permite apontar para pdftotext. Na validação desta entrega, Poppler
portátil foi utilizado fora do repositório para extrair texto, verificar páginas e renderizar
amostras PNG. Não foi instalado como dependência do projeto nem em configuração global.
REPORT_PDF_ARTIFACT_DIR define, somente no processo de testes, onde guardar amostras de revisão.
Sem extrator disponível, continuam obrigatórias as verificações estruturais e dos dados capturados;
a revisão visual/textual deve ser repetida na homologação.
O phpunit.xml reserva 256 MB somente ao processo de testes, pois a suíte completa mantém mais
estruturas de instrumentação e documentos do que uma requisição isolada. A execução integral com
128 MB foi interrompida no cenário multipágina; com 256 MB todos os cenários passaram.
Não foi alterado o limite do PHP da aplicação, que continuou em 128 MB no benchmark de 5.000 OS.

Antes de produção: repetir na plataforma real, revisar timeout PHP/FPM/proxy e quantidade de
workers. Um documento de 5.000 OS levou cerca de um minuto neste ambiente e ocupa um worker
sincrônico. Não há fila de documentos nesta etapa. Reduzir o limite configurado quando necessário,
sem truncar documentos. O fuso permanece UTC, a ser confirmado com a operação.
