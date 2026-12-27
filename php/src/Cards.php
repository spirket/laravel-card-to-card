<?php

namespace Negahi\CardToCard;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use stdClass;

/**
 * The cards in the database.
 *
 * @internal use the facade CardToCard
 */
final class Cards
{
    private const CACHE = 'card-to-card.cards';

    /** For how many seconds the cards are cached. It is short for a server whose cache another one can't clear. */
    private const CACHE_LIFE = 60;

    public function __construct(private readonly Connection $db) {}

    /** @return list<Card> */
    public function all(): array
    {
        $cards = [];
        foreach ($this->rows() as $row) {
            if (! $row['removed']) {
                $cards[] = self::card($row);
            }
        }

        return $cards;
    }

    /** @return list<string> the ids of all cards, also of the removed ones, whose deposits may still come */
    public function known(): array
    {
        return array_column($this->rows(), 'id');
    }

    /** @throws WrongCard */
    public function add(string $number, string $holder, string $bank, string $account, string $sheba): Card
    {
        $card = (new Card('', $number, $holder, $bank, $account, $sheba))->cleaned();
        $card->check();
        $details = self::details($card) + ['removed_at' => null, 'updated_at' => now()];
        $table = $this->db->table('card_to_card_cards');
        // The same id again, because the phone may still have the SMS that was chosen for it.
        if ((clone $table)->where('number', $card->number)->whereNotNull('removed_at')->update($details) === 0
            && (clone $table)->insertOrIgnore($details + ['number' => $card->number, 'created_at' => now()]) === 0) {
            throw new WrongCard('number', 'another card has this number', true);
        }
        $this->changed();

        return self::card(self::row($table->where('number', $card->number)->sole()));
    }

    /** @throws WrongCard */
    public function change(string $id, string $holder, string $bank, string $account, string $sheba): bool
    {
        $number = $this->db->table('card_to_card_cards')->where('id', self::key($id))->whereNull('removed_at')->value('number');
        if ($number === null) {
            return false;
        }
        $card = (new Card($id, $number, $holder, $bank, $account, $sheba))->cleaned();
        $card->check();
        $this->db->table('card_to_card_cards')->where('id', self::key($id))->update(self::details($card) + ['updated_at' => now()]);
        $this->changed();

        return true;
    }

    public function remove(string $id): bool
    {
        $done = $this->db->table('card_to_card_cards')->where('id', self::key($id))->whereNull('removed_at')
            ->update(['removed_at' => now()->getTimestamp(), 'updated_at' => now()]) === 1;
        $this->changed();

        return $done;
    }

    /** @return list<array{id: string, number: string, holder: string, bank: string, account: string, sheba: string, removed: bool}> */
    private function rows(): array
    {
        return Cache::remember(self::CACHE, self::CACHE_LIFE, fn (): array => array_values(
            $this->db->table('card_to_card_cards')->orderBy('id')->get()->map(self::row(...))->all(),
        ));
    }

    /** Clears the cache, and again after the commit, because another request may have filled it with the old cards. */
    private function changed(): void
    {
        Cache::forget(self::CACHE);
        $this->db->afterCommit(static fn (): bool => Cache::forget(self::CACHE));
    }

    /** @return array{id: string, number: string, holder: string, bank: string, account: string, sheba: string, removed: bool} */
    private static function row(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'number' => $row->number,
            'holder' => $row->holder,
            'bank' => $row->bank,
            'account' => $row->account,
            'sheba' => $row->sheba,
            'removed' => $row->removed_at !== null,
        ];
    }

    /** @param  array{id: string, number: string, holder: string, bank: string, account: string, sheba: string, removed: bool}  $row */
    private static function card(array $row): Card
    {
        return new Card($row['id'], $row['number'], $row['holder'], $row['bank'], $row['account'], $row['sheba']);
    }

    private static function key(string $id): ?int
    {
        return preg_match('/^[1-9]\d{0,17}$/D', $id) === 1 ? (int) $id : null;
    }

    /** @return array<string, string> */
    private static function details(Card $card): array
    {
        return ['holder' => $card->holder, 'bank' => $card->bank, 'account' => $card->account, 'sheba' => $card->sheba];
    }
}
