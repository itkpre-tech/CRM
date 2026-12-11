<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Configuration\Exceptions;
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health:'/up')
 ->withMiddleware(function (Middleware $middleware): void {
   $middleware->redirectGuestsTo(fn() => route('login'));
   $middleware->alias(['crm.access'=>\App\Http\Middleware\CrmAccess::class]);
 })
 ->withExceptions(function (Exceptions $exceptions): void {
   $exceptions->dontFlash(['passport_no','account_number']);
   $exceptions->report(function (\Throwable $e): void { \App\Services\RemsErrorRecorder::capture($e); });
 })->create();
