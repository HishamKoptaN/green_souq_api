<?php

use App\Features\Firebase\Domain\Exceptions\FirebaseCredentialsMissing;
use Illuminate\Auth\AuthenticationException;
use App\Http\Middleware\AllowPrivateNetwork;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // المسارات الحالية للتوافق مع الإصدارات المثبّتة من التطبيق.
            Route::prefix('api/auth')
                ->name('auth.')
                ->group(base_path('routes/auth.php'));
            Route::prefix('api/user')
                ->name('user.')
                ->group(base_path('routes/user.php'));
            Route::prefix('api/admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // الإصدار الأول من الواجهة: /api/v1/*
            Route::prefix('api/v1/auth')
                ->name('v1.auth.')
                ->group(base_path('routes/auth.php'));
            Route::prefix('api/v1/user')
                ->name('v1.user.')
                ->group(base_path('routes/user.php'));
            Route::prefix('api/v1/admin')
                ->name('v1.admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AllowPrivateNetwork::class);
        $middleware->alias(['admin' => \App\Http\Middleware\EnsureAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return failureRes(
                    'غير مصرح بالدخول',
                    401,
                    null,
                    'UNAUTHENTICATED',
                );
            }
        });

        $exceptions->render(function (FirebaseCredentialsMissing $e, Request $request) {
            return failureRes(
                'خدمة الدخول غير مهيأة حالياً، الرجاء المحاولة لاحقاً',
                503,
                null,
                'FIREBASE_CONFIG_MISSING'
            );
        });
    })->create();
