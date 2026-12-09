<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureUserRole;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', EnsureAccountActive::class);
        $middleware->alias(['role' => EnsureUserRole::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => route(
            $request->routeIs('dashboard', 'admin.dashboard', 'portal.dashboard') ? 'home' : 'login'
        ));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->role->dashboardRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Financial SQL can contain amounts and private notes. Never return SQL or bindings.
        $exceptions->render(function (QueryException $exception, Request $request) {
            if ($request->is('admin/reports*')) {
                $message = 'Não foi possível carregar o relatório. Tente novamente em instantes.';

                return $request->expectsJson() ? response()->json(['message' => $message], 503) : response($message, 503);
            }
            if ($request->is('admin/team*')) {
                $message = 'Não foi possível concluir a operação da equipe. Atualize a página e confira o histórico antes de tentar novamente.';

                return $request->expectsJson() ? response()->json(['message' => $message], 409) : response($message, 409);
            }
            if ($request->is('admin/finance*', 'financial-receipts*', 'financial-accounts*')) {
                return $request->expectsJson()
                    ? response()->json(['message' => 'Não foi possível concluir a operação financeira. Atualize a página e confira o histórico antes de tentar novamente.'], 409)
                    : response('Não foi possível concluir a operação financeira. Atualize a página e confira o histórico antes de tentar novamente.', 409);
            }

            return null;
        });
        $exceptions->report(function (QueryException $exception) {
            if (request()->is('admin/reports*')) {
                Log::error('Report query failed.', ['exception_type' => $exception::class]);

                return false;
            }
            if (request()->is('admin/team*')) {
                Log::error('Team database operation failed.', ['exception_type' => $exception::class]);

                return false;
            }
            if (request()->is('admin/finance*', 'financial-receipts*', 'financial-accounts*')) {
                Log::error('Financial database operation failed.', ['exception_type' => $exception::class]);

                return false;
            }

            return null;
        });
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if ($request->expectsJson()
                && $request->is('admin/service-orders*', 'portal/service-orders*', 'service-order-photos*', 'admin/stock*', 'admin/finance*', 'financial-receipts*', 'financial-accounts*', 'admin/team*', 'admin/reports*')
                && in_array($exception->getStatusCode(), [403, 404], true)) {
                return response()->json(['message' => $exception->getStatusCode() === 403 ? 'Acesso não autorizado.' : 'Recurso não encontrado.'], $exception->getStatusCode());
            }

            return null;
        });
        $exceptions->dontFlash(['token', 'password', 'password_confirmation']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
