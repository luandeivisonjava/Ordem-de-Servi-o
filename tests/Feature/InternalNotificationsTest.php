<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\User;
use App\Services\Notifications\InternalNotifications;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InternalNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    private function publish(User $user, string $origin = 'event-1', array $extra = [])
    {
        return app(InternalNotifications::class)->record($user, ['origin_key' => $origin, 'kind' => 'general', 'title' => 'Título individual', 'message' => 'Mensagem individual', ...$extra]);
    }

    public function test_record_deduplicates_per_recipient_without_overwriting_original_event(): void
    {
        $one = User::factory()->create();
        $two = User::factory()->create();
        $first = $this->publish($one);
        $again = $this->publish($one, extra: ['title' => 'Outra versão']);
        $other = $this->publish($two);
        $this->assertSame($first->id, $again->id);
        $this->assertNotSame($first->id, $other->id);
        $this->assertSame('Título individual', $again->data['title']);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(1, $one->unreadNotifications()->count());
    }

    public static function roles(): array
    {
        return array_map(fn ($role) => [$role->value], UserRole::cases());
    }

    #[DataProvider('roles')]
    public function test_every_role_can_only_read_its_own_notifications(string $role): void
    {
        $one = User::factory()->create(['role' => $role]);
        $two = User::factory()->create();
        $mine = $this->publish($one);
        $foreign = $this->publish($two);
        $this->actingAs($one)->get('/notifications')->assertOk()->assertSee('Notificações: 1 não lidas');
        $this->get('/notifications/'.$foreign->id.'/open')->assertNotFound();
        $this->patch('/notifications/'.$foreign->id.'/read')->assertNotFound();
        $this->patch('/notifications/'.$mine->id.'/read')->assertRedirect('/notifications');
        $time = $mine->fresh()->read_at;
        $this->patch('/notifications/'.$mine->id.'/read')->assertRedirect();
        $this->assertEquals($time, $mine->fresh()->read_at);
        $this->assertNull($foreign->fresh()->read_at);
        $this->get('/notifications')->assertSee('Notificações: 0 não lidas');
        $this->get('/notifications/'.$mine->id.'/open')->assertRedirect(route($one->role->dashboardRoute()));
    }

    public function test_pagination_filters_escaping_and_no_external_url_redirect(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 17; $i++) {
            $this->publish($user, 'event-'.$i, ['title' => '<script>forbidden()</script>', 'url' => 'https://external.invalid']);
        }
        $this->actingAs($user)->get('/notifications?state=unread&kind=general')->assertOk()->assertDontSee('<script>forbidden()</script>', false)->assertViewHas('notifications', fn ($rows) => $rows->total() === 17 && $rows->count() === 15);
        $this->get('/notifications?page=2')->assertViewHas('notifications', fn ($rows) => $rows->count() === 2);
        $this->get('/notifications?state=read')->assertSee('Nenhuma notificação encontrada.');
        $this->getJson('/notifications?kind=external')->assertUnprocessable();
        $this->get('/notifications/'.$user->inbox()->first()->id.'/open')->assertRedirect(route('portal.dashboard'));
    }

    public function test_resource_link_is_reauthorized_after_ownership_transfer(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $equipment = Equipment::factory()->create(['customer_id' => $customer->id]);
        $item = $this->publish($user, extra: ['kind' => 'equipment', 'entity_id' => $equipment->id]);
        $this->actingAs($user)->get('/notifications/'.$item->id.'/open')->assertRedirect(route('portal.equipments.show', $equipment));
        $equipment->update(['customer_id' => Customer::factory()->create()->id]);
        $this->get('/notifications/'.$item->id.'/open')->assertForbidden();
    }

    public function test_arbitrary_payload_cannot_expose_foreign_records_or_external_urls(): void
    {
        $user = User::factory()->create();
        $equipment = Equipment::factory()->create();
        $item = $this->publish($user);
        $item->update(['data' => ['title' => 'Referência indisponível', 'kind' => 'equipment', 'entity_id' => $equipment->id, 'url' => 'https://external.invalid']]);
        $this->actingAs($user)->get('/notifications/'.$item->id.'/open')->assertForbidden();
        $item->update(['data' => ['kind' => 'external', 'url' => 'https://external.invalid']]);
        $this->get('/notifications/'.$item->id.'/open')->assertForbidden();
    }

    public function test_empty_inbox_and_anonymous_access_do_not_create_notifications(): void
    {
        $this->get('/notifications')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('Nenhuma notificação encontrada.');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_open_is_read_only_and_database_unique_key_enforces_deduplication(): void
    {
        $user = User::factory()->create();
        $item = $this->publish($user);
        $this->actingAs($user)->get('/notifications/'.$item->id.'/open')->assertRedirect();
        $this->assertNull($item->fresh()->read_at);
        $this->get('/notifications/'.$item->id.'/read')->assertMethodNotAllowed();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => $item->type, 'notifiable_type' => $item->notifiable_type, 'notifiable_id' => $user->id, 'origin_key' => $item->origin_key, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }
}
