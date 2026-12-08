@props(['customer','equipments'])
@can('viewAny',\App\Models\Equipment::class)
<section class="mt-6">
 <x-cards.card title="Equipamentos cadastrados" :description="$customer->equipments_count.' equipamento(s) deste cliente.'">
  <x-slot:actions>@can('create',\App\Models\Equipment::class)<x-buttons.button :href="route('admin.equipments.create',['customer_id'=>$customer->id])">Cadastrar equipamento</x-buttons.button>@endcan</x-slot:actions>
  @if($equipments->isEmpty())<p class="text-sm text-muted">Este cliente ainda não possui equipamentos cadastrados.</p>
  @else
   <x-admin.equipments.table :equipments="$equipments" :show-customer="false" />
   <div class="mt-5">{{ $equipments->links('components.navigation.pagination',['resourceLabel'=>'equipamentos']) }}</div>
  @endif
 </x-cards.card>
</section>
@endcan
