<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FinancialCategory;
use App\Models\User;
use App\Policies\FinancialAccountPolicy;
use App\Services\Finance\FinancialService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FinancialAccountPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    private function fixture(): array
    {
        Storage::fake('financial_receipts');
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'customer']);
        $customer = Customer::factory()->create(['user_id' => $owner->id]);
        $category = FinancialCategory::create(['type' => 'receivable', 'name' => 'Teste', 'name_key' => 'teste', 'is_active' => true]);
        $account = app(FinancialService::class)->save($admin, ['type' => 'receivable', 'customer_id' => $customer->id, 'financial_category_id' => $category->id,
            'description' => 'Conta protegida', 'amount' => '100.00', 'discount' => '0', 'addition' => '0', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(),
            'confirmed' => true, 'reason' => 'Fixture isolada', 'operation_key' => (string) Str::uuid()]);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Receipt fixture');
        $entry = app(FinancialService::class)->record($admin, $account, ['amount' => '10.00', 'payment_method' => 'pix', 'occurred_at' => now()->format('Y-m-d\TH:i'),
            'notes' => 'Pagamento isolado', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), 'receipt' => UploadedFile::fake()->createWithContent('receipt.pdf', $pdf->Output('S'))]);

        return [$owner, $account, $entry];
    }

    public function test_linked_customer_keeps_access_to_own_receivable_and_private_documents(): void
    {
        [$owner, $account, $entry] = $this->fixture();
        $this->assertTrue(Gate::forUser($owner)->allows('view', $account));
        $this->actingAs($owner)->get('/portal/finance/'.$account->id)->assertOk();
        $this->get('/financial-accounts/'.$account->id.'/statement')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/financial-receipts/'.$entry->id)->assertOk()->assertDownload();
    }

    public static function invalidLinks(): array
    {
        return [['foreign'], ['user_without_customer'], ['account_without_customer'], ['both_without_customer'], ['payable']];
    }

    #[DataProvider('invalidLinks')]
    public function test_invalid_links_never_authorize_account_statement_or_receipt(string $scenario): void
    {
        [$owner, $account, $entry] = $this->fixture();
        if (in_array($scenario, ['foreign', 'user_without_customer', 'both_without_customer'], true)) {
            $owner = User::factory()->create(['role' => 'customer']);
            if ($scenario === 'foreign') {
                Customer::factory()->create(['user_id' => $owner->id]);
            }
        }
        if (in_array($scenario, ['account_without_customer', 'both_without_customer'], true)) {
            // The database rejects orphan receivables. Model that invalid state only in memory,
            // with a valid unlinked payable as the persisted fixture; never disable constraints.
            $account->update(['type' => 'payable', 'customer_id' => null]);
            $account->type = 'receivable';
            Route::bind('account', fn ($value, $route) => $route->getName() === 'financial-accounts.statement' ? clone $account : $value);
            $entry->setRelation('account', $account);
            Route::bind('entry', fn () => $entry);
        }
        if ($scenario === 'payable') {
            $account->update(['type' => 'payable']);
        }
        $this->assertFalse(Gate::forUser($owner)->allows('view', $account));
        $this->actingAs($owner)->get('/portal/finance/'.$account->id)->assertNotFound();
        $this->get('/financial-accounts/'.$account->id.'/statement')->assertForbidden();
        $this->get('/financial-receipts/'.$entry->id)->assertForbidden();
        $this->get('/portal/finance')->assertOk()->assertDontSee('Conta protegida');
    }

    public function test_customer_relation_with_no_id_is_not_ownership_and_guest_is_denied(): void
    {
        [$owner, $account, $entry] = $this->fixture();
        $owner->setRelation('customer', new Customer);
        $account->customer_id = null;
        $this->assertFalse((new FinancialAccountPolicy)->view($owner, $account));
        $this->assertFalse(Gate::forUser(null)->allows('view', $account));
        $this->get('/financial-accounts/'.$account->id.'/statement')->assertRedirect('/login');
        $this->get('/financial-receipts/'.$entry->id)->assertRedirect('/login');
    }

    public static function staff(): array
    {
        return [['admin', true], ['finance', true], ['viewer', true], ['technician', false], ['attendant', false]];
    }

    public function test_database_also_rejects_receivables_without_a_customer(): void
    {
        [, $account] = $this->fixture();
        $this->expectException(QueryException::class);
        $account->update(['customer_id' => null]);
    }

    #[DataProvider('staff')]
    public function test_internal_roles_keep_existing_policy_permissions(string $role, bool $allowed): void
    {
        [, $account] = $this->fixture();
        $user = User::factory()->create(['role' => $role]);
        $policy = new FinancialAccountPolicy;
        $this->assertSame($allowed, $policy->view($user, $account));
        $this->assertSame(in_array($role, ['admin', 'finance'], true), $policy->manage($user));
        $this->assertSame($role === 'admin', $policy->administrative($user));
        $this->assertSame(in_array($role, ['admin', 'finance'], true), $policy->settle($user, $account));
        if ($role === 'attendant') {
            $account->service_order_id = 1;
            $this->assertTrue($policy->view($user, $account));
            $this->assertTrue($policy->settle($user, $account));
            $account->type = 'payable';
            $this->assertTrue($policy->view($user, $account));
            $this->assertFalse($policy->settle($user, $account));
        }
    }
}
