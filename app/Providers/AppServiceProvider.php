<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blade::setEchoFormat('\App\Support\Bahasa::e(%s)');
        if ($p = config('app.proksi')) {
            TrustProxies::at($p === '*' ? '*' : array_map('trim', explode(',', $p)));
        }
    }
}
