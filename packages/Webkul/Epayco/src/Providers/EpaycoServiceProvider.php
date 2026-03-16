<?php

namespace Webkul\Epayco\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Routing\Router;

class EpaycoServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $this->registerConfig();
        $this->registerRoutes();
        $this->registerViews();

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Webkul\Epayco\Console\Commands\SyncPendingOrders::class,
            ]);
        }
    }

    public function register()
    {
        $this->registerConfig();

        $this->app->singleton(\Webkul\Epayco\Services\EpaycoService::class, function ($app) {
            return new \Webkul\Epayco\Services\EpaycoService();
        });
    }
    
    /**
     * Registra los archivos de configuración del método de pago.
     */
    protected function registerConfig()
    {
        $this->mergeConfigFrom(
            dirname(__DIR__) . '/Config/paymentmethods.php', 'payment_methods'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__) . '/Config/system.php', 'core'
        );
    }

    /**
     * Registra las rutas del método de pago.
     */
    protected function registerRoutes()
    {
        $router = $this->app->make(Router::class);

        $router->group(['middleware' => ['web']], function ($router) {
            require dirname(__DIR__) . '/Routes/web.php';
        });
    }

    /**
     * Registra las vistas del paquete ePayco.
     */
    protected function registerViews()
    {
        $this->loadViewsFrom(dirname(__DIR__) . '/Resources/views', 'epayco');
    }
}