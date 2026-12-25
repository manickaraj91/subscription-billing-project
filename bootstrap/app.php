<?php

use App\Exceptions\BusinessException;
use App\Http\Middleware\AuthenticateMerchantApiKey;
use App\Http\Middleware\BindUserTenant;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'merchant.api' => AuthenticateMerchantApiKey::class,
            'role' => EnsureRole::class,
            'tenant.user' => BindUserTenant::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (BusinessException $e, Request $request) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        });
    })
    ->create();
