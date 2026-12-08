@extends('layouts.'.$context)

@php
    $contexts = ['public' => 'Público', 'admin' => 'Administrativo', 'customer' => 'Cliente'];
    $title = 'Demonstração — '.$contexts[$context].' | Controle de Serviços';
    $userName = $context === 'admin' ? 'Ana Oliveira' : 'Carlos Santos';
    $navigation = [
        ['label' => $context === 'public' ? 'Apresentação' : 'Visão geral', 'href' => '#overview', 'active' => true],
        ['label' => 'Componentes', 'href' => '#components'],
        ['label' => 'Formulários', 'href' => '#fields'],
    ];
@endphp

@section('header-actions')
    @if($context === 'public')
        <x-buttons.button variant="secondary" data-dialog-open="demo-access">Criar conta</x-buttons.button>
        <x-buttons.button data-dialog-open="demo-access">Entrar</x-buttons.button>
    @endif
@endsection

@section('notifications')
    <x-buttons.button variant="secondary" data-dialog-open="demo-notifications" aria-label="Visualizar notificações de demonstração">Notificações <x-badges.badge>2</x-badges.badge></x-buttons.button>
@endsection

@section('profile-menu')
    <x-navigation.link href="#profile">Meu perfil</x-navigation.link>
    <x-buttons.button variant="secondary" data-dialog-open="demo-access" class="mt-2 w-full">Sair</x-buttons.button>
@endsection

@section('content')
    <div class="space-y-8">
        <section id="overview" class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-muted">Fundação visual · demonstração temporária</p>
                    <h1 class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">Layout {{ mb_strtolower($contexts[$context]) }}</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-muted">Revisão dos componentes do Controle de Serviços. Todos os dados são estáticos e as ações não alteram informações.</p>
                </div>
                <x-badges.badge variant="neutral">Ambiente de demonstração</x-badges.badge>
            </div>
            <nav aria-label="Selecionar layout" class="flex flex-wrap gap-2">
                @foreach($contexts as $key => $label)
                    <x-navigation.link :href="route('demo.layouts', ['context' => $key])" :active="$context === $key">{{ $label }}</x-navigation.link>
                @endforeach
            </nav>
            <x-alerts.alert>Esta página é exclusiva para validação visual. Entrar, cadastrar e sair apenas abrem um aviso de demonstração.</x-alerts.alert>
        </section>

        <section id="components" aria-labelledby="components-title" class="space-y-4">
            <h2 id="components-title" class="text-lg font-semibold">Cards e estados</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <x-cards.card title="Visão organizada" description="Uma base consistente para as próximas telas.">
                    <p class="text-sm leading-6 text-muted">Superfícies, bordas e tipografia compartilham a mesma identidade visual.</p>
                    <x-slot:footer><x-badges.badge>Informação</x-badges.badge></x-slot:footer>
                </x-cards.card>
                <x-cards.card title="Interações claras" description="Estados visuais para orientar a navegação.">
                    <div class="flex flex-wrap gap-2"><x-badges.badge variant="success">Sucesso</x-badges.badge><x-badges.badge variant="warning">Atenção</x-badges.badge><x-badges.badge variant="danger">Erro</x-badges.badge></div>
                    <x-slot:footer><p class="text-xs text-muted">Rótulos ilustrativos, sem regras de negócio.</p></x-slot:footer>
                </x-cards.card>
                <x-cards.card title="Interface adaptável" description="Componentes preparados para diferentes telas.">
                    <p class="text-sm leading-6 text-muted">No celular, abra o menu do header para visualizar a navegação.</p>
                    <x-slot:footer><x-buttons.button data-dialog-open="demo-modal">Abrir modal</x-buttons.button></x-slot:footer>
                </x-cards.card>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <x-cards.card id="fields" title="Campos de formulário" description="Amostras de preenchimento, ajuda e validação visual.">
                <div class="space-y-5">
                    <x-forms.field id="demo-name" label="Nome" hint="Valor estático para demonstração." :required="true">
                        <x-forms.input id="demo-name" name="demo_name" value="Mariana Silva" autocomplete="off" required aria-describedby="demo-name-hint" />
                    </x-forms.field>
                    <x-forms.field id="demo-category" label="Categoria">
                        <x-forms.select id="demo-category" name="demo_category"><option value="">Selecione uma opção</option><option>Exemplo A</option><option>Exemplo B</option></x-forms.select>
                    </x-forms.field>
                    <x-forms.field id="demo-email" label="E-mail" error="Exemplo visual de um campo inválido.">
                        <x-forms.input id="demo-email" name="demo_email" type="email" value="exemplo" :invalid="true" aria-describedby="demo-email-error" />
                    </x-forms.field>
                    <x-forms.field id="demo-notes" label="Observações">
                        <x-forms.textarea id="demo-notes" name="demo_notes" rows="3" placeholder="Digite um texto para testar o campo." />
                    </x-forms.field>
                    <x-forms.field id="demo-disabled" label="Campo desabilitado">
                        <x-forms.input id="demo-disabled" name="demo_disabled" value="Indisponível nesta amostra" disabled />
                    </x-forms.field>
                </div>
            </x-cards.card>

            <div class="space-y-6">
                <x-cards.card title="Botões" description="Variações e estados de interação.">
                    <div class="flex flex-wrap gap-3">
                        <x-buttons.button data-dialog-open="demo-modal">Primário</x-buttons.button>
                        <x-buttons.button variant="secondary" data-dialog-open="demo-modal">Secundário</x-buttons.button>
                        <x-buttons.button variant="danger" data-dialog-open="demo-modal">Perigo</x-buttons.button>
                        <x-buttons.button :disabled="true">Desabilitado</x-buttons.button>
                    </div>
                </x-cards.card>
                <x-cards.card title="Alertas" description="Mensagens ilustrativas com texto e cor.">
                    <div class="space-y-3">
                        <x-alerts.alert variant="success">Sucesso: exemplo de confirmação visual.</x-alerts.alert>
                        <x-alerts.alert variant="warning">Atenção: exemplo de orientação ao usuário.</x-alerts.alert>
                        <x-alerts.alert variant="danger">Erro: exemplo de mensagem de falha.</x-alerts.alert>
                    </div>
                </x-cards.card>
                <x-cards.card id="profile" title="Identificação de exemplo" description="Dados estáticos, sem sessão autenticada.">
                    <p class="text-sm text-muted">{{ $userName }} · {{ $contexts[$context] }}</p>
                </x-cards.card>
            </div>
        </div>
    </div>

    <x-modals.modal id="demo-modal" title="Modal de demonstração">
        <p class="text-sm leading-6 text-muted">Confira o contraste, o espaçamento e a navegação por teclado. Use Escape ou o botão abaixo para fechar.</p>
        <x-slot:footer><x-buttons.button data-dialog-close="demo-modal">Fechar demonstração</x-buttons.button></x-slot:footer>
    </x-modals.modal>
    <x-modals.modal id="demo-access" title="Ação de demonstração">
        <p class="text-sm leading-6 text-muted">Esta etapa não implementa autenticação, cadastro ou encerramento de sessão.</p>
    </x-modals.modal>
    <x-modals.modal id="demo-notifications" title="Notificações de demonstração">
        <ul class="space-y-3 text-sm text-muted"><li>Primeiro exemplo de notificação visual.</li><li>Segundo exemplo de notificação visual.</li></ul>
    </x-modals.modal>
@endsection
