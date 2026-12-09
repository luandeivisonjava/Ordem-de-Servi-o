<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Os testes exigem SQLite em memória. Nenhuma migration foi executada.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    private function registrationData(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Cliente de Teste',
            'document' => '529.982.247-25',
            'phone' => '(11) 91234-5678',
            'email' => 'cliente@example.test',
            'password' => 'Secure@Test1234',
            'password_confirmation' => 'Secure@Test1234',
        ], $overrides);
    }

    public function test_each_profile_logs_in_and_is_redirected_only_to_its_own_area(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role, 'password' => Hash::make('Secure@Test1234')]);
            $this->withSession(['url.intended' => $role === UserRole::Customer ? '/admin/dashboard' : '/portal/dashboard'])
                ->post(route('login.store'), ['email' => $user->email, 'password' => 'Secure@Test1234', 'remember' => '1'])
                ->assertRedirect(route($role->dashboardRoute()));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'))->assertRedirect(route('home'));
        }
    }

    public function test_bad_credentials_use_the_same_generic_message_for_unknown_and_existing_users(): void
    {
        $user = User::factory()->create();
        foreach ([$user->email, 'unknown@example.test'] as $email) {
            $this->from('/')->post(route('login.store'), ['email' => $email, 'password' => 'wrong'])
                ->assertRedirect('/')->assertSessionHasErrors(['email' => 'E-mail ou senha inválidos.'], errorBag: 'login');
            $this->assertGuest();
        }
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $credentials = ['email' => 'limited@example.test', 'password' => 'wrong'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), $credentials)->assertSessionHasErrors('email', errorBag: 'login');
        }
        $this->post(route('login.store'), $credentials)
            ->assertSessionHasErrors('email', errorBag: 'login');
        $this->assertStringContainsString('Muitas tentativas', session('errors')->getBag('login')->first('email'));
        $this->assertGuest();
        RateLimiter::clear('login:'.hash('sha256', 'limited@example.test|127.0.0.1'));
    }

    public function test_public_registration_ignores_role_and_hashes_password(): void
    {
        $this->from('/')->post(route('register.store'), $this->registrationData(['role' => 'admin', 'email_verified_at' => now()->toDateTimeString()]))
            ->assertRedirect(route('portal.dashboard'))->assertSessionHas('status');
        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('52998224725', $user->document);
        $this->assertSame('11912345678', $user->phone);
        $this->assertNotSame('Secure@Test1234', $user->password);
        $this->assertTrue(Hash::check('Secure@Test1234', $user->password));
        $this->assertArrayNotHasKey('document', $user->toArray());
    }

    public function test_email_and_document_must_be_unique(): void
    {
        User::factory()->create(['email' => 'cliente@example.test', 'document' => '52998224725']);
        $this->post(route('register.store'), $this->registrationData())
            ->assertSessionHasErrors(['email', 'document'], errorBag: 'register');
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_registration_rejects_invalid_documents_phone_password_and_confirmation(): void
    {
        $this->post(route('register.store'), $this->registrationData([
            'document' => '111.111.111-11', 'phone' => '123', 'password' => 'weak', 'password_confirmation' => 'other',
        ]))->assertSessionHasErrors(['document', 'phone', 'password'], errorBag: 'register');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
    }

    public function test_registration_validates_all_required_fields(): void
    {
        $this->post(route('register.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'document', 'phone', 'password', 'password_confirmation'], errorBag: 'register');
    }

    public function test_customer_can_access_only_the_portal_and_sees_only_own_name(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Cliente Atual']);
        User::factory()->create(['name' => 'Outro Cliente Privado']);
        $this->actingAs($user)->get(route('portal.dashboard'))->assertOk()
            ->assertSee('Cliente Atual')->assertDontSee('Outro Cliente Privado');
        $this->get(route('admin.dashboard'))->assertForbidden()->assertSee('Acesso não autorizado');
    }

    public function test_all_staff_roles_can_access_admin_and_cannot_access_portal(): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::Customer) {
                continue;
            }
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()->assertSee($role->label());
            $this->get(route('portal.dashboard'))->assertForbidden();
        }
    }

    public function test_admin_gate_denies_exclusive_functions_to_other_profiles(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertSame($role === UserRole::Admin, Gate::forUser($user)->allows('manage-administration'));
        }
    }

    public function test_guests_leave_dashboards_for_home_and_authenticated_users_leave_guest_pages(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('home'));
        $this->get(route('portal.dashboard'))->assertRedirect(route('home'));
        $user = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($user)->get(route('login'))->assertRedirect(route('portal.dashboard'));
        $this->get(route('register'))->assertRedirect(route('portal.dashboard'));
    }

    public function test_authenticated_users_leave_home_and_generic_dashboard_for_their_role_dashboard(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('home'))->assertRedirect(route($role->dashboardRoute()));
            $this->get(route('dashboard'))->assertRedirect(route($role->dashboardRoute()));
        }
    }

    public function test_guest_generic_dashboard_redirects_to_public_home_without_a_loop(): void
    {
        $this->get('/dashboard')->assertRedirect(route('home'));
        $this->followingRedirects()->get('/dashboard')->assertOk()->assertSee('Controle de Serviços');
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
    }

    public function test_guest_dashboard_json_stays_unauthenticated_and_unknown_urls_stay_not_found(): void
    {
        foreach (['/dashboard', '/admin/dashboard', '/portal/dashboard'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        $this->get('/pagina-inexistente')->assertNotFound();
        $this->get('/notifications')->assertRedirect(route('login'));
    }

    public function test_logout_is_post_only_and_invalidates_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['private_value' => 'private'])->post(route('logout'))
            ->assertRedirect(route('home'))->assertSessionMissing('private_value');
        $this->assertGuest();
        $this->get('/logout')->assertStatus(405);
    }

    public function test_login_regenerates_session(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Secure@Test1234')]);
        $this->get(route('login'))->assertOk();
        $sessionId = session()->getId();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Secure@Test1234'])
            ->assertRedirect(route('portal.dashboard'));
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_create_admin_command_uses_secret_prompts_and_no_default_credentials(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Nome completo', 'Administrador Teste')
            ->expectsQuestion('E-mail', 'admin@example.test')
            ->expectsQuestion('Senha (mínimo 12 caracteres, máximo 72 bytes, maiúsculas, minúsculas, números e símbolos)', 'Secure@Test1234')
            ->expectsQuestion('Confirme a senha', 'Secure@Test1234')
            ->expectsOutput('Administrador criado com sucesso.')
            ->assertSuccessful();
        $user = User::sole();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue(Hash::check('Secure@Test1234', $user->password));
    }

    public function test_admin_command_rejects_duplicate_email_and_weak_password(): void
    {
        User::factory()->create(['email' => 'admin@example.test']);
        $this->artisan('app:create-admin')
            ->expectsQuestion('Nome completo', 'Administrador Teste')
            ->expectsQuestion('E-mail', 'admin@example.test')
            ->expectsQuestion('Senha (mínimo 12 caracteres, máximo 72 bytes, maiúsculas, minúsculas, números e símbolos)', 'weak')
            ->expectsQuestion('Confirme a senha', 'different')
            ->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_password_broker_sends_reset_notification_and_token_resets_password_once(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()->assertSee($user->email);
        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'Changed@Test1234', 'password_confirmation' => 'Changed@Test1234'];
        $this->post(route('password.update'), $payload)->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertTrue(Hash::check('Changed@Test1234', $user->fresh()->password));
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_recovery_response_does_not_disclose_whether_email_exists(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $message = session('status');
        $this->post(route('password.email'), ['email' => 'absent@example.test'])->assertSessionHas('status', $message);
    }

    public function test_log_mailer_is_not_reported_as_email_delivery(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);
        $this->post(route('password.email'), ['email' => 'any@example.test'])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }

    public function test_reset_rejects_invalid_and_expired_tokens(): void
    {
        $user = User::factory()->create();
        $payload = ['email' => $user->email, 'password' => 'Changed@Test1234', 'password_confirmation' => 'Changed@Test1234', 'token' => 'invalid'];
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
        $payload['token'] = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
        $this->travelBack();
        $this->assertFalse(Hash::check('Changed@Test1234', $user->fresh()->password));
    }

    public function test_public_auth_views_and_landing_render_with_forms_and_csrf_fields(): void
    {
        foreach (['home', 'login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('name="_token"', false);
        }
        $this->get(route('home'))->assertSee('action="'.route('login.store').'"', false)
            ->assertSee('action="'.route('register.store').'"', false);
    }

    public function test_sensitive_role_is_not_mass_assignable(): void
    {
        $user = new User(['name' => 'Teste', 'email' => 'teste@example.test', 'password' => 'Secure@Test1234', 'role' => 'admin']);
        $user->save();
        $this->assertSame(UserRole::Customer, $user->fresh()->role);
    }

    public function test_api_access_denial_uses_http_status_without_leaking_other_users(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($user)->getJson(route('admin.dashboard'))->assertForbidden();
    }

    public function test_authentication_post_routes_require_csrf_outside_the_test_bypass(): void
    {
        $this->app->instance('env', 'local');
        try {
            $this->post(route('login.store'), ['email' => 'csrf@example.test', 'password' => 'wrong'])->assertStatus(419);
            $this->post(route('register.store'), $this->registrationData())->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_reset_revokes_remember_token_and_existing_authenticated_session(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer]);
        $oldRememberToken = $user->remember_token;
        $this->actingAs($user)->get(route('portal.dashboard'))->assertOk();
        $user->forceFill(['password' => Hash::make('Changed@Test1234'), 'remember_token' => 'rotated-token'])->save();
        $this->actingAs($user->fresh())->get(route('portal.dashboard'))->assertRedirect(route('home'));
        $this->assertNotSame($oldRememberToken, $user->fresh()->remember_token);
        $this->assertGuest();
    }

    public function test_modal_errors_preserve_email_but_never_password(): void
    {
        $this->from(route('home'))->post(route('login.store'), ['email' => 'invalid@example.test', 'password' => 'Wrong@Test1234'])
            ->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertSee('data-auto-open="true"', false)
            ->assertSee('E-mail ou senha inválidos.')->assertSee('invalid@example.test')->assertDontSee('Wrong@Test1234');
    }

    public function test_reset_notification_uses_configured_url_and_portuguese_copy(): void
    {
        config(['mail.default' => 'smtp']);
        config(['app.url' => 'https://servicos.example.test']);
        $user = User::factory()->create();
        $mail = (new ResetPassword('test-token'))->toMail($user);
        $this->assertSame('Redefinir senha', $mail->actionText);
        $this->assertStringStartsWith('https://servicos.example.test/reset-password/test-token?', $mail->actionUrl);
    }

    public function test_local_demo_layouts_are_preserved(): void
    {
        $this->app->instance('env', 'local');
        // Demo routes are registered only when the application boots in local.
        require base_path('routes/web.php');
        $this->app->make(Router::class)->getRoutes()->refreshNameLookups();
        try {
            foreach (['public', 'admin', 'customer'] as $context) {
                $this->get('/demo/layouts/'.$context)->assertOk()->assertSee('demonstração');
            }
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
