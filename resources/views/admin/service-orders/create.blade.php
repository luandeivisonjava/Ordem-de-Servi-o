@extends('admin.service-orders.layout')
@php($title='Abrir ordem de serviço | Controle de Serviços')
@section('order-content')
 <a class="text-sm text-blue-300" href="{{ route('admin.service-orders.index') }}">Ordens de serviço</a><h1 class="mb-6 mt-4 text-3xl font-semibold">Abrir ordem de serviço</h1>
 <x-cards.card title="Localizar cliente e equipamento" description="Pesquise antes de preencher o atendimento. Até 20 clientes e 50 equipamentos por pesquisa.">
 <form method="GET" class="grid gap-4 sm:grid-cols-3"><x-service-orders.input name="customer_search" label="Pesquisar cliente" :value="request('customer_search')" maxlength="100" /><x-forms.select-field name="customer_id" label="Cliente para a pesquisa" :options="[''=>'Selecione']+$customers->pluck('name','id')->all()" :value="$selectedCustomer?->id" /><x-service-orders.input name="equipment_search" label="Pesquisar equipamento ou série" :value="request('equipment_search')" maxlength="100" /><x-buttons.button type="submit" variant="secondary">Atualizar opções</x-buttons.button></form>
 </x-cards.card>
 <form method="POST" action="{{ route('admin.service-orders.store') }}" class="mt-6 space-y-6" data-order-create data-equipment-url="{{ route('admin.service-orders.equipment-options') }}">@csrf
 <x-cards.card title="Atendimento"><div class="grid gap-5 md:grid-cols-2">
 <x-admin.equipments.lookup name="customer_id" label="Cliente" kind="customers" :options="$customers" :selected="$selectedCustomer" required />
 <x-forms.select-field name="equipment_id" label="Equipamento do cliente" :options="[''=>'Selecione um cliente e equipamento']+$equipments->mapWithKeys(fn($equipment)=>[$equipment->id=>$equipment->name.($equipment->serial_number ? ' · '.$equipment->serial_number : '')])->all()" required data-order-equipment />
 <p class="text-xs text-muted md:col-span-2" data-equipment-feedback aria-live="polite">Sem JavaScript, selecione o cliente na pesquisa acima e atualize as opções.</p>
 <x-forms.select-field name="service_type" label="Tipo de atendimento" :options="\App\Enums\ServiceOrderType::options()" required />
 <x-forms.select-field name="priority" label="Prioridade" :options="\App\Enums\ServiceOrderPriority::options()" value="normal" required />
 <x-forms.select-field name="assigned_technician_id" label="Técnico responsável" :options="[''=>'Não atribuído']+$technicians->pluck('name','id')->all()" />
 <x-service-orders.input name="estimated_completion_at" label="Previsão de conclusão" type="datetime-local" />
 </div></x-cards.card>
 <x-cards.card title="Relato e observações"><div class="space-y-5"><x-service-orders.input name="reported_problem" label="Problema relatado pelo cliente" multiline required maxlength="5000" /><x-service-orders.input name="initial_observations" label="Observações iniciais do recebimento" multiline maxlength="5000" /><x-service-orders.input name="internal_notes" label="Notas internas — não disponíveis no portal" multiline maxlength="5000" /></div></x-cards.card>
 <p class="text-sm text-muted">O número será gerado automaticamente. O recebimento e as cinco fotografias serão registrados na próxima etapa.</p><x-buttons.button type="submit">Abrir OS e continuar para recebimento</x-buttons.button>
 </form>
@endsection
