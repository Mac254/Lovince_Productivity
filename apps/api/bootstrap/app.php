<?php

use App\Modules\Access\Http\Middleware\BindSessionToAddress;
use App\Modules\Access\Http\Middleware\RecordUsage;
use App\Modules\Access\Http\Middleware\RejectCrossSiteWrites;
use App\Modules\Auth\Http\Middleware\EnsureAccountMayContinue;
use App\Modules\Auth\Http\Middleware\RenewRememberedLogin;
use App\Shared\Http\Middleware\LogApiRequests;
use App\Shared\Http\Middleware\ScopeRowsToOwner;
use App\Shared\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->appendToGroup('api', [LogApiRequests::class, 'throttle:per-ip', RejectCrossSiteWrites::class, RenewRememberedLogin::class, BindSessionToAddress::class, EnsureAccountMayContinue::class, ScopeRowsToOwner::class, RecordUsage::class]);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, BindSessionToAddress::class);
        $middleware->appendToPriorityList(BindSessionToAddress::class, EnsureAccountMayContinue::class);
        $middleware->appendToPriorityList(EnsureAccountMayContinue::class, ScopeRowsToOwner::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->expectsJson() ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (HttpException $error, Request $request) => $request->is('api/*') && $error->getStatusCode() === 404
            && ($error->getPrevious() instanceof ModelNotFoundException || $error->getPrevious() instanceof AuthorizationException)
                ? response()->json(['message' => 'Not found.'], 404)
                : null);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
