<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\Reports\AccountStatement;
use App\Services\Reports\ReportPdf;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use App\Support\Money;
use App\Support\ReportAccess;
use App\Support\ReportQueries;
use App\Support\ReportSnapshot;
use App\Support\ReportTable;
use Database\Seeders\FinancialCategorySeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReportDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 0));
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function order(?User $tech = null)
    {
        $e = Equipment::factory()->create(['name' => 'Equipamento de manutenção', 'brand' => 'Marca de revisão', 'model' => 'Modelo 2026', 'serial_number' => 'AUDIT-'.Str::upper(Str::random(8))]);

        return app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $e->customer_id, 'equipment_id' => $e->id, 'assigned_technician_id' => $tech?->id, 'priority' => 'normal', 'service_type' => 'repair', 'reported_problem' => 'Falha registrada']);
    }

    private function complete($order)
    {
        $order->forceFill(['status' => 'quality_check', 'quality_cycle' => 1, 'solution_description' => 'Solução comprovada'])->save();
        $order->qualityChecks()->create(['checked_by' => $this->admin->id, 'procedures' => 'Teste funcional', 'quality_cycle' => 1, 'result' => 'passed', 'checked_at' => now()]);

        return app(OrderWorkflow::class)->transition($order, $this->admin, ['status' => 'completed', 'final_result' => 'Aprovado']);
    }

    private function account(array $extra = []): FinancialAccount
    {
        if (! FinancialCategory::exists()) {
            $this->seed(FinancialCategorySeeder::class);
        }

        return app(FinancialService::class)->save($this->admin, ['type' => 'receivable', 'customer_id' => Customer::factory()->create()->id, 'financial_category_id' => FinancialCategory::where('type', 'receivable')->value('id'), 'description' => 'Conta documental de revisão', 'amount' => '100.03', 'discount' => '0', 'addition' => '0', 'issued_on' => '2026-11-01', 'due_on' => '2026-12-12', 'reason' => 'Teste documental isolado', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), ...$extra]);
    }

    private function payment(string $amount): array
    {
        return ['amount' => $amount, 'payment_method' => 'pix', 'occurred_at' => '2026-12-08T10:00', 'notes' => 'Liquidação comprovada', 'confirmed' => true, 'operation_key' => (string) Str::uuid()];
    }

    private function assertPdf($response, ?string $artifact = null): string
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $bytes = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertStringContainsString('%%EOF', $bytes);
        $this->assertGreaterThan(1000, strlen($bytes));
        $this->assertMatchesRegularExpression('/\.pdf/', $response->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'report-test-');
        file_put_contents($path, $bytes);
        try {
            $binary = getenv('REPORT_PDF_TEXT_BINARY');
            if ($binary && is_file($binary)) {
                $p = new Process([$binary, '-layout', $path, '-']);
                $p->mustRun();
                $text = $p->getOutput();
                $this->assertStringContainsString('Controle de', $text);
            } else {
                $text = '';
            }if ($artifact && getenv('REPORT_PDF_ARTIFACT_DIR')) {
                $dir = getenv('REPORT_PDF_ARTIFACT_DIR');
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }file_put_contents($dir.'/'.$artifact.'.pdf', $bytes);
            }

            return $text;
        } finally {
            unlink($path);
        }
    }

    public function test_event_assignment_reference_is_deterministic_in_both_same_second_sequences(): void
    {
        $a = User::factory()->create(['role' => 'technician']);
        $b = User::factory()->create(['role' => 'technician']);
        $o = $this->complete($this->order($a));
        $fact = $o->completed_assignment_id;
        app(TeamAssignments::class)->assign($o, $this->admin, ['assigned_technician_id' => $b->id, 'assignment_version' => $o->assignment_version, 'notes' => 'Transferência após conclusão']);
        $this->assertSame($fact, $o->fresh()->completed_assignment_id);
        $rows = ReportQueries::table($this->admin, 'team', [])->query->get()->keyBy('name');
        $this->assertSame(1, (int) $rows[$a->name]->completed_orders);
        $this->assertSame(0, (int) $rows[$b->name]->completed_orders);
        $o2 = $this->order($a);
        app(TeamAssignments::class)->assign($o2, $this->admin, ['assigned_technician_id' => $b->id, 'assignment_version' => $o2->assignment_version, 'notes' => 'Transferência antes da conclusão']);
        $this->complete($o2->fresh());
        $rows = ReportQueries::table($this->admin, 'team', [])->query->get()->keyBy('name');
        $this->assertSame(1, (int) $rows[$a->name]->completed_orders);
        $this->assertSame(1, (int) $rows[$b->name]->completed_orders);
    }

    public function test_legacy_and_ambiguous_old_intervals_do_not_credit_productivity(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $o = $this->order();
        $o->forceFill(['assigned_technician_id' => $tech->id, 'status' => 'completed', 'completed_at' => now(), 'created_at' => now()->subMonth()])->save();
        $o->assignments()->create(['technician_id' => $tech->id, 'started_at' => $o->created_at, 'active_service_order_id' => $o->id, 'source' => 'legacy_reference', 'notes' => 'Data não comprovada']);
        $t = ReportQueries::table($this->admin, 'team', []);
        $this->assertSame(0, (int) $t->query->sole()->completed_orders);
        $this->assertSame('1', $t->metrics['Conclusões com responsabilidade histórica não comprovada']);
        $this->assertSame(1, ReportQueries::table($this->admin, 'orders', ['date_basis' => 'completed_at'])->query->count());
        $this->assertDatabaseCount('service_order_assignments', 1);
    }

    public static function operationalSets(): array
    {
        return [[['completed'], '100,0%', '0,0%', '1'], [['cancelled'], '0,0%', '100,0%', '0'], [['completed', 'cancelled'], '100,0%', '50,0%', '1'], [['in_progress'], '0,0%', '0,0%', '1'], [[], '0,0%', '0,0%', '0'], [['completed', 'cancelled', 'in_progress'], '50,0%', '33,3%', '2']];
    }

    #[DataProvider('operationalSets')]
    public function test_operational_completion_denominator_excludes_cancelled_orders(array $states, string $completion, string $cancel, string $eligible): void
    {
        foreach ($states as $state) {
            $o = $this->order();
            $o->forceFill(['status' => $state, 'created_at' => now()->subHours(2), 'completed_at' => in_array($state, ['completed', 'cancelled'], true) ? now() : null])->save();
        }$t = ReportQueries::table($this->admin, 'orders', []);
        $this->assertSame($completion, $t->metrics['Taxa de conclusão']);
        $this->assertSame($cancel, $t->metrics['Taxa de cancelamento']);
        $this->assertSame($eligible, $t->metrics['Elegíveis para conclusão']);
        if ($states === ['cancelled']) {
            $this->assertSame('Sem registros', $t->metrics['Tempo até conclusão']);
        }
    }

    public function test_csv_keyset_excludes_late_inserts_without_duplicates_and_preserves_order(): void
    {
        $base = $this->order();
        $attributes = $base->getAttributes();
        unset($attributes['id']);
        for ($i = 0; $i < 502; $i++) {
            DB::table('service_orders')->insert([...$attributes, 'order_number' => 'KEYSET-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
        }$expected = ReportQueries::table($this->admin, 'orders', [])->query->get()->pluck('order_number')->all();
        $inserted = false;
        DB::listen(function ($q) use (&$inserted, $attributes) {
            if (! $inserted && str_contains($q->sql, 'limit 500')) {
                $inserted = true;
                DB::table('service_orders')->insert([...$attributes, 'order_number' => 'LATE-INSERT']);
            }
        });
        $response = $this->get('/admin/reports/orders/export')->assertOk();
        $csv = $response->streamedContent();
        $seen = [];
        $file = fopen('php://temp', 'w+');
        fwrite($file, $csv);
        rewind($file);
        while (($r = fgetcsv($file, 0, ';', '"', '')) !== false) {
            if (in_array($r[0] ?? '', $expected, true)) {
                $seen[] = $r[0];
            }
        }fclose($file);
        $this->assertSame($expected, $seen);
        $this->assertSame(count($seen), count(array_unique($seen)));
        $this->assertStringNotContainsString('LATE-INSERT', $csv);
    }

    public static function sections(): array
    {
        return array_map(fn ($v) => [$v], array_keys(ReportAccess::SECTIONS));
    }

    #[DataProvider('sections')]
    public function test_every_report_pdf_is_valid_and_uses_shared_data(string $section): void
    {
        $tech = User::factory()->create(['role' => 'technician', 'name' => 'Técnico documental']);
        $this->complete($this->order($tech));
        $a = $this->account();
        app(FinancialService::class)->record($this->admin, $a, $this->payment('25.01'));
        $p = Product::create(['product_category_id' => ProductCategory::create(['name' => 'Peças documentais', 'is_active' => true])->id, 'code' => 'PDF-01', 'name' => 'Material fracionado', 'unit_of_measure' => 'M', 'reference_cost' => '1.00', 'sale_price' => '2.00', 'is_active' => true]);
        DB::table('stock_balances')->insert(['product_id' => $p->id, 'quantity_on_hand' => '1.125', 'quantity_reserved' => '0.025']);
        $html = $this->get('/admin/reports/'.$section)->assertOk();
        $snapshot = ReportSnapshot::capture($this->admin, $section, [], true);
        $this->assertSame($html->viewData('table')->metrics, $snapshot->metrics);
        $this->assertSame($html->viewData('rows')->total(), $snapshot->count);
        $snapshot->close();
        $text = $this->assertPdf($this->get('/admin/reports/'.$section.'/pdf'), $section);
        if ($text) {
            $this->assertStringContainsString('Dados detalhados', $text);
        }
    }

    public static function pdfPermissions(): array
    {
        $r = [];
        foreach (['admin', 'finance', 'attendant', 'technician', 'viewer', 'customer'] as $role) {
            foreach (array_keys(ReportAccess::SECTIONS) as $section) {
                $allowed = $role !== 'customer' && match ($section) {
                    'financial','accounts','receivables','payables' => in_array($role, ['admin', 'finance', 'viewer'], true),'team' => in_array($role, ['admin', 'attendant', 'viewer'], true),'customers','equipment','equipment-history' => $role !== 'technician',default => true
                };
                $r[$role.'-'.$section] = [$role, $section, $allowed];
            }
        }

        return $r;
    }

    #[DataProvider('pdfPermissions')]
    public function test_direct_pdf_endpoints_enforce_all_profiles(string $role, string $section, bool $allowed): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $r = $this->getJson('/admin/reports/'.$section.'/pdf');
        if ($allowed) {
            $this->assertPdf($r);
        } else {
            $r->assertForbidden()->assertExactJson(['message' => 'Acesso não autorizado.']);
        }
    }

    public static function accountStates(): array
    {
        return array_map(fn ($s) => [$s], ['pending', 'paid', 'partial', 'overdue', 'cancelled', 'adjusted', 'reversal', 'multiple']);
    }

    #[DataProvider('accountStates')]
    public function test_account_statements_preserve_values_and_all_chronological_entries(string $state): void
    {
        $a = $this->account($state === 'adjusted' ? ['discount' => '10.00', 'addition' => '5.00'] : ($state === 'overdue' ? ['due_on' => '2026-12-05'] : []));
        $f = app(FinancialService::class);
        switch ($state) {
            case 'paid':$f->record($this->admin, $a, $this->payment('100.03'));
                break;
            case 'partial':case 'adjusted':$f->record($this->admin, $a, $this->payment('25.01'));
                break;
            case 'cancelled':$f->change($this->admin, $a, 'cancel', ['confirmed' => true, 'reason' => 'Cancelada documentalmente']);
                break;
            case 'reversal':$e = $f->record($this->admin, $a, $this->payment('30.00'));
                $f->record($this->admin, $a, $this->payment('0'), $e);
                break;
            case 'multiple':$f->record($this->admin, $a, $this->payment('40.00'));
                $f->record($this->admin, $a, $this->payment('30.00'));
                break;
        }$a->refresh();
        $s = app(AccountStatement::class)->capture($this->admin, $a);
        $this->assertSame(Money::format($a->settled_cents), $s->metrics['Efetivamente liquidado']);
        $this->assertSame($a->entries()->count(), $s->count);
        $s->close();
        $text = $this->assertPdf($this->get('/admin/finance/accounts/'.$a->id.'/statement'), 'statement-'.$state);
        if ($text) {
            $this->assertStringContainsString('Efetivamente liquidado', $text);
            $this->assertStringContainsString(Money::format($a->settled_cents), $text);
            if ($state === 'reversal') {
                $this->assertStringContainsString('Estorno', $text);
            }
        }
    }

    public function test_account_statement_policy_blocks_foreign_customer_and_internal_restricted_roles(): void
    {
        $a = $this->account();
        $owner = User::factory()->create(['role' => 'customer']);
        $a->customer->forceFill(['user_id' => $owner->id])->save();
        $this->actingAs($owner);
        $this->assertPdf($this->get('/financial-accounts/'.$a->id.'/statement'));
        $foreign = User::factory()->create(['role' => 'customer']);
        $this->actingAs($foreign);
        $this->getJson('/financial-accounts/'.$a->id.'/statement')->assertForbidden()->assertExactJson(['message' => 'Acesso não autorizado.']);
        foreach (['technician', 'attendant'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/financial-accounts/'.$a->id.'/statement')->assertForbidden();
        }$this->getJson('/financial-accounts/999999/statement')->assertNotFound();
    }

    public function test_invalid_filters_and_export_limits_are_rejected_without_partial_documents(): void
    {
        $this->order();
        $this->getJson('/admin/reports/orders/pdf?date_basis=internal_notes')->assertUnprocessable();
        $this->getJson('/admin/reports/receivables/pdf?account_type=payable')->assertUnprocessable();
        config(['reports.max_pdf_rows' => 0]);
        $this->getJson('/admin/reports/orders/pdf')->assertUnprocessable();
        $this->assertSame([], glob(storage_path('app/private/report-temporary/generation-*')) ?: []);
    }

    public function test_statement_rechecks_ownership_of_the_fresh_account_inside_capture(): void
    {
        $a = $this->account();
        $owner = User::factory()->create(['role' => 'customer']);
        $a->customer->forceFill(['user_id' => $owner->id])->save();
        $other = Customer::factory()->create();
        DB::table('financial_accounts')->where('id', $a->id)->update(['customer_id' => $other->id]);
        $this->expectException(AuthorizationException::class);
        app(AccountStatement::class)->capture($owner, $a);
    }

    public function test_capture_rejects_a_permission_version_revoked_after_initial_authorization(): void
    {
        DB::table('users')->where('id', $this->admin->id)->increment('access_version');
        $this->expectException(HttpException::class);
        ReportSnapshot::capture($this->admin, 'orders', [], true);
    }

    public function test_pdf_rendering_failure_returns_a_generic_error_without_document_data(): void
    {
        config(['app.debug' => true]);
        $this->partialMock(ReportPdf::class)->shouldReceive('render')->once()->andThrow(new \RuntimeException('PRIVATE-PDF-CONTENT'));
        $this->getJson('/admin/reports/orders/pdf')->assertStatus(503)->assertExactJson(['message' => 'Não foi possível gerar o PDF. Tente novamente em instantes.']);
    }

    public function test_new_recorded_event_is_evidence_even_when_the_active_assignment_origin_was_legacy(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $o = $this->order();
        $o->forceFill(['assigned_technician_id' => $tech->id])->save();
        $h = $o->assignments()->create(['technician_id' => $tech->id, 'started_at' => now()->subMonth(), 'active_service_order_id' => $o->id, 'source' => 'legacy_reference', 'notes' => 'Old reference']);
        $this->complete($o);
        $this->assertSame($h->id, $o->fresh()->completed_assignment_id);
        $t = ReportQueries::table($this->admin, 'team', []);
        $this->assertSame(1, (int) $t->query->sole()->completed_orders);
        $this->assertSame('0', $t->metrics['Conclusões com responsabilidade histórica não comprovada']);
    }

    public function test_pdf_multiple_chunks_have_all_rows_and_render_without_database_queries(): void
    {
        $o = $this->order();
        $attributes = $o->getAttributes();
        unset($attributes['id']);
        for ($i = 0; $i < 204; $i++) {
            DB::table('service_orders')->insert([...$attributes, 'order_number' => 'MULTIPDF-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
        }
        $s = ReportSnapshot::capture($this->admin, 'orders', [], true);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $bytes = app(ReportPdf::class)->render($s);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            $s->close();
        }
        $this->assertSame([], $queries);
        $response = TestResponse::fromBaseResponse(response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="multipage.pdf"']));
        $text = $this->assertPdf($response, 'multipage');
        if ($text) {
            preg_match_all('/MULTIPDF-\d{4}/', $text, $matches);
            $this->assertCount(204, $matches[0]);
            $this->assertSame(204, count(array_unique($matches[0])));
        }
    }

    public function test_long_pdf_cells_preserve_the_complete_content_without_raw_html(): void
    {
        $long = 'INICIO-COMPLETO '.str_repeat('Texto longo de revisão documental com acentuação. ', 80).' FIM-COMPLETO';
        $s = ReportSnapshot::freeze(function () use ($long) {
            $q = DB::query()->selectRaw('1 as _report_id, ? as description', [$long]);
            $t = new ReportTable($q, ['description' => ['Observação']]);
            $t->cursorKeys = ['_report_id' => 'asc'];

            return $t;
        }, 'Revisão de conteúdo extenso', [], true);
        try {
            $bytes = app(ReportPdf::class)->render($s);
        } finally {
            $s->close();
        }$response = TestResponse::fromBaseResponse(response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="long-text.pdf"']));
        $text = $this->assertPdf($response, 'long-text');
        if ($text) {
            $this->assertStringContainsString('INICIO-COMPLETO', $text);
            $this->assertStringContainsString('FIM-COMPLETO', $text);
            $this->assertStringContainsString('Texto integral abaixo', $text);
        }
    }

    public function test_customer_statement_excludes_private_audit_and_attendant_only_gets_os_accounts(): void
    {
        $o = $this->order();
        $o->forceFill(['status' => 'approved'])->save();
        $o->quotes()->create(['version' => 1, 'subtotal' => '100.00', 'discount' => '0.00', 'total' => '100.00', 'status' => 'approved', 'prepared_by' => $this->admin->id]);
        $this->seed(FinancialCategorySeeder::class);
        $a = app(FinancialService::class)->fromOrder($o, $this->admin);
        app(FinancialService::class)->change($this->admin, $a, 'discount', ['confirmed' => true, 'reason' => 'PRIVATE-AUDIT-REASON', 'discount' => '1.00']);
        $attendant = User::factory()->create(['role' => 'attendant']);
        $this->actingAs($attendant);
        $this->assertPdf($this->get('/financial-accounts/'.$a->id.'/statement'));
        $owner = User::factory()->create(['role' => 'customer']);
        $a->customer->forceFill(['user_id' => $owner->id])->save();
        $this->actingAs($owner);
        $text = $this->assertPdf($this->get('/financial-accounts/'.$a->id.'/statement'));
        if ($text) {
            $this->assertStringNotContainsString('PRIVATE-AUDIT-REASON', $text);
            $this->assertStringNotContainsString('Histórico administrativo', $text);
        }
    }
}
