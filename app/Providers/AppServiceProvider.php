<?php

namespace App\Providers;

use App\Support\Branding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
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
        // Nama aplikasi mengikuti bendera merek (APP_NAME=toktok menjadi "Toktok Attendance"; lihat config/branding.php).
        config(['app.name' => Branding::name()]);

        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }

        Model::preventSilentlyDiscardingAttributes($this->app->isLocal());
        Paginator::defaultView('vendor.pagination.ka');

        $this->loadMigrationsFrom(database_path('migrations/0.0.1'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.2'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.3'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.4'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.5'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.6'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.7'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.8'));
        $this->loadMigrationsFrom(database_path('migrations/0.0.9'));
    }
}
