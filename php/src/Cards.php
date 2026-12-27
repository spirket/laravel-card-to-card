<?php

namespace Negahi\CardToCard;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Http\CardsController;
use stdClass;

/** The cards that customers pay to: those of the config, and then those that the manager added. */
final class Cards
{
    /** What the ids of the manager's cards start with. */
    private const OURS = 'panel-';

    public function __construct(private readonly ConnectionInterface $db, private readonly Settings $settings) {}

    /**
     * Adds the page where a manager adds cards and removes them, for example
     * in routes/web.php:
     *
     *     Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Cards::routes('admin/cards'));
     *
     * Everyone who can open it decides where the customers' money goes, so
     * "auth" alone isn't enough on a site whose customers sign in.
     */
    public static function routes(string $path): void
    {
        Route::prefix($path)->name('card-to-card.cards.')->group(static function (): void {
            Route::get('/', [CardsController::class, 'index'])->name('index');
            Route::post('/', [CardsController::class, 'store'])->name('store');
            Route::put('{card}', [CardsController::class, 'update'])->name('update');
            Route::delete('{card}', [CardsController::class, 'destroy'])->name('destroy');
        });
    }

    /** @return list<Card> */
    public function all(): array
    {
        $cards = array_values($this->settings->cards);
        $numbers = array_map(static fn (Card $card): string => $card->number, $cards);
        foreach ($this->db->table('card_to_card_cards')->whereNull('removed_at')->orderBy('id')->get() as $row) {
            if (! in_array($row->number, $numbers, true)) {
                $cards[] = self::card($row);
            }
        }

        return $cards;
    }

    /** Whether the manager added the card, and so can change and remove it. */
    public static function changeable(Card $card): bool
    {
        return self::row($card->id) !== null;
    }

    /**
     * Adds a card, or brings back one that was removed. Customers see it when
     * the bank's SMS of the card is chosen in the app.
     *
     * @throws WrongCard
     */
    public function add(string $number, string $holder, string $bank = '', string $account = '', string $sheba = ''): Card
    {
        $card = (new Card('', $number, $holder, $bank, $account, $sheba))->cleaned();
        $card->check();
        $taken = new WrongCard('number', 'another card has this number', true);
        foreach ($this->settings->cards as $other) {
            if ($other->number === $card->number) {
                throw $taken;
            }
        }
        $details = self::details($card) + ['removed_at' => null, 'updated_at' => now()];
        $table = $this->db->table('card_to_card_cards');
        // The same id again, because the phone may still have the SMS that was chosen for it.
        if ((clone $table)->where('number', $card->number)->whereNotNull('removed_at')->update($details) === 0
            && (clone $table)->insertOrIgnore($details + ['number' => $card->number, 'created_at' => now()]) === 0) {
            throw $taken;
        }

        return self::card($table->where('number', $card->number)->sole());
    }

    /**
     * Changes what is written of a card. Its number stays, because the phone
     * knows the card by it: for another number, add another card.
     *
     * @return bool false when the manager has no such card
     *
     * @throws WrongCard
     */
    public function change(string $id, string $holder, string $bank = '', string $account = '', string $sheba = ''): bool
    {
        $row = $this->db->table('card_to_card_cards')->where('id', self::row($id))->whereNull('removed_at')->first();
        if ($row === null) {
            return false;
        }
        $card = (new Card($id, $row->number, $holder, $bank, $account, $sheba))->cleaned();
        $card->check();
        $this->db->table('card_to_card_cards')->where('id', $row->id)->update(self::details($card) + ['updated_at' => now()]);

        return true;
    }

    /** Takes a card away from new payments. A deposit to it still confirms the payment that it was shown for. */
    public function remove(string $id): bool
    {
        return $this->db->table('card_to_card_cards')->where('id', self::row($id))->whereNull('removed_at')
            ->update(['removed_at' => now()->getTimestamp(), 'updated_at' => now()]) === 1;
    }

    /**
     * @internal
     *
     * @return list<string> the ids of all cards, also of the removed ones, whose deposits may still come
     */
    public function known(): array
    {
        return [
            ...array_map(strval(...), array_keys($this->settings->cards)),
            ...$this->db->table('card_to_card_cards')->orderBy('id')->pluck('id')->map(static fn (mixed $id): string => self::OURS.$id)->values()->all(),
        ];
    }

    private static function card(stdClass $row): Card
    {
        return new Card(self::OURS.$row->id, $row->number, $row->holder, $row->bank, $row->account, $row->sheba);
    }

    private static function row(string $id): ?int
    {
        return preg_match('/^'.self::OURS.'([1-9]\d{0,17})$/D', $id, $found) === 1 ? (int) $found[1] : null;
    }

    /** @return array<string, string> */
    private static function details(Card $card): array
    {
        return ['holder' => $card->holder, 'bank' => $card->bank, 'account' => $card->account, 'sheba' => $card->sheba];
    }
}
