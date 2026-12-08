<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\User;
use App\Policies\CustomerPolicy;
use App\Policies\EquipmentCategoryPolicy;
use App\Policies\EquipmentPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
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
        Gate::policy(Equipment::class, EquipmentPolicy::class);
        Gate::policy(EquipmentCategory::class, EquipmentCategoryPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        $resetUrl = function ($user, string $token) {
            return rtrim(config('app.url'), '/').route('password.reset', ['token' => $token], false)
                .'?email='.rawurlencode($user->getEmailForPasswordReset());
        };
        ResetPassword::createUrlUsing($resetUrl);
        ResetPassword::toMailUsing(function ($user, string $token) use ($resetUrl) {
            return (new MailMessage)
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
