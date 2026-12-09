@props(['account'])
<form method="POST" enctype="multipart/form-data" action="{{ route('admin.finance.accounts.settle',$account) }}" class="space-y-4">
@csrf
<input type="hidden" name="operation_key" value="{{ old('operation_key',\Illuminate\Support\Str::uuid()) }}">
<div class="grid gap-4 sm:grid-cols-2"><x-service-orders.input name="amount" label="Valor (R$)" inputmode="decimal" placeholder="0,00" required maxlength="15" /><x-forms.select-field name="payment_method" label="Forma de pagamento" :options="\App\Services\Finance\FinancialService::METHODS" required /><x-service-orders.input name="occurred_at" label="Data e hora efetivas" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required /><x-service-orders.input name="transaction_reference" label="Identificador da transação (opcional)" maxlength="150" /></div>
<x-service-orders.input name="notes" label="Observação / justificativa" multiline required maxlength="5000" />
<label class="block text-sm">Comprovante opcional (PDF, JPEG, PNG ou WEBP; até 10 MB)<input class="form-control mt-2" type="file" name="receipt" accept="application/pdf,image/jpeg,image/png,image/webp"></label>
<x-finance.confirmation /><x-buttons.button type="submit">{{ $account->type==='receivable' ? 'Registrar recebimento':'Registrar pagamento' }}</x-buttons.button>
</form>
