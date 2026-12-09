<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Support\FinancialQueries;
use App\Support\Money;
use Database\Seeders\FinancialCategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FinancialManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite em memória obrigatório.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
        $this->seed(FinancialCategorySeeder::class);
    }

    private function payload(string $type = 'receivable', array $extra = []): array
    {
        return ['type' => $type, 'customer_id' => $type === 'receivable' ? Customer::factory()->create()->id : null,
            'financial_category_id' => FinancialCategory::where('type', $type)->value('id'), 'description' => 'Conta de teste',
            'counterparty' => 'Fornecedor de teste', 'amount' => '1000.00', 'discount' => '0', 'addition' => '0', 'issued_on' => today()->toDateString(),
            'due_on' => today()->addDays(10)->toDateString(), 'reason' => 'Cadastro de teste', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), ...$extra];
    }

    private function account(string $type = 'receivable', array $extra = []): FinancialAccount
    {
        return app(FinancialService::class)->save($this->admin, $this->payload($type, $extra));
    }

    private function payment(string $amount = '100.00', array $extra = []): array
    {
        return ['amount' => $amount, 'payment_method' => 'pix', 'occurred_at' => now()->format('Y-m-d\TH:i'), 'notes' => 'Pagamento de teste', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), ...$extra];
    }

    private function invalid(callable $call): void
    {
        try {
            $call();
            $this->fail('Esperava validação financeira.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function order(string $status = 'approved', ?User $tech = null): ServiceOrder
    {
        $equipment = Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Falha', 'priority' => 'normal', 'service_type' => 'repair', 'assigned_technician_id' => $tech?->id]);
        DB::table('service_orders')->where('id', $order->id)->update(['status' => $status]);
        $order->quotes()->create(['version' => 1, 'subtotal' => '1000.00', 'discount' => '0.00', 'total' => '1000.00', 'status' => $status === 'awaiting_approval' ? 'pending' : ($status === 'rejected' ? 'rejected' : 'approved'), 'prepared_by' => $this->admin->id]);

        return $order->refresh();
    }

    public function test_receivable_creation_computes_values_and_ignores_browser_totals(): void
    {
        $data = $this->payload('receivable', ['amount' => '10.01', 'discount' => '0.02', 'addition' => '0.01', 'net_cents' => 999999, 'settled_cents' => 500]);
        $this->post(route('admin.finance.accounts.store'), $data)->assertRedirect();
        $a = FinancialAccount::sole();
        $this->assertSame(1001, $a->original_cents);
        $this->assertSame(1000, $a->net_cents);
        $this->assertSame(0, $a->settled_cents);
        $this->assertSame(1, $a->histories()->count());
        $this->assertSame('R$ 1.234.567,89', Money::format(123456789));
        $this->assertSame(1, Money::cents('0,01'));
        $this->invalid(fn () => Money::cents(0.1));
        $this->invalid(fn () => Money::cents('1e3'));
    }

    public function test_partial_multiple_and_full_receipts_are_exact_and_idempotent(): void
    {
        $a = $this->account();
        $service = app(FinancialService::class);
        $data = $this->payment('300.00');
        $first = $service->record($this->admin, $a, $data);
        $this->assertSame($first->id, $service->record($this->admin, $a, $data)->id);
        $this->assertSame('partially_paid', $a->refresh()->status);
        $this->assertSame(70000, $a->balance());
        $service->record($this->admin, $a, $this->payment('200.00'));
        $service->record($this->admin, $a, $this->payment('500.00'));
        $this->assertSame('paid', $a->refresh()->status);
        $this->assertSame(0, $a->balance());
        $this->assertSame(3, $a->entries()->count());
        $this->invalid(fn () => $service->record($this->admin, $a, $this->payment('0.01')));
        $this->invalid(fn () => $service->record($this->admin, $a, [...$data, 'amount' => '300.01']));
    }

    public function test_integral_payment_and_excess_or_zero_are_blocked(): void
    {
        $a = $this->account('receivable', ['amount' => '0.30']);
        $s = app(FinancialService::class);
        $this->invalid(fn () => $s->record($this->admin, $a, $this->payment('0.31')));
        $this->invalid(fn () => $s->record($this->admin, $a, $this->payment('0')));
        $s->record($this->admin, $a, $this->payment('0.10'));
        $s->record($this->admin, $a, $this->payment('0.20'));
        $this->assertSame(30, $a->refresh()->settled_cents);
        $this->assertSame('paid', $a->status);
    }

    public function test_payable_partial_full_reversal_and_cancellation_keep_history(): void
    {
        $a = $this->account('payable', ['amount' => '10.55']);
        $s = app(FinancialService::class);
        $e = $s->record($this->admin, $a, $this->payment('4.25'));
        $this->assertSame(630, $a->refresh()->balance());
        $s->record($this->admin, $a, $this->payment('6.30'));
        $this->assertSame('paid', $a->refresh()->status);
        $r = $s->record($this->admin, $a, $this->payment(), $e);
        $this->assertSame(425, $r->amount_cents);
        $this->assertSame(425, $a->refresh()->balance());
        $this->assertSame($r->id, $e->reversal()->sole()->id);
        $this->invalid(fn () => $s->record($this->admin, $a, $this->payment(), $e));
        $this->invalid(fn () => $s->change($this->admin, $a, 'cancel', ['confirmed' => true, 'reason' => 'Cancelar']));
        $last = $a->entries()->where('kind', 'settlement')->latest('id')->first();
        $s->record($this->admin, $a, $this->payment(), $last);
        $s->change($this->admin, $a, 'cancel', ['confirmed' => true, 'reason' => 'Cancelamento justificado']);
        $this->assertSame('cancelled', $a->refresh()->status);
        $this->assertSame(4, $a->entries()->count());
        $this->assertSame(6, $a->histories()->count());
    }

    public function test_receipt_reversal_reopens_balance_without_mutating_original(): void
    {
        $a = $this->account();
        $s = app(FinancialService::class);
        $e = $s->record($this->admin, $a, $this->payment('1000.00'));
        $before = $e->getAttributes();
        $s->record($this->admin, $a, $this->payment(), $e);
        $this->assertEquals($before, $e->refresh()->getAttributes());
        $this->assertSame('pending', $a->refresh()->status);
        $this->assertSame(100000, $a->balance());
        $other = $this->account();
        $this->invalid(fn () => $s->record($this->admin, $other, $this->payment(), $e));
        $this->assertSame(0, $other->refresh()->settled_cents);
    }

    public function test_overdue_is_derived_and_filters_do_not_overwrite_status(): void
    {
        $a = $this->account('receivable', ['issued_on' => today()->subDays(10)->toDateString(), 'due_on' => today()->subDay()->toDateString()]);
        $this->assertTrue($a->overdue());
        $this->assertSame('pending', $a->status);
        $this->assertSame(1, FinancialQueries::accounts(['status' => 'overdue'])->count());
        app(FinancialService::class)->record($this->admin, $a, $this->payment('1000.00'));
        $this->assertFalse($a->refresh()->overdue());
        $this->assertSame(0, FinancialQueries::accounts(['status' => 'overdue'])->count());
    }

    public function test_cash_uses_effective_dates_and_inverse_reversals_not_pending_accounts(): void
    {
        $s = app(FinancialService::class);
        $a = $this->account('receivable', ['issued_on' => today()->subMonth()->toDateString()]);
        $p = $this->account('payable');
        $e = $s->record($this->admin, $a, $this->payment('10.01', ['occurred_at' => today()->subDay()->format('Y-m-d\T12:00')]));
        $s->record($this->admin, $p, $this->payment('3.02'));
        $s->record($this->admin, $a, $this->payment(), $e);
        $cash = FinancialQueries::cash(['period' => 'today']);
        $this->assertSame(0, $cash['incoming']);
        $this->assertSame(1303, $cash['outgoing']);
        $this->assertSame(-1303, $cash['balance']);
        $this->assertSame(-302, $cash['accumulated']);
        $this->assertSame(2, $cash['cashEntries']->total());
        $this->assertSame('-1001', (string) $cash['methods']->sole()->total);
        $this->assertSame('302', (string) $cash['expenseCategories']->sole()->total);
    }

    public function test_os_approval_creates_single_account_and_delivery_never_pays_it(): void
    {
        $order = $this->order('awaiting_approval');
        app(OrderQuotes::class)->decide($order, $this->admin, ['quote_id' => $order->quotes()->value('id'), 'decision' => 'approved', 'notes' => 'Cliente autorizou presencialmente']);
        $a = $order->financialAccount()->sole();
        $this->assertSame($order->customer_id, $a->customer_id);
        $this->assertSame(100000, $a->net_cents);
        $this->assertSame($a->id, app(FinancialService::class)->fromOrder($order, $this->admin)->id);
        app(FinancialService::class)->record($this->admin, $a, $this->payment('300.00'));
        DB::table('service_orders')->where('id', $order->id)->update(['status' => 'ready_for_delivery', 'completed_at' => now()]);
        app(OrderWorkflow::class)->transition($order->refresh(), $this->admin, ['status' => 'delivered', 'delivery_recipient' => 'Cliente']);
        $this->assertSame(70000, $a->refresh()->balance());
        $this->assertSame(1, $a->entries()->count());
        $this->assertSame('delivered', $order->refresh()->status->value);
    }

    public function test_rejected_or_invalid_quote_does_not_generate_or_receive_debt(): void
    {
        $s = app(FinancialService::class);
        $o = $this->order('rejected');
        $this->invalid(fn () => $s->fromOrder($o, $this->admin));
        $this->assertSame(0, FinancialAccount::count());
        $o = $this->order();
        $a = $s->fromOrder($o, $this->admin);
        $o->quotes()->create(['version' => 2, 'subtotal' => '500.00', 'discount' => '0.00', 'total' => '500.00', 'status' => 'approved', 'prepared_by' => $this->admin->id]);
        $this->invalid(fn () => $s->fromOrder($o, $this->admin));
        $this->invalid(fn () => $s->record($this->admin, $a, $this->payment()));
        $this->assertSame(100000, $a->refresh()->net_cents);
    }

    public function test_admin_discount_is_audited_and_cannot_undercut_received_amount(): void
    {
        $a = $this->account();
        $s = app(FinancialService::class);
        $s->record($this->admin, $a, $this->payment('300.00'));
        $s->change($this->admin, $a, 'discount', ['discount' => '100.00', 'confirmed' => true, 'reason' => 'Autorização comercial']);
        $this->assertSame(60000, $a->refresh()->balance());
        $this->invalid(fn () => $s->change($this->admin, $a, 'discount', ['discount' => '800.00', 'confirmed' => true, 'reason' => 'Inválido']));
        $this->assertSame(3, $a->histories()->count());
    }

    public function test_edits_only_before_any_entry_and_history_preserves_previous_snapshots(): void
    {
        $a = $this->account('payable');
        $s = app(FinancialService::class);
        $s->save($this->admin, $this->payload('payable', ['amount' => '200.00']), $a);
        $this->assertSame(100000, $a->histories()->oldest('id')->first()->snapshot['net_cents']);
        $this->assertSame(20000, $a->refresh()->net_cents);
        $s->record($this->admin, $a, $this->payment('100.00'));
        $this->invalid(fn () => $s->save($this->admin, $this->payload('payable'), $a));
        $a->category->update(['name' => 'Nome atualizado']);
        $this->assertNotSame('Nome atualizado', $a->entries()->sole()->category_snapshot);
    }

    public function test_creation_replay_and_inactive_or_wrong_category_are_validated(): void
    {
        $d = $this->payload();
        $s = app(FinancialService::class);
        $a = $s->save($this->admin, $d);
        $this->assertSame($a->id, $s->save($this->admin, $d)->id);
        $this->invalid(fn () => $s->save($this->admin, [...$d, 'amount' => '4.00']));
        $a->category->update(['is_active' => false]);
        $this->invalid(fn () => $s->save($this->admin, $this->payload()));
        $this->invalid(fn () => $s->save($this->admin, $this->payload('payable', ['financial_category_id' => $a->financial_category_id])));
        $this->assertSame(1, FinancialAccount::count());
        $this->seed(FinancialCategorySeeder::class);
        $this->assertFalse($a->category->refresh()->is_active);
        $this->assertSame(14, FinancialCategory::count());
    }

    public static function roles(): array
    {
        return [['admin', 200, true], ['finance', 200, true], ['viewer', 200, false], ['attendant', 403, false], ['technician', 403, false], ['customer', 403, false]];
    }

    #[DataProvider('roles')]
    public function test_role_permissions_are_enforced_by_http(string $role, int $read, bool $write): void
    {
        $user = User::factory()->create(['role' => $role]);
        $a = $this->account();
        $this->actingAs($user)->getJson(route('admin.finance.index'))->assertStatus($read);
        $this->postJson(route('admin.finance.accounts.settle', $a), $this->payment())->assertStatus($write ? 302 : 403);
        if (! $write) {
            $this->assertSame(0, $a->refresh()->settled_cents);
        }
        if ($role !== 'admin') {
            $this->postJson(route('admin.finance.accounts.discount', $a), ['discount' => '1', 'reason' => 'Teste', 'confirmed' => true])->assertForbidden()->assertJsonMissingPath('exception');
        }
    }

    public function test_attendant_only_receives_os_and_technician_never_gets_quote_values(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $o = $this->order('approved', $tech);
        $a = app(FinancialService::class)->fromOrder($o, $this->admin);
        $attendant = User::factory()->create(['role' => 'attendant']);
        $this->actingAs($attendant)->get(route('admin.finance.accounts.show', $a))->assertOk();
        $this->post(route('admin.finance.accounts.settle', $a), $this->payment())->assertRedirect();
        $this->actingAs($tech)->get(route('admin.service-orders.show', $o))->assertOk()->assertDontSee('R$ 1.000,00')->assertDontSee('Orçamentos e versões')->assertDontSee('Financeiro da ordem');
        $this->getJson(route('admin.finance.accounts.show', $a))->assertForbidden()->assertExactJson(['message' => 'Acesso não autorizado.']);
        $this->postJson(route('admin.finance.orders.sync', $o), ['confirmed' => true])->assertForbidden();
    }

    public function test_customer_portal_isolation_and_private_receipts(): void
    {
        Storage::fake('financial_receipts');
        $o = $this->order();
        $a = app(FinancialService::class)->fromOrder($o, $this->admin);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('prova.png', $png);
        $entry = app(FinancialService::class)->record($this->admin, $a, $this->payment('100.00', ['receipt' => $file, 'notes' => 'NOTA FINANCEIRA INTERNA']));
        $this->assertSame($png, Storage::disk('financial_receipts')->get($entry->receipt_path));
        $owner = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        DB::table('customers')->where('id', $a->customer_id)->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->get(route('portal.service-orders.show', $o))->assertOk()->assertSee('Financeiro da ordem')->assertSee('R$ 100,00')->assertDontSee('NOTA FINANCEIRA INTERNA');
        $this->get(route('financial-receipts.show', $entry))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($other)->getJson(route('financial-receipts.show', $entry))->assertForbidden();
        $this->getJson(route('portal.service-orders.show', $o))->assertForbidden();
        $this->getJson(route('admin.finance.accounts.show', $a))->assertForbidden();
        $this->get('/storage/financial/'.$entry->receipt_path)->assertNotFound();
        $this->assertArrayNotHasKey('receipt_path', $entry->toArray());
        $this->assertFalse(config('filesystems.disks.financial_receipts.serve'));
    }

    public function test_upload_content_limits_and_rollback_compensate_files(): void
    {
        Storage::fake('financial_receipts');
        $a = $this->account();
        $s = app(FinancialService::class);
        $this->postJson(route('admin.finance.accounts.settle', $a), $this->payment('1.00', ['receipt' => UploadedFile::fake()->createWithContent('fake.png', 'not an image')]))->assertUnprocessable();
        $this->postJson(route('admin.finance.accounts.settle', $a), $this->payment('1.00', ['receipt' => UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')]))->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER fail_finance_history BEFORE INSERT ON financial_histories BEGIN SELECT RAISE(ABORT, 'Forced audit failure'); END");
        $file = UploadedFile::fake()->createWithContent('prova.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        try {
            $s->record($this->admin, $a, $this->payment('1.00', ['receipt' => $file]));
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame(0, $a->refresh()->settled_cents);
            $this->assertSame(0, FinancialEntry::count());
            $this->assertSame([], Storage::disk('financial_receipts')->allFiles());
        } finally {
            DB::unprepared('DROP TRIGGER fail_finance_history');
        }
    }

    public function test_database_constraints_and_immutable_ledger(): void
    {
        $a = $this->account();
        $e = app(FinancialService::class)->record($this->admin, $a, $this->payment());
        foreach ([fn () => DB::table('financial_entries')->where('id', $e->id)->update(['amount_cents' => 1]), fn () => DB::table('financial_entries')->where('id', $e->id)->delete(), fn () => DB::table('financial_histories')->delete(), fn () => DB::table('financial_accounts')->where('id', $a->id)->update(['settled_cents' => 100001])] as $call) {
            try {
                $call();
                $this->fail('Banco deveria rejeitar alteração.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->delete(route('admin.finance.accounts.show', $a))->assertMethodNotAllowed();
        $this->assertSame(10000, $a->refresh()->settled_cents);
    }

    public function test_filters_confirmation_dates_and_cross_account_reversal_are_protected(): void
    {
        $a = $this->account();
        $other = $this->account();
        $e = app(FinancialService::class)->record($this->admin, $a, $this->payment());
        $this->getJson(route('admin.finance.accounts.index', ['sort' => 'DROP TABLE', 'page' => -1]))->assertUnprocessable();
        $this->get(route('admin.finance.accounts.index', ['until' => today()->toDateString()]))->assertOk();
        $this->getJson(route('admin.finance.cash', ['period' => 'custom', 'from' => '2026-12-10', 'until' => '2026-12-01']))->assertUnprocessable();
        $this->postJson(route('admin.finance.accounts.settle', $a), $this->payment('1', ['confirmed' => false]))->assertUnprocessable();
        $this->postJson(route('admin.finance.accounts.settle', $a), $this->payment('1', ['occurred_at' => today()->addDay()->format('Y-m-d\TH:i')]))->assertUnprocessable();
        $this->postJson(route('admin.finance.entries.reverse', [$other, $e]), $this->payment())->assertNotFound();
        $this->assertSame(0, $other->refresh()->settled_cents);
    }

    public function test_financial_pages_render_existing_records_and_categories_are_not_deletable(): void
    {
        $a = $this->account();
        app(FinancialService::class)->record($this->admin, $a, $this->payment());
        foreach (['admin.finance.index', 'admin.finance.accounts.index', 'admin.finance.accounts.create', 'admin.finance.cash', 'admin.finance.categories', 'admin.finance.history'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.finance.accounts.show', $a))->assertOk();
        $this->get(route('admin.finance.accounts.edit', $a))->assertStatus(409);
        $cat = $a->category;
        $this->put(route('admin.finance.categories.update', $cat), ['name' => 'Categoria alterada', 'type' => 'receivable', 'is_active' => false])->assertRedirect();
        $this->assertFalse($cat->refresh()->is_active);
        $this->delete(route('admin.finance.categories.update', $cat))->assertMethodNotAllowed();
    }

    public function test_approval_and_obligation_rollback_together_and_large_valid_quotes_remain_supported(): void
    {
        $o = $this->order('awaiting_approval');
        $quote = $o->quotes()->sole();
        $quote->update(['subtotal' => '1999999999.98', 'total' => '1999999999.98']);
        DB::unprepared("CREATE TRIGGER fail_finance_approval BEFORE INSERT ON financial_histories BEGIN SELECT RAISE(ABORT, 'Forced audit failure'); END");
        $decision = ['quote_id' => $quote->id, 'decision' => 'approved', 'notes' => 'Cliente autorizou presencialmente'];
        try {
            app(OrderQuotes::class)->decide($o, $this->admin, $decision);
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame('pending', $quote->refresh()->status);
            $this->assertSame('awaiting_approval', $o->refresh()->status->value);
            $this->assertSame(0, FinancialAccount::count());
        } finally {
            DB::unprepared('DROP TRIGGER fail_finance_approval');
        }
        app(OrderQuotes::class)->decide($o->refresh(), $this->admin, $decision);
        $this->assertSame(199999999998, $o->financialAccount()->sole()->net_cents);
        $this->assertSame(10, Money::sum([1, 2, 7]));
        $this->invalid(fn () => Money::sum([PHP_INT_MAX, 1]));
        $this->invalid(fn () => Money::integer('9223372036854775808'));
    }

    public function test_customer_approval_can_create_only_its_own_obligation_and_customer_names_are_snapshotted(): void
    {
        $o = $this->order('awaiting_approval');
        $owner = User::factory()->create(['role' => 'customer']);
        DB::table('customers')->where('id', $o->customer_id)->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->post(route('portal.service-orders.decide', $o), ['quote_id' => $o->quotes()->value('id'), 'decision' => 'approved'])->assertRedirect();
        $account = $o->financialAccount()->sole();
        $oldName = $account->counterparty_snapshot;
        $account->customer->update(['name' => 'Novo nome cadastral']);
        $this->assertSame($oldName, $account->refresh()->counterparty_snapshot);
        $this->assertSame($oldName, $account->histories()->sole()->snapshot['counterparty_snapshot']);
        $this->assertSame($owner->id, $account->created_by);
    }

    public function test_finance_cannot_remove_administrative_discount_by_editing_the_account(): void
    {
        $account = $this->account('payable', ['discount' => '10.00']);
        $finance = User::factory()->create(['role' => 'finance']);
        $data = $this->payload('payable');
        $this->actingAs($finance)->putJson(route('admin.finance.accounts.update', $account), $data)->assertForbidden();
        $this->assertSame(1000, $account->refresh()->discount_cents);
        $this->put(route('admin.finance.accounts.update', $account), [...$data, 'discount' => '10.00', 'description' => 'Descrição atualizada pelo financeiro'])->assertRedirect();
        $this->assertSame(1000, $account->refresh()->discount_cents);
        $this->assertSame('Descrição atualizada pelo financeiro', $account->description);
    }
}
