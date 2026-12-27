<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;
use LogicException;
use Negahi\CardToCard\CardToCardServiceProvider;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\Pardakht\PardakhtServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;
use PHPUnit\Framework\Attributes\DataProvider;

/** An application that has only installed the package. */
final class SetupTest extends Testbench
{
    /** @return list<class-string> */
    protected function getPackageProviders($app): array
    {
        return [CardToCardServiceProvider::class, PardakhtServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
    }

    public function test_nothing_is_loaded_by_itself(): void
    {
        self::assertSame([], array_filter(app('migrator')->paths(), static fn (string $path): bool => str_contains($path, 'card')));
        self::assertSame([], array_filter(Route::getRoutes()->getRoutes(), static fn (\Illuminate\Routing\Route $route): bool => str_contains($route->uri(), 'card')));
        self::assertArrayNotHasKey('card-to-card', View::getFinder()->getHints());
        Artisan::call('migrate');
        self::assertFalse(Schema::hasTable('card_to_card_payments'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('phoneRoutes()');
        CardToCard::pair();
    }

    public function test_the_files_are_published_by_their_tags(): void
    {
        $made = [database_path('migrations/2026_12_27_000000_create_card_to_card_tables.php'), resource_path('views/vendor/card-to-card/pay.blade.php'), public_path('vendor/card-to-card/pay.js'), config_path('card-to-card.php')];
        try {
            foreach (['migrations' => [0], 'views' => [1, 2], 'config' => [3]] as $what => $files) {
                $this->artisan('card-to-card:publish', ['what' => $what])->assertSuccessful();
                foreach ($files as $file) {
                    self::assertFileExists($made[$file]);
                }
            }
            $this->artisan('card-to-card:publish', ['what' => 'other'])->assertFailed();
            foreach (['pay', 'cards', 'phones', 'deposits'] as $page) {
                self::assertStringContainsString('</html>', view("vendor.card-to-card.$page")->render());
            }
        } finally {
            File::delete([$made[3], ...glob(database_path('migrations/*card_to_card*')) ?: []]);
            File::deleteDirectory(resource_path('views/vendor/card-to-card'));
            File::deleteDirectory(public_path('vendor/card-to-card'));
        }
    }

    public function test_the_tables_have_the_names_and_the_connection_of_the_config(): void
    {
        config([
            'database.connections.money' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'card-to-card.connection' => 'money',
            'card-to-card.tables' => ['payments' => 'shop_payments', 'deposits' => 'shop_deposits', 'cards' => 'shop_cards', 'devices' => 'shop_phones', 'amounts' => 'shop_amounts', 'options' => 'shop_options'],
        ]);
        $files = glob(dirname(__DIR__).'/database/migrations/*.php') ?: [];
        foreach ($files as $file) {
            (require $file)->up();
        }
        foreach (config('card-to-card.tables') as $table) {
            self::assertTrue(Schema::connection('money')->hasTable($table));
        }
        self::assertFalse(Schema::connection('money')->hasTable('card_to_card_payments'));

        CardToCard::addCard('6037991234567893', 'سارا احمدی');
        self::assertCount(1, CardToCard::cards());
        self::assertSame([[], []], [CardToCard::deposits(), CardToCard::phones()]);
        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        self::assertFalse(Schema::connection('money')->hasTable('shop_payments'));
    }

    public function test_the_application_is_asked_for_the_settings_each_time(): void
    {
        $service = CardToCard::getFacadeRoot(); // one that lives on, as in a queue worker
        $asked = 0;
        $minutes = 5;
        CardToCard::settingsUsing(static function () use (&$asked, &$minutes): array {
            $asked++;

            return ['minutes' => $minutes, 'shop' => 'فروشگاه', 'pay_url' => 'https://shop.test/pay/{token}'];
        });
        self::assertSame([300, 900, 'فروشگاه'], [$service->settings()->payFor, $service->settings()->reserveFor, $service->settings()->shop]);
        $minutes = 7;
        self::assertSame(420, $service->settings()->payFor);
        self::assertSame(4, $asked);

        CardToCard::settingsUsing(static fn (): ?array => null);
        self::assertSame([600, 'Laravel', ''], [$service->settings()->payFor, $service->settings()->shop, $service->settings()->payUrl]);
    }

    public function test_a_setting_that_the_shop_left_empty_is_the_configs(): void
    {
        config(['card-to-card.minutes' => 12, 'card-to-card.logo' => 'https://shop.test/logo.png']);
        CardToCard::settingsUsing(static fn (): array => ['minutes' => null, 'logo' => '', 'review_above' => 0, 'check_balance' => false]);
        $settings = CardToCard::settings();
        self::assertSame([720, 'https://shop.test/logo.png', null, false], [$settings->payFor, $settings->logo, $settings->reviewAbove, $settings->checkBalance]);
    }

    /** @param  array<string, mixed>  $settings */
    #[DataProvider('wrongSettings')]
    public function test_wrong_settings_are_refused(array $settings, string $said): void
    {
        CardToCard::settingsUsing(static fn (): array => $settings);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($said);
        CardToCard::settings();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function wrongSettings(): iterable
    {
        yield 'a name that is not there' => [['minute' => 5], 'minute'];
        yield 'less time for the amount' => [['minutes' => 20], 'reserve_minutes'];
        yield 'nobody confirms' => [['confirm' => 'app'], 'confirm must be'];
        yield 'a page without the token' => [['pay_url' => 'https://shop.test/pay'], '{token}'];
        yield 'no extra' => [['max_extra' => 0], 'max_extra'];
    }
}
