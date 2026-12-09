@props(['compact'=>false])
<input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
<label class="flex items-start gap-3 text-sm leading-6"><input class="mt-1 accent-accent" type="checkbox" name="confirmed" value="1" required>Confirmo esta operação. O histórico será preservado; correções exigem nova movimentação.</label>
