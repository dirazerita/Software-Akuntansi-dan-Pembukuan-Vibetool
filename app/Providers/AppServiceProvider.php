<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($p = config('app.proksi')) {
            TrustProxies::at($p === '*' ? '*' : array_map('trim', explode(',', $p)));
        }
    }
}
