<?php

namespace Negahi\CardToCard;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Adds the gateway "card-to-card" to laravel-pardakht. It loads no route, view,
 * or migration: the application adds the routes with the facade, and copies the
 * rest with vendor:publish.
 */
final class CardToCardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/card-to-card.php', 'card-to-card');

        $this->app->singleton(SettingsResolver::class);
        $this->app->scoped(CardToCard::class, static fn (Application $app): CardToCard => new CardToCard(
            $app->make('events'),
            $app->make(SettingsResolver::class),
            $app->make(Cards::class),
            $app->make(Phones::class),
            $app->make(IPhones::class),
        ));
    }

    public function boot(): void
    {
        // After register(), when laravel-pardakht has merged its own gateways.
        $config = $this->app->make('config');
        Settings::from([], $config->get('card-to-card')); // finds what is wrong in it before a customer does
        if ($config->get('pardakht.gateways.card-to-card') === null) {
            $config->set('pardakht.gateways.card-to-card', ['driver' => Gateway::class, 'enabled' => true]);
        }

        RateLimiter::for('card-to-card-pair', static fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));

        if ($this->app->runningInConsole()) {
            $this->commands([PairCommand::class, PhonesCommand::class, PublishCommand::class]);
            $this->publishes([dirname(__DIR__).'/config/card-to-card.php' => $this->app->configPath('card-to-card.php')], 'card-to-card-config');
            // With their own names, so that a database that already ran one doesn't run it again.
            $this->publishes([dirname(__DIR__).'/database/migrations' => $this->app->databasePath('migrations')], 'card-to-card-migrations');
            $this->publishes($this->samples(), 'card-to-card-views');
        }
    }

    /** @return array<string, string> the sample pages, which are the same files in Go and Rust */
    private function samples(): array
    {
        $from = dirname(__DIR__, 2).'/resources/samples';
        $files = ["$from/public" => $this->app->publicPath('vendor/card-to-card')];
        foreach (glob("$from/views/*.html") ?: [] as $view) {
            $files[$view] = $this->app->resourcePath('views/vendor/card-to-card/'.basename($view, '.html').'.blade.php');
        }

        return $files;
    }
}
