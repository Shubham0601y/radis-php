<?php

declare(strict_types=1);

namespace Radis;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class RadisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/radis.php', 'radis');

        $this->app->singleton(Radis::class, function ($app): Radis {
            $clientKey = $app['config']->get('radis.client_key');

            if (!is_string($clientKey) || trim($clientKey) === '') {
                throw new InvalidArgumentException(
                    'RADIS_CLIENT_KEY is missing. Add it to your Laravel .env file.'
                );
            }

            return new Radis(
                $clientKey,
                (float) $app['config']->get('radis.timeout', Config::DEFAULT_TIMEOUT),
                (array) $app['config']->get('radis.headers', [])
            );
        });

        $this->app->alias(Radis::class, 'radis');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/radis.php' => config_path('radis.php'),
        ], 'radis-config');
    }
}