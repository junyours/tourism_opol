<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // TEMPORARY: log queries slower than 500 ms. Remove after debugging.
        DB::listen(function ($q) {
            if ($q->time > 500) {
                Log::warning("SLOW {$q->time}ms: {$q->sql}");
            }
        });
    }
}