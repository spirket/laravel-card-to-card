<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Cards;
use Negahi\CardToCard\CardToCard;
use Negahi\CardToCard\WrongCard;
use PHPUnit\Framework\Attributes\DataProvider;

final class CardsTest extends TestCase
{
    private const NUMBER = '5022291234567897';

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->group(static fn () => Cards::routes('admin/cards'));
    }

    private function cards(): Cards
    {
        $this->app->forgetScopedInstances();

        return $this->app->make(Cards::class);
    }

    public function test_customers_see_a_card_of_the_manager_when_a_phone_has_its_sms(): void
    {
        config(['card-to-card.cards' => []]);
        $id = $this->cards()->add('۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷', ' سارا احمدی ', 'پاسارگاد')->id;
        $phone = $this->phone([]);
        self::assertFalse($this->app->make(CardToCard::class)->ready());
        $this->ask($phone, 'sync', ['cards' => [$id]])->assertJsonPath('cards.0.id', $id)->assertJsonPath('cards.0.number', '5022 **** **** 7897');

        $payment = $this->start();
        $this->get($payment->redirectUrl)->assertSee('data-copy="'.self::NUMBER.'"', false);
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $id]));
    }

    public function test_a_removed_card_stops_no_other_card_and_loses_no_deposit(): void
    {
        $id = $this->cards()->add(self::NUMBER, 'سارا')->id;
        $phone = $this->phone(['main', $id]);
        $payment = $this->start();
        self::assertTrue($this->cards()->remove($id));
        self::assertFalse($this->cards()->remove($id));

        $this->ask($phone, 'sync', ['cards' => ['main', $id, 'gone']])->assertOk()->assertJsonCount(2, 'cards');
        self::assertSame('["main"]', self::row($this->start())['cards']);
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $id]));

        // The phone still has its SMS, so it is back at once.
        self::assertSame($id, $this->cards()->add(self::NUMBER, 'مریم')->id);
        self::assertSame(['main', $id], json_decode(self::row($this->start())['cards']));
    }

    public function test_a_card_is_added_once(): void
    {
        $this->cards()->add(self::NUMBER, 'سارا');
        foreach ([self::NUMBER, '6037991234567893'] as $number) {
            try {
                $this->cards()->add($number, 'سارا');
                self::fail();
            } catch (WrongCard $wrong) {
                self::assertTrue($wrong->taken);
            }
        }
        config(['card-to-card.cards.third' => ['number' => self::NUMBER, 'holder' => 'سارا']]);
        self::assertSame(['main', 'second', 'third'], array_map(static fn (Card $card): string => $card->id, $this->cards()->all()));
    }

    public function test_the_page_is_for_people_who_signed_in(): void
    {
        $this->getJson('admin/cards')->assertForbidden();
        $this->postJson('admin/cards', ['number' => self::NUMBER, 'holder' => 'سارا'])->assertForbidden();
        $this->putJson('admin/cards/panel-1')->assertForbidden();
        $this->deleteJson('admin/cards/panel-1')->assertForbidden();
    }

    public function test_the_manager_adds_changes_and_removes_a_card(): void
    {
        $this->actingAs(new User);
        $id = $this->postJson('admin/cards', ['number' => self::NUMBER, 'holder' => 'سارا </script>', 'sheba' => '110620000000123456789012'])
            ->assertCreated()->assertJson(['sheba' => 'IR110620000000123456789012', 'changeable' => true, 'phone' => 'none'])->json('id');
        $this->get('admin/cards')->assertOk()->assertSee('۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷')->assertSee('از تنظیمات سایت')
            ->assertDontSee('سارا </script>', false)->assertHeader('X-Frame-Options', 'DENY');

        $this->phone(['main', $id]);
        $this->putJson("admin/cards/$id", ['number' => '6037991234567893', 'holder' => 'مریم', 'bank' => null])->assertExactJson(['done' => true]);
        $this->getJson('admin/cards')->assertJsonPath('cards.2.holder', 'مریم')->assertJsonPath('cards.2.number', self::NUMBER)
            ->assertJsonPath('cards.2.sheba', '')->assertJsonPath('cards.2.phone', 'online')->assertJsonPath('cards.0.changeable', false)
            ->assertJsonPath('cards.1.phone', 'none');
        $this->travel(61)->minutes();
        $this->getJson('admin/cards')->assertJsonPath('cards.2.phone', 'away');

        $this->deleteJson("admin/cards/$id")->assertExactJson(['done' => true]);
        foreach ([$id, 'main', 'panel-x'] as $other) {
            $this->deleteJson("admin/cards/$other")->assertExactJson(['done' => false]);
            $this->putJson("admin/cards/$other", ['holder' => 'x'])->assertExactJson(['done' => false]);
        }
        $this->getJson('admin/cards')->assertJsonCount(2, 'cards');
    }

    /** @param  array<string, string>  $with */
    #[DataProvider('wrongCards')]
    public function test_the_page_says_which_field_is_wrong(array $with, string $field, bool $taken = false): void
    {
        $this->actingAs(new User);
        $this->postJson('admin/cards', $with + ['number' => self::NUMBER, 'holder' => 'سارا'])->assertStatus(422)->assertExactJson(['field' => $field, 'taken' => $taken]);
        self::assertCount(2, $this->cards()->all());
    }

    /** @return list<array{0: array<string, string>, 1: string, 2?: bool}> */
    public static function wrongCards(): array
    {
        return [
            [['number' => '5022291234567890'], 'number'],
            [['number' => ''], 'number'],
            [['number' => '6037-9912-3456-7893'], 'number', true],
            [['holder' => ' '], 'holder'],
            [['bank' => str_repeat('ب', 51)], 'bank'],
            [['account' => '12-a'], 'account'],
            [['sheba' => 'IR120620000000123456789012'], 'sheba'],
        ];
    }
}
