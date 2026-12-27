<?php

namespace Negahi\CardToCard;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Adds the gateway "card-to-card" to laravel-pardakht, and the pages that it needs. */
final class CardToCardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/card-to-card.php', 'card-to-card');

        $this->app->scoped(Settings::class, static fn (Application $app): Settings => Settings::fromConfig($app->make('config')->get('card-to-card')));
        $this->app->scoped(CardToCard::class, static fn (Application $app): CardToCard => new CardToCard(
            $app->make('db')->connection(),
            $app->make('events'),
            $app->make(Settings::class),
            $app->make(Cards::class),
        ));
    }

    public function boot(): void
    {
        // After register(), when laravel-pardakht has merged its own gateways.
        $config = $this->app->make('config');
        Settings::fromConfig($config->get('card-to-card')); // finds what is wrong in it before a customer does
        if ($config->get('pardakht.gateways.card-to-card') === null) {
            // Without a card or a phone it isn't eligible for any payment, and the manager can add both later.
            $config->set('pardakht.gateways.card-to-card', ['driver' => Gateway::class, 'enabled' => true]);
        }

        RateLimiter::for('card-to-card-pair', static fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        $this->loadRoutesFrom(dirname(__DIR__).'/routes/card-to-card.php');
        $this->loadViewsFrom(dirname(__DIR__).'/resources/views', 'card-to-card');

        if ($this->app->runningInConsole()) {
            $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
            $this->commands([PairCommand::class, PhonesCommand::class]);
            $this->publishes([dirname(__DIR__).'/config/card-to-card.php' => $this->app->configPath('card-to-card.php')], 'card-to-card-config');
            $this->publishes([dirname(__DIR__).'/resources/views' => $this->app->resourcePath('views/vendor/card-to-card')], 'card-to-card-views');
        }
    }
}
