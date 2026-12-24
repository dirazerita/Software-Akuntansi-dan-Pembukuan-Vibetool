<?php

use App\Akuntansi\GalatAkuntansi;
use App\Http\Middleware\BukaPerusahaan;
use App\Http\Middleware\CekIzin;
use App\Http\Middleware\KepalaAman;
use App\Http\Middleware\KunciApi;
use App\Http\Middleware\PilihBahasa;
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
        $middleware->web(append: [PilihBahasa::class]);
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Isian rahasia tidak pernah disimpan di sesi saat formulir ditolak.
        $rahasia = ['password', 'password_confirmation', 'current_password', 'passphrase', 'sandi', 'token', 'kunci', 'rahasia', 'rahasia_kabar', 'client_secret', 'kunci_pribadi', 'partner_key', 'app_secret', 'server_key', 'secret_key', 'token_webhook'];
        $exceptions->dontFlash($rahasia);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontReport([GalatAkuntansi::class]);
        $exceptions->render(fn (GalatAkuntansi $e, Request $r) => $r->expectsJson() || $r->is('api/*')
            ? response()->json(['pesan' => $e->getMessage()], 422)
            : back()->withInput($r->except($rahasia))->with('galat', $e->getMessage()));
        $exceptions->render(fn (NotFoundHttpException $e, Request $r) => $e->getPrevious() instanceof ModelNotFoundException && ($r->expectsJson() || $r->is('api/*'))
            ? response()->json(['pesan' => 'Data tidak ditemukan.'], 404) : null);
    })->create();
