# Fundação Blade

Os layouts são usados com `@extends('layouts.public')`, `layouts.admin` ou
`layouts.customer`. O conteúdo pertence a `@section('content')`.
Os layouts atendem a landing page, a autenticação e os painéis iniciais.

## Contrato dos layouts

- `$title`: título do documento, com padrão Controle de Serviços.
- `$navigation`: lista de `['label' => 'Texto', 'href' => '/rota-real', 'active' => false]`.
- Layout público: `$loginUrl` e `$registerUrl`. Os botões aparecem somente quando
  suas URLs são fornecidas por uma tela que tenha essas rotas implementadas.
- Layouts administrativo e cliente: `$userName` e seções opcionais
  `notifications` e `profile-menu`.
- Todos aceitam a seção `header-actions` e stacks `styles` e `scripts`.
- `profile-menu` recebe os links reais do perfil e o formulário
  POST de saída com CSRF. O layout não realiza autenticação nem define endpoints.

## Componentes

| Componente | Propriedades / slots |
| --- | --- |
| `buttons.button` | `href`, `variant` (primary, secondary, danger), `type`, `disabled` |
| `cards.card` | `title`, `description`; slots padrão, `actions`, `footer` |
| `forms.field` | `id`, `label`, `hint`, `error`, `required`; slot do controle |
| `forms.input`, `forms.select`, `forms.textarea` | `id`, `name`, `invalid`; atributos HTML nativos |
| `tables.table` | `caption` obrigatório; slot `head` com uma linha de cabeçalhos, padrão com linhas de dados |
| `modals.modal` | `id`, `title`; slots padrão e `footer` |
| `alerts.alert`, `badges.badge` | `variant`: info, success, warning, danger, neutral |
| `navigation.link` | `href`, `active` |
| `navigation.menu` | `items`, `label` |
| `navigation.profile` | `userName`; slot para ações reais |

Campos recebem `required`, `autocomplete`, `type` e demais atributos no controle.
Associe dicas e erros usando `aria-describedby="field-id-hint field-id-error"`
somente para os elementos presentes, e passe `:invalid="true"` quando necessário.
Os controles não consultam sessão, banco ou validação de backend.

Para abrir um modal, use um botão com `data-dialog-open="modal-id"`.
Para fechar, use `data-dialog-close="modal-id"`. Escape e contenção de foco
são fornecidos pelo elemento dialog nativo.

As cores semânticas estão em `resources/css/app.css`, no bloco `@theme` do
Tailwind 4. Não é necessário criar tailwind.config.js. Use `bg-canvas`,
`bg-surface`, `bg-secondary`, `text-content`, `text-muted` e `bg-accent`.
As variantes são mapas de classes completas para permitir detecção no build.

## Execução

Na raiz do projeto, execute `npm ci` ao preparar um novo ambiente.
Em terminais separados, execute `php artisan serve` e `npm run dev`.
Para produção, execute `npm run build`. Para validar templates, execute
`php artisan view:cache` e depois `php artisan view:clear` no desenvolvimento.
A rota inicial apresenta `public.home`, a landing page comercial. A demonstração
permanece em `/demo/layouts` no ambiente local. As próximas telas deverão
escolher explicitamente seu layout.

## Landing page

As seções estão em `components/public/landing`. A view principal ativa `$landing`
para usar o header compacto e o footer institucional completo; esse comportamento
é opcional e não altera a apresentação padrão das outras telas.

Login e cadastro de clientes usam os formulários reais em `components/auth`,
compartilhados entre modais e telas próprias. O módulo de diálogos abre
automaticamente o modal com erros de validação e direciona o foco ao campo inválido.
A recuperação de senha utiliza telas próprias e o Password Broker do Laravel.

Dashboard e registro fotográfico usam exclusivamente dados e ilustrações de exemplo.

## Gestão de clientes

As páginas estão em `admin/customers` e compartilham `admin.customers.layout`.
Os componentes específicos ficam em `components/admin/customers`, reutilizando
os controles, cards, alertas, botões e tabela globais. Criação e edição usam o mesmo formulário.
A paginação usa o paginator do Laravel com uma apresentação em português.

O layout administrativo aceita `$navigation` explicitamente (preservando a demonstração);
quando omitido, usa `AdminNavigation`, que verifica a CustomerPolicy antes de incluir Clientes.
Views ocultam ações por `@can`, mas a autorização efetiva é feita no backend.
O módulo altera apenas dados comerciais; conta, perfil e vínculo não são editáveis.

## Gestão de equipamentos

Páginas em `admin/equipments` e `admin/equipment-categories`; componentes específicos
em `components/admin/equipments`. Campos comuns e paginação estão em
`components/forms/model-field`, `components/forms/select-field` e
`components/navigation/pagination`. Os componentes de clientes delegam a esses recursos
sem alterar sua API.

O módulo `resources/js/modules/equipments.js` aprimora buscas internas limitadas,
orientação técnica e adição de pares de especificações. O cadastro tem fallback GET
para pesquisa sem JavaScript. Dados e permissões são sempre validados no servidor.
Não há dependências extras, imagens externas, câmera ou upload.
