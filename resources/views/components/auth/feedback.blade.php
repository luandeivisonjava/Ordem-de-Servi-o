@if(session('status'))
 <x-alerts.alert variant="success" class="mb-5">{{ session('status') }}</x-alerts.alert>
@endif
