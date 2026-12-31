<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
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
        // Phase 0: The admin and patient panels use Bootstrap 5 RTL, so pagination
        // links rendered by Blade (->links()) must use the Bootstrap 5 views.
        Paginator::useBootstrapFive();

        // Register dot-named Blade components (<x-admin.kpi-card>, <x-admin.status-badge>,
        // <x-patient.status-badge>, <x-patient.prep-card>) directly to their view files.
        // Note: anonymousComponentPath() resolves with "::" (<x-admin::...>), not ".".
        // Verified fix ALL FOUR lines are required — without the
        // two patient.* lines every patient page fails to render.
        Blade::component('admin.components.kpi-card', 'admin.kpi-card');
        Blade::component('admin.components.status-badge', 'admin.status-badge');
        Blade::component('patient.components.status-badge', 'patient.status-badge');
        Blade::component('patient.components.prep-card', 'patient.prep-card');
    }
}
