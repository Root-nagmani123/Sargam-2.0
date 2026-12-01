<?php

namespace Omr;

use Illuminate\Support\ServiceProvider;

/**
 * Loads the OMR module (Sargam-2.0/omr) into Sargam: its config, routes, views and migrations.
 * Registered in config/app.php; the Omr\ namespace is autoloaded from omr/ (composer.json).
 */
class OmrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/omr.php', 'omr');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'omr');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }
}
