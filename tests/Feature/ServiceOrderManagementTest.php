<?php

namespace Tests\Feature;

use App\Enums\ServiceOrderStatus as Status;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\ServiceOrders\OrderWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite em memória obrigatório. Nenhuma migration executada.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('service_order_photos');
    }

    private function actor(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function open(?User $admin = null, ?Equipment $equipment = null, array $extra = []): ServiceOrder
    {
        $equipment ??= Equipment::factory()->create();

        return app(OrderWorkflow::class)->open($admin ?? $this->actor(), [...$this->data($equipment), ...$extra]);
    }

    private function data(Equipment $equipment): array
    {
        return ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Não liga.', 'service_type' => 'repair', 'priority' => 'normal'];
    }

    private function photos(int $count = 5): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->createWithContent('foto-'.$i.'.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=')), range(1, $count));
    }

    private function action(ServiceOrder $order, string $operation, array $data = [])
    {
        if ($operation === 'assign') {
            $data = ['assignment_version' => $order->fresh()->assignment_version, 'notes' => 'Assignment test', ...$data];
        }

        return $this->post(route('admin.service-orders.'.$operation, $order), $data);
    }

    private function receive(ServiceOrder $order, bool $share = false): void
    {
        $this->action($order, 'receive', ['physical_condition' => 'Riscos na lateral.', 'functional_condition' => 'Não liga.', 'photos' => $this->photos(), 'share_photos' => $share])->assertSessionHasNoErrors();
        $this->assertSame(Status::Received, $order->refresh()->status);
    }

    private function evaluation(ServiceOrder $order): void
    {
        $this->receive($order);
        $this->action($order, 'transition', ['status' => 'under_evaluation'])->assertSessionHasNoErrors();
        $this->action($order, 'assess', ['identified_problem' => 'Fonte danificada', 'diagnosis' => 'Substituir fonte.', 'recommended_services' => 'Substituição e testes.', 'technical_notes' => 'SEGREDO-TECNICO'])->assertSessionHasNoErrors();
    }

    private function quote(ServiceOrder $order): void
    {
        $this->action($order, 'prepare', ['items' => [['item_type' => 'service', 'description' => 'Reparo', 'quantity' => 3, 'unit_price' => '0.10', 'total' => '9999.99'], ['item_type' => 'part', 'description' => 'Fonte', 'quantity' => 1, 'unit_price' => '100.25']], 'discount' => '0.05', 'total' => '1.00'])->assertSessionHasNoErrors();
    }

    private function approved(ServiceOrder $order): void
    {
        $this->evaluation($order);
        $this->quote($order);
        $this->action($order, 'decide', ['quote_id' => $order->quotes()->latest('id')->value('id'), 'decision' => 'approved', 'notes' => 'Cliente informou aprovação presencialmente.'])->assertSessionHasNoErrors();
    }

    private function working(ServiceOrder $order): void
    {
        $this->approved($order);
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->action($order, 'work', ['description' => 'Fonte substituída.', 'work_started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'work_finished_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
    }

    public function test_opening_generates_unique_number_and_initial_history_ignoring_controlled_fields(): void
    {
        $admin = $this->actor();
        $equipment = Equipment::factory()->create();
        $this->actingAs($admin)->post(route('admin.service-orders.store'), $this->data($equipment) + ['order_number' => 'INJETADO', 'status' => 'delivered', 'opened_by' => 999])->assertSessionHasNoErrors();
        $order = ServiceOrder::sole();
        $this->assertMatchesRegularExpression('/^OS-\d{4}-\d{6}$/', $order->order_number);
        $this->assertSame(Status::Open, $order->status);
        $this->assertSame($admin->id, $order->opened_by);
        $this->assertSame('opened', $order->statusHistories()->sole()->event_type);
        $this->assertNull($order->statusHistories()->sole()->previous_status);
        $second = $this->open($admin, $equipment);
        $this->assertNotSame($order->order_number, $second->order_number);
        $this->assertSame($order->id, $equipment->serviceOrders()->first()->id);
        $this->assertSame(2, $admin->openedServiceOrders()->count());
        $this->expectException(QueryException::class);
        DB::table('service_orders')->where('id', $second->id)->update(['order_number' => $order->order_number]);
    }

    #[DataProvider('invalidOpening')]
    public function test_opening_blocks_inactive_or_mismatched_relationships(string $case): void
    {
        $equipment = Equipment::factory()->create();
        $data = $this->data($equipment);
        if ($case === 'customer') {
            $equipment->customer->update(['status' => 'inactive']);
        }
        if ($case === 'equipment') {
            $equipment->update(['status' => 'inactive']);
        }
        if ($case === 'mismatch') {
            $data['customer_id'] = Customer::factory()->create()->id;
        }
        if ($case === 'technician') {
            $data['assigned_technician_id'] = $this->actor(UserRole::Attendant)->id;
        }
        $this->actingAs($this->actor())->post(route('admin.service-orders.store'), $data)->assertSessionHasErrors();
        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_status_histories', 0);
    }

    public static function invalidOpening(): array
    {
        return [['customer'], ['equipment'], ['mismatch'], ['technician']];
    }

    public function test_opening_rolls_back_number_order_and_history_on_failure(): void
    {
        DB::unprepared("CREATE TRIGGER reject_order_history BEFORE INSERT ON service_order_status_histories BEGIN SELECT RAISE(ABORT, 'history unavailable'); END");
        try {
            $this->open();
            $this->fail('A falha deveria interromper a abertura.');
        } catch (QueryException) {
            $this->assertDatabaseCount('service_orders', 0);
            $this->assertDatabaseCount('service_order_sequences', 0);
        } finally {
            DB::unprepared('DROP TRIGGER reject_order_history');
        }
    }

    public function test_receipt_requires_five_valid_images_and_preserves_private_originals(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor(UserRole::Attendant));
        $this->action($order, 'receive', ['physical_condition' => 'Riscos.', 'functional_condition' => 'Não liga.', 'photos' => $this->photos(4)])->assertSessionHasErrors('photos');
        $this->assertDatabaseCount('service_order_receipts', 0);
        $this->assertSame(Status::Open, $order->fresh()->status);
        $files = $this->photos();
        $original = file_get_contents($files[0]->getRealPath());
        $this->action($order, 'receive', ['physical_condition' => 'Riscos.', 'functional_condition' => 'Não liga.', 'photos' => $files, 'photo_descriptions' => ['Lateral direita']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('service_order_photos', 5);
        $photo = $order->photos()->first();
        $this->assertSame($original, Storage::disk('service_order_photos')->get($photo->file_path));
        $this->assertSame('Lateral direita', $photo->description);
        $this->assertSame('image/png', $photo->mime_type);
        $this->assertSame(auth()->id(), $photo->uploaded_by);
        $this->assertFalse($photo->customer_visible);
        $this->assertSame($order->receipt->id, $photo->receipt->id);
        $this->action($order, 'receive', ['physical_condition' => 'Outra', 'functional_condition' => 'Outra', 'photos' => $this->photos()])->assertSessionHasErrors('process');
        $this->assertDatabaseCount('service_order_receipts', 1);
    }

    #[DataProvider('badPhotos')]
    public function test_receipt_rejects_spoofed_unsafe_and_oversized_files(string $kind): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $files = $this->photos(4);
        $files[] = match ($kind) {
            'svg' => UploadedFile::fake()->createWithContent('unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'spoofed' => UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo "unsafe";'),
            default => UploadedFile::fake()->create('large.png', 10241, 'image/png'),
        };
        $this->action($order, 'receive', ['physical_condition' => 'Riscos', 'functional_condition' => 'Sem energia', 'photos' => $files])->assertSessionHasErrors('photos.4');
        $this->assertDatabaseCount('service_order_photos', 0);
        $this->assertCount(0, Storage::disk('service_order_photos')->allFiles());
    }

    public static function badPhotos(): array
    {
        return [['svg'], ['spoofed'], ['oversized']];
    }

    public function test_receipt_failure_rolls_back_database_and_cleans_only_new_files(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        Storage::disk('service_order_photos')->put('existing.txt', 'preservar');
        DB::unprepared("CREATE TRIGGER reject_order_photos BEFORE INSERT ON service_order_photos BEGIN SELECT RAISE(ABORT, 'photo unavailable'); END");
        $this->withoutExceptionHandling();
        try {
            $this->action($order, 'receive', ['physical_condition' => 'Riscos', 'functional_condition' => 'Falha', 'photos' => $this->photos()]);
            $this->fail('A falha deveria interromper o recebimento.');
        } catch (QueryException) {
            $this->assertDatabaseCount('service_order_receipts', 0);
            $this->assertSame(Status::Open, $order->fresh()->status);
            $this->assertSame(['existing.txt'], Storage::disk('service_order_photos')->allFiles());
        } finally {
            DB::unprepared('DROP TRIGGER reject_order_photos');
        }
    }

    public function test_assessments_and_quote_versions_preserve_records_and_calculate_exact_totals(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $this->action($order, 'assess', ['identified_problem' => 'Reavaliação', 'diagnosis' => 'Novo diagnóstico', 'recommended_services' => 'Novo teste'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('service_order_assessments', 2);
        $this->quote($order);
        $first = $order->quotes()->first();
        $this->assertSame('100.55', $first->subtotal);
        $this->assertSame('100.50', $first->total);
        $this->assertSame('0.30', $first->items()->first()->total);
        $this->quote($order);
        $this->assertSame('superseded', $first->fresh()->status);
        $this->assertDatabaseCount('service_order_quotes', 2);
        $this->action($order, 'decide', ['quote_id' => $first->id, 'decision' => 'approved', 'notes' => 'Presencial'])->assertSessionHasErrors('process');
        $current = $order->quotes()->orderByDesc('version')->first();
        $this->action($order, 'decide', ['quote_id' => $current->id, 'decision' => 'approved'])->assertSessionHasErrors('process');
        $this->action($order, 'decide', ['quote_id' => $current->id, 'decision' => 'approved', 'notes' => 'Informado pelo cliente no balcão.'])->assertSessionHasNoErrors();
        $this->assertSame(auth()->id(), $current->fresh()->approved_by);
        $this->assertNotNull($current->fresh()->approved_at);
        $this->action($order, 'decide', ['quote_id' => $current->id, 'decision' => 'approved', 'notes' => 'Duplicada'])->assertSessionHasErrors('process');
    }

    public function test_execution_is_blocked_before_approval_and_delivery_before_completion(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        foreach (['in_progress', 'completed', 'delivered', 'received', 'approved'] as $status) {
            $this->action($order, 'transition', ['status' => $status, 'final_result' => 'Final', 'delivery_recipient' => 'Cliente'])->assertSessionHasErrors();
        }
        $this->evaluation($order);
        $this->quote($order);
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasErrors('process');
        $this->action($order, 'work', ['description' => 'Atividade', 'work_started_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasErrors('process');
        $this->assertDatabaseCount('service_order_work_logs', 0);
    }

    public function test_full_workflow_requires_current_quality_pass_and_delivers_once(): void
    {
        $admin = $this->actor();
        $order = $this->open($admin);
        $id = $order->equipment_id;
        $this->actingAs($admin);
        $this->working($order);
        $this->action($order, 'transition', ['status' => 'quality_check'])->assertSessionHasErrors('solution_description');
        $this->action($order, 'transition', ['status' => 'quality_check', 'solution_description' => 'Fonte substituída.'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Funcional'])->assertSessionHasErrors('process');
        $this->action($order, 'quality', ['procedures' => 'Ligar e medir tensão.', 'result' => 'failed'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Funcional'])->assertSessionHasErrors('process');
        $this->action($order, 'quality', ['procedures' => 'Teste prolongado', 'result' => 'passed'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'quality_check', 'solution_description' => 'Ajuste final.'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Funcional'])->assertSessionHasErrors('process');
        $this->action($order, 'quality', ['procedures' => 'Teste do novo ciclo.', 'result' => 'passed'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'completed'])->assertSessionHasErrors('final_result');
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Equipamento funcional.'])->assertSessionHasNoErrors();
        $this->assertNotNull($order->refresh()->completed_at);
        $this->assertSame($admin->id, $order->completed_by);
        $this->action($order, 'transition', ['status' => 'delivered', 'delivery_recipient' => 'Cliente'])->assertSessionHasErrors('process');
        $this->action($order, 'transition', ['status' => 'ready_for_delivery'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'delivered', 'delivery_recipient' => 'Maria', 'notes' => 'Entregue no balcão'])->assertSessionHasNoErrors();
        $this->assertSame($admin->id, $order->refresh()->delivered_by);
        $this->assertSame('Maria', $order->delivery_recipient);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame($id, $order->equipment_id);
        $count = $order->statusHistories()->count();
        $this->action($order, 'transition', ['status' => 'delivered', 'delivery_recipient' => 'Outra'])->assertSessionHasErrors('process');
        $this->action($order, 'transition', ['status' => 'cancelled', 'notes' => 'Cancelar'])->assertSessionHasErrors('process');
        $this->assertSame($count, $order->statusHistories()->count());
    }

    #[DataProvider('roles')]
    public function test_permissions_are_enforced_on_all_write_endpoints(string $role): void
    {
        $order = $this->open();
        $actor = $this->actor(UserRole::from($role));
        $this->actingAs($actor);
        $read = $role !== 'customer' && $role !== 'technician';
        $this->get(route('admin.service-orders.show', $order))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.service-orders.index'))->assertStatus($role === 'customer' ? 403 : 200);
        $create = in_array($role, ['admin', 'attendant']);
        $this->get(route('admin.service-orders.create'))->assertStatus($create ? 200 : 403);
        $this->get(route('admin.service-orders.receipt', $order))->assertStatus($create ? 200 : 403);
        foreach (['receive' => $create, 'assess' => $role === 'admin', 'prepare' => $role === 'admin', 'decide' => $create, 'work' => $role === 'admin', 'quality' => $role === 'admin', 'assign' => $role === 'admin'] as $operation => $allowed) {
            if (! $allowed) {
                $this->action($order, $operation)->assertForbidden();
            }
        }
        if (! $create) {
            $this->post(route('admin.service-orders.store'), $this->data($order->equipment))->assertForbidden();
        }
        if ($role !== 'admin') {
            $this->action($order, 'transition', ['status' => 'cancelled', 'notes' => 'Tentativa'])->assertForbidden();
        }
    }

    public static function roles(): array
    {
        return array_map(fn ($role) => [$role->value], UserRole::cases());
    }

    public function test_assigned_technician_can_assess_and_work_but_cannot_see_or_change_other_orders(): void
    {
        $technician = $this->actor(UserRole::Technician);
        $admin = $this->actor();
        $order = $this->open($admin, extra: ['assigned_technician_id' => $technician->id]);
        $other = $this->open($admin);
        $this->actingAs($admin);
        $this->receive($order);
        $this->actingAs($technician);
        $this->get(route('admin.service-orders.show', $order))->assertOk();
        $this->get(route('admin.service-orders.show', $other))->assertForbidden();
        $response = $this->get(route('admin.service-orders.index'))->assertOk();
        $this->assertSame(1, $response->viewData('orders')->total());
        $this->action($order, 'transition', ['status' => 'under_evaluation'])->assertSessionHasNoErrors();
        $this->action($order, 'assess', ['identified_problem' => 'Defeito', 'diagnosis' => 'Fonte', 'recommended_services' => 'Substituir'])->assertSessionHasNoErrors();
        $this->action($other, 'assess', ['identified_problem' => 'Defeito', 'diagnosis' => 'Fonte', 'recommended_services' => 'Substituir'])->assertForbidden();
        $this->assertSame($technician->id, $order->assessments()->sole()->technician_id);
        $this->assertSame(1, $technician->assignedServiceOrders()->count());
        $this->delete('/admin/service-orders/'.$order->id.'/work/1')->assertStatus(404);
    }

    public function test_portal_ownership_decision_and_photo_access_survive_equipment_transfer_without_internal_leaks(): void
    {
        $user = $this->actor(UserRole::Customer);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $order = $this->open(equipment: Equipment::factory()->create(['customer_id' => $customer->id]), extra: ['internal_notes' => 'SEGREDO-ADMIN', 'initial_observations' => 'SEGREDO-RECEBIMENTO']);
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $this->quote($order);
        $photo = $order->photos()->first();
        $this->actingAs($user);
        $this->get(route('portal.service-orders.show', $order))->assertOk()->assertDontSee('SEGREDO-ADMIN')->assertDontSee('SEGREDO-TECNICO')->assertDontSee('SEGREDO-RECEBIMENTO')->assertDontSee('Substituir fonte.');
        $this->get(route('service-order-photos.show', $photo))->assertForbidden();
        $photo->update(['customer_visible' => true]);
        $this->get(route('service-order-photos.show', $photo))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('service-order-photos.show', [$photo, 'download' => 1]))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=fotografia-'.$photo->id.'.png');
        $this->get('/storage/service-orders/'.$photo->file_path)->assertNotFound();
        $this->get(route('admin.service-orders.show', $order))->assertForbidden();
        $quote = $order->quotes()->latest('id')->first();
        $this->post(route('portal.service-orders.decide', $order), ['quote_id' => $quote->id, 'decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame($user->id, $quote->fresh()->approved_by);
        $otherUser = $this->actor(UserRole::Customer);
        $otherCustomer = Customer::factory()->create(['user_id' => $otherUser->id]);
        $order->equipment->update(['customer_id' => $otherCustomer->id]);
        $this->get(route('portal.service-orders.show', $order))->assertOk();
        $this->actingAs($otherUser);
        $this->get(route('portal.service-orders.show', $order))->assertForbidden();
        $this->get(route('service-order-photos.show', $photo))->assertForbidden();
        $this->post(route('portal.service-orders.decide', $order), ['quote_id' => $quote->id, 'decision' => 'approved'])->assertForbidden();
        $this->assertSame(0, $this->get(route('portal.service-orders.index'))->viewData('orders')->total());
        $this->assertSame($customer->id, $order->fresh()->customer_id);
    }

    public function test_customer_rejection_requires_reason_and_new_quote_cannot_be_bypassed(): void
    {
        $user = $this->actor(UserRole::Customer);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $order = $this->open(equipment: Equipment::factory()->create(['customer_id' => $customer->id]));
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $this->quote($order);
        $old = $order->quotes()->latest('id')->first();
        $this->quote($order);
        $this->actingAs($user);
        $this->post(route('portal.service-orders.decide', $order), ['quote_id' => $old->id, 'decision' => 'approved'])->assertSessionHasErrors('process');
        $current = $order->quotes()->latest('id')->first();
        $this->post(route('portal.service-orders.decide', $order), ['quote_id' => $current->id, 'decision' => 'rejected'])->assertSessionHasErrors('notes');
        $this->post(route('portal.service-orders.decide', $order), ['quote_id' => $current->id, 'decision' => 'rejected', 'notes' => 'Não autorizado.'])->assertSessionHasNoErrors();
        $this->assertSame('Não autorizado.', $current->fresh()->rejection_reason);
        $this->assertNotNull($current->fresh()->rejected_at);
        $this->assertSame(Status::Rejected, $order->fresh()->status);
    }

    public function test_critical_decision_and_transition_roll_back_if_history_fails(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $this->quote($order);
        $quote = $order->quotes()->latest('id')->first();
        DB::unprepared("CREATE TRIGGER reject_transition_history BEFORE INSERT ON service_order_status_histories BEGIN SELECT RAISE(ABORT, 'history unavailable'); END");
        $this->withoutExceptionHandling();
        try {
            $this->action($order, 'decide', ['quote_id' => $quote->id, 'decision' => 'approved', 'notes' => 'Cliente aprovou presencialmente.']);
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame('pending', $quote->fresh()->status);
            $this->assertSame(Status::AwaitingApproval, $order->fresh()->status);
        }
        try {
            $this->action($order, 'transition', ['status' => 'cancelled', 'notes' => 'Motivo do cancelamento.']);
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame(Status::AwaitingApproval, $order->fresh()->status);
        } finally {
            DB::unprepared('DROP TRIGGER reject_transition_history');
        }
    }

    public function test_filters_metrics_pagination_and_eager_loading_are_scoped_and_validated(): void
    {
        $admin = $this->actor();
        $this->actingAs($admin);
        foreach (range(1, 17) as $i) {
            $this->open($admin, extra: ['priority' => $i === 17 ? 'urgent' : 'normal']);
        }
        $response = $this->get(route('admin.service-orders.index'))->assertOk();
        $this->assertSame(17, $response->viewData('orders')->total());
        $this->assertCount(15, $response->viewData('orders'));
        $this->assertSame(17, $response->viewData('counts')['open']);
        foreach (['customer', 'equipment', 'assignedTechnician'] as $relation) {
            $this->assertTrue($response->viewData('orders')->first()->relationLoaded($relation));
        }
        $filtered = $this->get(route('admin.service-orders.index', ['priority' => 'urgent', 'sort' => 'oldest']))->assertOk();
        $this->assertSame(1, $filtered->viewData('orders')->total());
        $this->assertSame(1, $filtered->viewData('counts')['open']);
        $this->get(route('admin.service-orders.index', ['sort' => 'DROP TABLE service_orders', 'page' => -1, 'from' => 'invalid', 'priority' => 'invalid']))->assertSessionHasErrors(['sort', 'page', 'from', 'priority']);
        $this->get(route('admin.service-orders.equipment-options', ['customer_id' => ServiceOrder::first()->customer_id]))->assertOk()->assertJsonCount(1, 'options');
        $this->get(route('admin.service-orders.index', ['until' => now()->format('Y-m-d')]))->assertOk();
    }

    public function test_assignment_is_admin_only_and_immediately_changes_technician_scope(): void
    {
        $order = $this->open();
        $first = $this->actor(UserRole::Technician);
        $second = $this->actor(UserRole::Technician);
        $this->actingAs($this->actor());
        $this->action($order, 'assign', ['assigned_technician_id' => $first->id, 'notes' => 'Primeira atribuição'])->assertSessionHasNoErrors();
        $this->actingAs($first)->get(route('admin.service-orders.show', $order))->assertOk();
        $this->action($order, 'assign', ['assigned_technician_id' => $second->id])->assertForbidden();
        $this->actingAs($this->actor());
        $this->action($order, 'assign', ['assigned_technician_id' => $second->id, 'notes' => 'Redistribuição'])->assertSessionHasNoErrors();
        $this->actingAs($first)->get(route('admin.service-orders.show', $order))->assertForbidden();
        $this->actingAs($second)->get(route('admin.service-orders.show', $order))->assertOk();
        $this->assertSame(2, $order->statusHistories()->where('event_type', 'assigned')->count());
    }

    public function test_technician_work_is_attributed_by_server_and_records_have_no_edit_or_delete_endpoints(): void
    {
        $tech = $this->actor(UserRole::Technician);
        $order = $this->open(extra: ['assigned_technician_id' => $tech->id]);
        $this->actingAs($this->actor());
        $this->approved($order);
        $this->actingAs($tech);
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->action($order, 'work', ['description' => 'Atividade preservada', 'work_started_at' => now()->subHour()->format('Y-m-d\TH:i'), 'technician_id' => 999])->assertSessionHasNoErrors();
        $log = $order->workLogs()->sole();
        $this->assertSame($tech->id, $log->technician_id);
        $this->actingAs($this->actor(UserRole::Technician));
        $this->action($order, 'work', ['description' => 'Tentativa', 'work_started_at' => now()->format('Y-m-d\TH:i')])->assertForbidden();
        $this->put('/admin/service-orders/'.$order->id.'/work/'.$log->id, ['description' => 'Alterado'])->assertNotFound();
        $this->delete('/admin/service-orders/'.$order->id.'/work/'.$log->id)->assertNotFound();
        $this->assertSame('Atividade preservada', $log->fresh()->description);
    }

    public function test_photo_scope_covers_technicians_guests_and_private_storage_configuration(): void
    {
        $tech = $this->actor(UserRole::Technician);
        $order = $this->open(extra: ['assigned_technician_id' => $tech->id]);
        $this->actingAs($this->actor());
        $this->receive($order);
        $photo = $order->photos()->first();
        $this->assertFalse(config('filesystems.disks.service_order_photos.serve'));
        $this->assertSame('private', config('filesystems.disks.service_order_photos.visibility'));
        $this->actingAs($tech)->get(route('service-order-photos.show', $photo))->assertOk();
        Storage::disk('service_order_photos')->delete($photo->file_path);
        $this->get(route('service-order-photos.show', $photo))->assertNotFound();
        $this->actingAs($this->actor(UserRole::Technician))->get(route('service-order-photos.show', $photo))->assertForbidden();
        auth()->logout();
        $this->get(route('service-order-photos.show', $photo))->assertRedirect(route('login'));
    }

    public function test_published_diagnosis_excludes_technical_notes_from_portal(): void
    {
        $user = $this->actor(UserRole::Customer);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $order = $this->open(equipment: Equipment::factory()->create(['customer_id' => $customer->id]));
        $this->actingAs($this->actor());
        $this->receive($order);
        $this->action($order, 'transition', ['status' => 'under_evaluation'])->assertSessionHasNoErrors();
        $this->action($order, 'assess', ['identified_problem' => 'Problema', 'diagnosis' => 'Diagnóstico público autorizado.', 'recommended_services' => 'Serviço', 'technical_notes' => 'NOTA-PRIVADA', 'customer_visible' => 1])->assertSessionHasNoErrors();
        $this->actingAs($user)->get(route('portal.service-orders.show', $order))->assertOk()->assertSee('Diagnóstico público autorizado.')->assertDontSee('NOTA-PRIVADA');
    }

    public function test_cancellation_requires_reason_and_terminal_orders_cannot_be_reopened(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->action($order, 'transition', ['status' => 'cancelled'])->assertSessionHasErrors('process');
        $this->action($order, 'transition', ['status' => 'cancelled', 'notes' => 'Cliente desistiu antes do recebimento.'])->assertSessionHasNoErrors();
        $this->assertSame(Status::Cancelled, $order->fresh()->status);
        $this->assertSame('Cliente desistiu antes do recebimento.', $order->statusHistories()->latest('id')->first()->notes);
        foreach (['open', 'received', 'under_evaluation'] as $status) {
            $this->action($order, 'transition', ['status' => $status])->assertSessionHasErrors('process');
        }
        $this->action($order, 'assign', ['assigned_technician_id' => $this->actor(UserRole::Technician)->id])->assertSessionHasErrors('process');
    }

    public function test_quote_validation_rejects_discount_over_total_and_non_decimal_money(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $base = ['items' => [['item_type' => 'service', 'description' => 'Serviço', 'quantity' => 1, 'unit_price' => '10.00']]];
        $this->action($order, 'prepare', $base + ['discount' => '10.01'])->assertSessionHasErrors('process');
        $base['items'][0]['unit_price'] = '1e3';
        $this->action($order, 'prepare', $base)->assertSessionHasErrors('items.0.unit_price');
        $base['items'][0]['unit_price'] = '10.001';
        $this->action($order, 'prepare', $base)->assertSessionHasErrors('items.0.unit_price');
        $this->assertDatabaseCount('service_order_quotes', 0);
    }

    public function test_completion_without_solution_and_delivery_history_failure_leave_no_partial_data(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->working($order);
        $this->action($order, 'transition', ['status' => 'quality_check', 'solution_description' => 'Solução'])->assertSessionHasNoErrors();
        $this->action($order, 'quality', ['procedures' => 'Teste', 'result' => 'passed'])->assertSessionHasNoErrors();
        DB::table('service_orders')->where('id', $order->id)->update(['solution_description' => null]);
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Funcional'])->assertSessionHasErrors('process');
        DB::table('service_orders')->where('id', $order->id)->update(['solution_description' => 'Solução restaurada']);
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Funcional'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'ready_for_delivery'])->assertSessionHasNoErrors();
        DB::unprepared("CREATE TRIGGER reject_delivery_history BEFORE INSERT ON service_order_status_histories BEGIN SELECT RAISE(ABORT, 'history unavailable'); END");
        $this->withoutExceptionHandling();
        try {
            $this->action($order, 'transition', ['status' => 'delivered', 'delivery_recipient' => 'Cliente']);
            $this->fail('A entrega deveria sofrer rollback.');
        } catch (QueryException) {
            $this->assertNull($order->fresh()->delivered_at);
            $this->assertNull($order->fresh()->delivered_by);
            $this->assertSame(Status::ReadyForDelivery, $order->fresh()->status);
        } finally {
            DB::unprepared('DROP TRIGGER reject_delivery_history');
        }
    }

    public function test_rejected_quote_allows_checked_return_without_authorizing_repair(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->evaluation($order);
        $this->quote($order);
        $this->action($order, 'decide', ['quote_id' => $order->quotes()->latest('id')->value('id'), 'decision' => 'rejected', 'notes' => 'Cliente informou que não deseja reparo.'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasErrors('process');
        $this->action($order, 'transition', ['status' => 'quality_check', 'solution_description' => 'Nenhum reparo executado. Devolução após rejeição do orçamento.'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'in_progress'])->assertSessionHasErrors('process');
        $this->action($order, 'quality', ['procedures' => 'Conferência de acessórios e condição de saída.', 'result' => 'passed'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'completed', 'final_result' => 'Devolução sem reparo, conforme decisão do cliente.'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'ready_for_delivery'])->assertSessionHasNoErrors();
        $this->action($order, 'transition', ['status' => 'delivered', 'delivery_recipient' => 'Cliente'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('service_order_work_logs', 0);
        $this->assertSame(Status::Delivered, $order->fresh()->status);
    }

    public function test_csrf_is_required_and_no_common_history_delete_route_exists(): void
    {
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->app->instance('env', 'local');
        try {
            $this->action($order, 'transition', ['status' => 'cancelled', 'notes' => 'Tentativa'])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->delete('/admin/service-orders/'.$order->id.'/history/1')->assertNotFound();
        $this->assertSame(Status::Open, $order->fresh()->status);
        $this->assertDatabaseCount('service_order_status_histories', 1);
    }

    public function test_new_migration_is_reversible_without_removing_existing_equipment_tables(): void
    {
        $order = $this->open();
        $equipmentId = $order->equipment_id;
        $migration = require database_path('migrations/2026_12_08_000008_create_service_order_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('service_orders'));
        $this->assertDatabaseHas('equipments', ['id' => $equipmentId]);
        $migration->up();
        $this->assertDatabaseCount('service_orders', 0);
    }

    public function test_generic_signed_storage_route_cannot_bypass_photo_authorization(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('service-orders/private-audit.png', 'private-original');
        // A correctly signed URL must still not expose the parent private disk anonymously.
        $url = '/storage/service-orders/private-audit.png?expires='.now()->addMinute()->timestamp;
        $url .= '&signature='.hash_hmac('sha256', $url, config('app.key'));
        $this->assertTrue(URL::hasValidSignature(Request::create($url), absolute: false));
        $this->get($url)->assertNotFound();
    }

    public function test_denied_backend_json_responses_do_not_disclose_models_notes_or_traces(): void
    {
        config(['app.debug' => true]);
        $order = $this->open(extra: ['internal_notes' => 'PRIVATE-AUDIT-NOTE']);
        foreach ([UserRole::Customer, UserRole::Technician, UserRole::Finance, UserRole::Viewer, UserRole::Attendant] as $role) {
            $this->actingAs($this->actor($role));
            $url = match ($role) {
                UserRole::Customer => route('portal.service-orders.decide', $order),
                UserRole::Attendant => route('admin.service-orders.assign', $order),
                default => route('admin.service-orders.assess', $order),
            };
            $this->postJson($url, ['diagnosis' => 'Tentativa', 'decision' => 'approved', 'quote_id' => 999])
                ->assertForbidden()->assertJsonStructure(['message'])->assertJsonMissingPath('trace')
                ->assertJsonMissingPath('exception')->assertJsonMissingPath('file')->assertDontSee('PRIVATE-AUDIT-NOTE');
        }
        $this->actingAs($this->actor(UserRole::Customer))->getJson(route('portal.service-orders.show', $order))->assertForbidden()->assertJsonMissingPath('trace');
        $this->actingAs($this->actor(UserRole::Technician))->getJson(route('admin.service-orders.show', $order))->assertForbidden()->assertJsonMissingPath('trace');
        $this->actingAs($this->actor(UserRole::Customer))->getJson(route('portal.service-orders.show', 999999))
            ->assertNotFound()->assertJson(['message' => 'Recurso não encontrado.'])->assertJsonMissingPath('trace')->assertJsonMissingPath('exception');
    }

    public function test_receipt_rejects_over_twenty_images_and_php_request_size_limit(): void
    {
        config(['app.debug' => false]);
        $order = $this->open();
        $this->actingAs($this->actor());
        $this->action($order, 'receive', ['physical_condition' => 'Audit', 'functional_condition' => 'Audit', 'photos' => $this->photos(21)])->assertSessionHasErrors('photos');
        $this->withServerVariables(['CONTENT_LENGTH' => 230 * 1024 * 1024])->postJson(route('admin.service-orders.receive', $order))->assertStatus(413)->assertJsonMissingPath('trace');
        $this->assertDatabaseCount('service_order_receipts', 0);
        $this->assertDatabaseCount('service_order_photos', 0);
    }
}
