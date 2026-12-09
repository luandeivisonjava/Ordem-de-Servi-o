<?php

use App\Enums\UserRole;
use App\Http\Controllers\Admin\CatalogCategoryController;
use App\Http\Controllers\Admin\CatalogItemController;
use App\Http\Controllers\Admin\CatalogQuoteOptionsController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\EquipmentCategoryController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\EquipmentOptionsController;
use App\Http\Controllers\Admin\FinancialController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReportPdfController;
use App\Http\Controllers\Admin\ServiceOrderController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Portal\CustomerAreaController;
use App\Http\Controllers\ServiceOrderPhotoController;
use App\Support\ReportAccess;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('public.home');
})->middleware('guest')->name('home');

Route::get('/dashboard', function (Request $request) {
    return redirect()->route($request->user()->role->dashboardRoute());
})->middleware(['auth', 'auth.session'])->name('dashboard');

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
Route::middleware(['auth', 'auth.session'])->prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{notification}/open', 'open')->whereUuid('notification')->name('open');
    Route::patch('{notification}/read', 'read')->whereUuid('notification')->name('read');
});
Route::get('financial-accounts/{account}/statement', [ReportPdfController::class, 'account'])->middleware(['auth', 'auth.session', 'throttle:20,1'])->name('financial-accounts.statement');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'role:'.implode(',', UserRole::staffValues())])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
    Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{section}/pdf', [ReportPdfController::class, 'report'])->whereIn('section', array_keys(ReportAccess::SECTIONS))->middleware('throttle:20,1')->name('pdf');
        Route::get('{section}/export', 'export')->whereIn('section', array_keys(ReportAccess::SECTIONS))->middleware('throttle:20,1')->name('export');
        Route::get('{section}', 'index')->whereIn('section', array_keys(ReportAccess::SECTIONS))->name('show');
    });
    Route::prefix('team')->name('team.')->controller(TeamController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('employees', 'employees')->name('employees.index');
        Route::get('employees/create', 'create')->name('employees.create');
        Route::post('employees', 'save')->defaults('operation', 'save')->name('employees.store');
        Route::get('employees/{employee}', 'show')->name('employees.show');
        Route::get('users', 'users')->name('users.index');
        Route::get('users/{user}', 'user')->name('users.show');
        Route::get('users/{user}/edit', 'edit')->name('users.edit');
        Route::put('users/{user}', 'save')->defaults('operation', 'save')->name('users.update');
        Route::post('users/{user}/reset-password', 'reset')->defaults('operation', 'reset')->middleware('throttle:10,1')->name('users.reset');
        Route::get('specialties', 'specialties')->name('specialties');
        Route::post('specialties', 'specialty')->defaults('operation', 'specialty')->name('specialties.store');
        Route::put('specialties/{specialty}', 'specialty')->defaults('operation', 'specialty')->name('specialties.update');
        Route::get('workload', 'workload')->name('workload');
        Route::get('assignments', 'assignments')->name('assignments');
        Route::get('assignments/{serviceOrder}', 'assignment')->name('assignments.show');
    });
    Route::prefix('finance')->name('finance.')->controller(FinancialController::class)->group(function () {
        Route::get('accounts/{account}/statement', [ReportPdfController::class, 'account'])->middleware('throttle:20,1')->name('accounts.statement');
        Route::get('/', 'index')->name('index');
        Route::get('accounts', 'accounts')->name('accounts.index');
        Route::get('accounts/create', 'create')->name('accounts.create');
        Route::post('accounts', 'save')->defaults('operation', 'save')->name('accounts.store');
        Route::get('accounts/{account}', 'show')->name('accounts.show');
        Route::get('accounts/{account}/edit', 'edit')->name('accounts.edit');
        Route::put('accounts/{account}', 'save')->defaults('operation', 'save')->name('accounts.update');
        foreach (['settle', 'cancel', 'discount'] as $financialOperation) {
            Route::post('accounts/{account}/'.$financialOperation, 'operation')->defaults('operation', $financialOperation)->name('accounts.'.$financialOperation);
        }
        Route::post('accounts/{account}/entries/{entry}/reverse', 'reverse')->defaults('operation', 'reverse')->name('entries.reverse');
        Route::post('service-orders/{serviceOrder}', 'sync')->defaults('operation', 'sync')->name('orders.sync');
        Route::get('cash', 'cash')->name('cash');
        Route::get('history', 'history')->name('history');
        Route::get('categories', 'categories')->name('categories');
        Route::post('categories', 'category')->defaults('operation', 'category')->name('categories.store');
        Route::put('categories/{category}', 'category')->defaults('operation', 'category')->name('categories.update');
    });
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('stock/movements', [StockController::class, 'movements'])->name('stock.movements');
    Route::get('stock/reservations', [StockController::class, 'reservations'])->name('stock.reservations');
    Route::get('stock/operations/create', [StockController::class, 'create'])->name('stock.operations.create');
    Route::post('stock/operations', [StockController::class, 'store'])->name('stock.operations.store');
    Route::get('stock/products/{product}', [StockController::class, 'product'])->name('stock.products.show');
    Route::put('stock/products/{product}/minimum', [StockController::class, 'minimum'])->defaults('operation', 'minimum')->name('stock.minimum');
    Route::get('stock/service-orders/{serviceOrder}', [StockController::class, 'order'])->name('stock.orders.show');
    foreach (['reserve', 'release', 'consume', 'return'] as $stockOperation) {
        Route::post('stock/service-orders/{serviceOrder}/'.$stockOperation, [StockController::class, 'action'])->defaults('operation', $stockOperation)->name('stock.orders.'.$stockOperation);
    }
    foreach (['services', 'products'] as $catalog) {
        Route::prefix($catalog)->name($catalog.'.')->group(function () use ($catalog) {
            foreach ([['GET', '/', 'index'], ['GET', 'create', 'create'], ['POST', '/', 'store'], ['GET', '{record}', 'show'], ['GET', '{record}/edit', 'edit'], ['PUT', '{record}', 'update']] as [$method,$uri,$action]) {
                Route::match([$method], $uri, [CatalogItemController::class, $action])->defaults('catalog', $catalog)->whereNumber('record')->name($action);
            }
        });
        $categoryRoute = $catalog === 'services' ? 'service-categories' : 'product-categories';
        Route::prefix($categoryRoute)->name($categoryRoute.'.')->group(function () use ($catalog) {
            foreach ([['GET', '/', 'index'], ['GET', 'create', 'create'], ['POST', '/', 'store'], ['GET', '{record}/edit', 'edit'], ['PUT', '{record}', 'update']] as [$method,$uri,$action]) {
                Route::match([$method], $uri, [CatalogCategoryController::class, $action])->defaults('catalog', $catalog)->defaults('categoryMode', true)->whereNumber('record')->name($action);
            }
        });
    }
    Route::get('service-orders/{serviceOrder}/catalog-options', CatalogQuoteOptionsController::class)->name('service-orders.catalog-options');
    Route::get('service-orders/equipment-options', [ServiceOrderController::class, 'equipmentOptions'])->name('service-orders.equipment-options');
    Route::resource('service-orders', ServiceOrderController::class)->parameters(['service-orders' => 'serviceOrder'])->only(['index', 'create', 'store', 'show']);
    Route::get('service-orders/{serviceOrder}/receipt', [ServiceOrderController::class, 'receipt'])->name('service-orders.receipt');
    foreach (['receive', 'assess', 'prepare', 'decide', 'work', 'quality', 'assign', 'transition'] as $operation) {
        Route::post('service-orders/{serviceOrder}/'.$operation, [ServiceOrderController::class, 'action'])->defaults('operation', $operation)->name('service-orders.'.$operation);
    }
    Route::resource('customers', CustomerController::class)->except('destroy');
    Route::get('/equipment-options/customers', [EquipmentOptionsController::class, 'customers'])->name('equipment-options.customers');
    Route::get('/equipment-options/categories', [EquipmentOptionsController::class, 'categories'])->name('equipment-options.categories');
    Route::resource('equipments', EquipmentController::class)->except('destroy');
    Route::resource('equipment-categories', EquipmentCategoryController::class)->parameters(['equipment-categories' => 'category'])->except(['show', 'destroy']);
});

Route::prefix('portal')->name('portal.')->middleware(['auth', 'auth.session', 'role:customer'])->group(function () {
    Route::controller(CustomerAreaController::class)->group(function () {
        Route::get('equipments', 'equipments')->name('equipments.index');
        Route::get('equipments/{equipment}', 'equipment')->whereNumber('equipment')->name('equipments.show');
        Route::get('quotes', 'quotes')->name('quotes.index');
        Route::get('finance', 'finance')->name('finance.index');
        Route::get('finance/{account}', 'account')->whereNumber('account')->name('finance.show');
        Route::get('profile', 'profile')->name('profile.edit');
        Route::patch('profile', 'updateProfile')->name('profile.update');
    });
    Route::get('/dashboard', [DashboardController::class, 'customer'])->name('dashboard');
    Route::get('/', [App\Http\Controllers\Portal\ServiceOrderController::class, 'index'])->name('index');
    Route::get('service-orders', [App\Http\Controllers\Portal\ServiceOrderController::class, 'index'])->name('service-orders.index');
    Route::get('service-orders/{serviceOrder}', [App\Http\Controllers\Portal\ServiceOrderController::class, 'show'])->name('service-orders.show');
    Route::post('service-orders/{serviceOrder}/decision', [App\Http\Controllers\Portal\ServiceOrderController::class, 'decide'])->defaults('operation', 'decide')->name('service-orders.decide');
});

Route::get('service-order-photos/{photo}', ServiceOrderPhotoController::class)->middleware(['auth', 'auth.session'])->name('service-order-photos.show');
Route::get('financial-receipts/{entry}', [FinancialController::class, 'receipt'])->middleware(['auth', 'auth.session'])->name('financial-receipts.show');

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
