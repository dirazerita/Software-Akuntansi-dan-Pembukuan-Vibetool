<?php

use App\Akuntansi\GalatAkuntansi;
use App\Http\Middleware\BukaPerusahaan;
use App\Http\Middleware\CekIzin;
use App\Http\Middleware\KepalaAman;
use App\Http\Middleware\KunciApi;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['usaha' => BukaPerusahaan::class, 'izin' => CekIzin::class, 'kunci' => KunciApi::class]);
        $middleware->append(KepalaAman::class);
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/');
        if ($p = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $p === '*' ? '*' : explode(',', $p));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontReport([GalatAkuntansi::class]);
        $exceptions->render(fn (GalatAkuntansi $e, Request $r) => $r->expectsJson() || $r->is('api/*')
            ? response()->json(['pesan' => $e->getMessage()], 422)
            : back()->withInput($r->except('password'))->with('galat', $e->getMessage()));
        $exceptions->render(fn (NotFoundHttpException $e, Request $r) => $e->getPrevious() instanceof ModelNotFoundException && ($r->expectsJson() || $r->is('api/*'))
            ? response()->json(['pesan' => 'Data tidak ditemukan.'], 404) : null);
    })->create();
