<?php

use App\Enums\UserRole;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\EquipmentCategoryController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\EquipmentOptionsController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('public.home');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:30,1')->name('login.store');
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/forgot-password', [PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'role:'.implode(',', UserRole::staffValues())])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
    Route::resource('customers', CustomerController::class)->except('destroy');
    Route::get('/equipment-options/customers', [EquipmentOptionsController::class, 'customers'])->name('equipment-options.customers');
    Route::get('/equipment-options/categories', [EquipmentOptionsController::class, 'categories'])->name('equipment-options.categories');
    Route::resource('equipments', EquipmentController::class)->except('destroy');
    Route::resource('equipment-categories', EquipmentCategoryController::class)->parameters(['equipment-categories' => 'category'])->except(['show', 'destroy']);
});

Route::prefix('portal')->name('portal.')->middleware(['auth', 'auth.session', 'role:customer'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'customer'])->name('dashboard');
});

// Temporary visual review only. Remove after the layouts are approved.
if (app()->environment('local')) {
    Route::get('/demo/layouts/{context?}', function (string $context = 'public') {
        abort_unless(in_array($context, ['public', 'admin', 'customer'], true), 404);

        return view('demo.layouts', ['context' => $context]);
    })->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])->name('demo.layouts');
}
