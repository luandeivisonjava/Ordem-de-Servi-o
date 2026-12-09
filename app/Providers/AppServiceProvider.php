<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\User;
use App\Policies\CatalogPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\EmployeePolicy;
use App\Policies\EquipmentCategoryPolicy;
use App\Policies\EquipmentPolicy;
use App\Policies\FinancialAccountPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\StockPolicy;
use App\Services\Auth\PasswordResetMailer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('secure_password_reset', fn ($config) => app(PasswordResetMailer::class)->transport());
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(FinancialAccount::class, FinancialAccountPolicy::class);
        Gate::policy(StockBalance::class, StockPolicy::class);
        foreach ([Service::class, Product::class, ServiceCategory::class, ProductCategory::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }
        Gate::policy(ServiceOrder::class, ServiceOrderPolicy::class);
        Gate::policy(Equipment::class, EquipmentPolicy::class);
        Gate::policy(EquipmentCategory::class, EquipmentCategoryPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        $resetUrl = function ($user, string $token) {
            return rtrim(config('app.url'), '/').route('password.reset', ['token' => $token], false)
                .'?email='.rawurlencode($user->getEmailForPasswordReset());
        };
        ResetPassword::createUrlUsing($resetUrl);
        ResetPassword::toMailUsing(function ($user, string $token) use ($resetUrl) {
            app(PasswordResetMailer::class)->assertSafe();

            return (new MailMessage)
                ->mailer(PasswordResetMailer::NAME)
                ->subject('Redefinição de senha — Controle de Serviços')
                ->greeting('Olá, '.$user->name.'!')
                ->line('Recebemos uma solicitação para redefinir a senha da sua conta.')
                ->action('Redefinir senha', $resetUrl($user, $token))
                ->line('Este link expira em '.config('auth.passwords.users.expire').' minutos.')
                ->line('Se você não solicitou a redefinição, ignore esta mensagem.')
                ->salutation('Equipe Controle de Serviços');
        });

        Gate::define('manage-administration', fn (User $user) => $user->role === UserRole::Admin);
    }
}
