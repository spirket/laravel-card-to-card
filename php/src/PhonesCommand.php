<?php

namespace Negahi\CardToCard;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Lists the connected phones, or cuts one off. */
final class PhonesCommand extends Command
{
    protected $signature = 'card-to-card:phones {--revoke= : The id of a phone to cut off}';

    protected $description = 'List the phones that tell this site about deposits';

    public function handle(CardToCard $cardToCard): int
    {
        $id = $this->option('revoke');
        if ($id !== null) {
            if (! $cardToCard->revoke((int) $id)) {
                $this->error('No connected phone has this id.');

                return self::FAILURE;
            }
            $this->info('The phone is cut off.');

            return self::SUCCESS;
        }
        $this->table(['Id', 'Name', 'Cards', 'Last seen'], array_map(static fn (Phone $phone): array => [
            $phone->id,
            $phone->name,
            implode(', ', $phone->cards),
            Carbon::createFromTimestamp($phone->lastSeenAt)->diffForHumans(),
        ], $cardToCard->phones()));

        return self::SUCCESS;
    }
}
