<?php

namespace App\Providers;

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
        // Seluruh otorisasi berbasis permission matrix config/eoip.php
        \Illuminate\Support\Facades\Gate::before(fn (\App\Models\User $user, string $ability) => $user->is_active && $user->hasPermission($ability) ? true : null);
        \Illuminate\Support\Carbon::setLocale('id');
    }
}
