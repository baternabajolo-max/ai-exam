<?php

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureStudentPasswordChange;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$configCache = dirname(__DIR__).'/bootstrap/cache/config.php';
if (PHP_SAPI !== 'cli' && is_file($configCache)) {
    $cachedConfig = @include $configCache;
    if (is_array($cachedConfig)
        && (($cachedConfig['session']['driver'] ?? null) === 'database'
            || ($cachedConfig['cache']['default'] ?? null) === 'database'
            || ($cachedConfig['queue']['default'] ?? null) === 'database')) {
        @unlink($configCache);
    }
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => CheckRole::class,
            'student.password-change' => EnsureStudentPasswordChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
