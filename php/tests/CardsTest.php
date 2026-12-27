<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\CardToCard\WrongCard;
use PHPUnit\Framework\Attributes\DataProvider;

final class CardsTest extends TestCase
{
    private const NUMBER = '5022291234567897';

    protected function setUp(): void
    {
        parent::setUp();
        Route::prefix('admin')->middleware('web')->group(static fn () => CardToCard::routes());
    }

    public function test_customers_see_a_card_when_a_phone_has_its_sms(): void
    {
        $id = CardToCard::addCard('۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷', ' سارا احمدی ', 'پاسارگاد')->id;
        $phone = $this->phone([]);
        self::assertFalse(CardToCard::ready());
        $this->ask($phone, 'sync', ['cards' => [$id]])->assertJsonPath('cards.2.id', $id)->assertJsonPath('cards.2.number', '5022 **** **** 7897');

        $payment = $this->start();
        $this->get($payment->redirectUrl)->assertSee('data-copy="'.self::NUMBER.'"', false);
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $id]));
    }

    public function test_a_removed_card_stops_no_other_card_and_loses_no_deposit(): void
    {
        $id = CardToCard::addCard(self::NUMBER, 'سارا')->id;
        $phone = $this->phone([$this->main, $id]);
        $payment = $this->start();
        self::assertTrue(CardToCard::removeCard($id));
        self::assertFalse(CardToCard::removeCard($id));

        $this->ask($phone, 'sync', ['cards' => [$this->main, $id, 'gone']])->assertOk()->assertJsonCount(2, 'cards');
        self::assertSame([$this->main], json_decode(self::row($this->start())['cards']));
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $id]));

        // The phone still has its SMS, so it is back at once.
        self::assertSame($id, CardToCard::addCard(self::NUMBER, 'مریم')->id);
        self::assertSame([$this->main, $id], json_decode(self::row($this->start())['cards']));
    }

    public function test_a_card_is_added_once(): void
    {
        try {
            CardToCard::addCard('6037991234567893', 'سارا');
            self::fail();
        } catch (WrongCard $wrong) {
            self::assertTrue($wrong->taken);
        }
        self::assertSame([$this->main, $this->second], self::ids());
    }

    public function test_the_cards_are_cached_until_one_changes(): void
    {
        self::ids();
        DB::enableQueryLog();
        self::ids();
        self::assertSame([], DB::getQueryLog());

        $id = CardToCard::addCard(self::NUMBER, 'سارا')->id;
        self::assertSame([$this->main, $this->second, $id], self::ids());
        CardToCard::changeCard($id, 'مریم');
        self::assertSame('مریم', CardToCard::cards()[2]->holder);
        CardToCard::removeCard($id);
        self::assertSame([$this->main, $this->second], self::ids());
    }

    public function test_the_cache_is_cleared_after_the_commit_too(): void
    {
        DB::transaction(function (): void {
            CardToCard::addCard(self::NUMBER, 'سارا');
            // What another request may do, which can't see the new card yet.
            cache()->put('card-to-card.cards', []);
        });
        self::assertCount(3, self::ids());
    }

    public function test_the_api_is_for_people_who_signed_in(): void
    {
        $this->getJson('admin/cards')->assertForbidden();
        $this->postJson('admin/cards', ['number' => self::NUMBER, 'holder' => 'سارا'])->assertForbidden();
        $this->putJson("admin/cards/$this->main", ['holder' => 'مریم'])->assertForbidden();
        $this->deleteJson("admin/cards/$this->main")->assertForbidden();
        self::assertSame('سارا احمدی', CardToCard::cards()[0]->holder);
        self::assertCount(2, self::ids());
    }

    public function test_the_manager_adds_changes_and_removes_a_card_with_the_api(): void
    {
        $this->actingAs(new User);
        $id = $this->postJson('admin/cards', ['number' => self::NUMBER, 'holder' => 'سارا', 'sheba' => '110620000000123456789012'])
            ->assertCreated()->assertJson(['sheba' => 'IR110620000000123456789012', 'phone' => 'none'])->json('id');

        $this->phone([$this->main, $id]);
        $this->putJson("admin/cards/$id", ['number' => '6037991234567893', 'holder' => 'مریم', 'bank' => null])->assertExactJson(['done' => true]);
        $this->getJson('admin/cards')->assertJsonPath('cards.1.phone', 'none')->assertJsonPath('cards.2', [
            'id' => $id, 'number' => self::NUMBER, 'holder' => 'مریم', 'bank' => '', 'account' => '', 'sheba' => '', 'phone' => 'online',
        ]);
        $this->travel(61)->minutes();
        $this->getJson('admin/cards')->assertJsonPath('cards.2.phone', 'away');

        $this->deleteJson("admin/cards/$id")->assertExactJson(['done' => true]);
        foreach ([$id, 'main', '0', '1x'] as $other) {
            $this->deleteJson("admin/cards/$other")->assertExactJson(['done' => false]);
            $this->putJson("admin/cards/$other", ['holder' => 'x'])->assertExactJson(['done' => false]);
        }
        $this->getJson('admin/cards')->assertJsonCount(2, 'cards');
    }

    /** @param  array<string, string>  $with */
    #[DataProvider('wrongCards')]
    public function test_the_api_says_which_field_is_wrong(array $with, string $field, bool $taken = false): void
    {
        $this->actingAs(new User);
        $this->postJson('admin/cards', $with + ['number' => self::NUMBER, 'holder' => 'سارا'])->assertStatus(422)
            ->assertJson(['field' => $field, 'taken' => $taken])->assertJsonStructure(['message']);
        self::assertCount(2, self::ids());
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

    /** @return list<string> */
    private static function ids(): array
    {
        return array_map(static fn (Card $card): string => $card->id, CardToCard::cards());
    }
}
