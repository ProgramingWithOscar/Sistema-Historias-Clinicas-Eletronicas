<?php

namespace App\Providers;

use App\Support\Alerts\CareCoordinationMediator;
use App\Support\Alerts\Contracts\ClinicalAlertMediator;
use App\Support\Audit\AuditLogger;
use App\Support\Iot\Observers\CriticalReadingAlertObserver;
use App\Support\Iot\Observers\ReadingAuditObserver;
use App\Support\Iot\Observers\ReadingFeed;
use App\Support\Iot\Observers\VitalTrendObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // El contenedor de Laravel NO crea el logger: lo delega al Singleton.
        // Así, tanto `AuditLogger::getInstance()` como la inyección por
        // type-hint devuelven el mismo objeto. Ojo con la diferencia:
        // `$this->app->singleton()` garantiza una instancia por *contenedor*,
        // mientras que el Singleton GoF la garantiza por *proceso*.
        $this->app->singleton(AuditLogger::class, fn () => AuditLogger::getInstance());

        // Un mediador por petición: sus colegas trabajan sobre la misma atención
        // y no tiene sentido que compartan estado entre peticiones distintas.
        $this->app->scoped(CareCoordinationMediator::class);
        $this->app->alias(CareCoordinationMediator::class, ClinicalAlertMediator::class);

        // OBSERVER: el canal de lecturas y sus suscriptores se arman aquí, en un
        // solo sitio. Añadir un interesado nuevo es añadir una línea; ni la
        // fábrica ni el controlador se enteran.
        $this->app->scoped(ReadingFeed::class, function ($app) {
            $feed = new ReadingFeed;
            $feed->attach(new ReadingAuditObserver);
            $feed->attach(new CriticalReadingAlertObserver($app->make(CareCoordinationMediator::class)));
            $feed->attach(new VitalTrendObserver);

            return $feed;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
