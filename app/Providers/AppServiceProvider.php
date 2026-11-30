<?php

namespace App\Providers;

use App\Modules\Notificaciones\Services\PushNotificadorService;
use App\Modules\Shared\Contracts\PushNotificadorInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PushNotificadorInterface::class, PushNotificadorService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
