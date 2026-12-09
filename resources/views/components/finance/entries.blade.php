@props(['entries','portal'=>false,'account'=>null])
<x-tables.table caption="Lançamentos financeiros"><x-slot:head><tr><th>Data efetiva</th><th>Operação</th><th>Valor</th><th>Forma</th>
@unless($portal)<th>Responsável</th>
@endunless<th>Comprovante</th><th>Situação</th></tr></x-slot:head>
@forelse($entries as $entry)<tr><td class="whitespace-nowrap">{{ $entry->occurred_at->format('d/m/Y H:i') }}</td><td><p>{{ $entry->kind==='reversal' ? 'Estorno':(($entry->relationLoaded('account') ? $entry->account->type : ($account?->type ?? 'receivable'))==='receivable' ? 'Recebimento':'Pagamento') }}</p>
@if(!$portal && $entry->relationLoaded('account'))<a class="mt-1 block max-w-64 break-words text-xs text-blue-300" href="{{ route('admin.finance.accounts.show',$entry->financial_account_id) }}">{{ $entry->account_description_snapshot }}</a>
@endif
@unless($portal)<p class="mt-1 max-w-64 break-words text-xs text-muted">{{ $entry->notes }}</p>
@endunless</td><td class="whitespace-nowrap">{{ \App\Support\Money::format($entry->amount_cents) }}</td><td>{{ \App\Services\Finance\FinancialService::METHODS[$entry->payment_method] }}</td>
@unless($portal)<td>{{ $entry->performedBy->name }}</td>
@endunless<td>
@if($entry->receipt_path)<a class="text-blue-300" href="{{ route('financial-receipts.show',$entry) }}">Baixar</a>
@else<span class="text-muted">—</span>
@endif</td><td>
@if($entry->kind==='reversal')Estorno confirmado @elseif($entry->reversal)Estornado @else Confirmado @endif
@if(!$portal && $account && $entry->kind==='settlement' && !$entry->reversal)@can('administrative',\App\Models\FinancialAccount::class)<details class="mt-2 min-w-48"><summary class="cursor-pointer text-red-300">Estornar</summary><form method="POST" action="{{ route('admin.finance.entries.reverse',[$account,$entry]) }}" class="mt-3 space-y-3">
@csrf<input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}"><label class="block text-xs">Justificativa obrigatória<textarea name="notes" class="form-control mt-1" required maxlength="5000"></textarea></label><label class="block text-xs">Data efetiva<input class="form-control mt-1" type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\TH:i') }}" required></label><x-finance.confirmation /><x-buttons.button variant="danger" type="submit">Confirmar estorno integral</x-buttons.button></form></details>
@endcan @endif
</td></tr>
@empty<tr><td colspan="7" class="text-muted">Nenhum lançamento registrado.</td></tr>
@endforelse
</x-tables.table>
<div class="mt-4">{{ $entries->links('components.navigation.pagination') }}</div>
