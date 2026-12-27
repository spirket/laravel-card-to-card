<?php

namespace Negahi\CardToCard;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use stdClass;

/** Lists the connected phones, or cuts one off. */
final class PhonesCommand extends Command
{
    protected $signature = 'card-to-card:phones {--revoke= : The id of a phone to cut off}';

    protected $description = 'List the phones that tell this site about deposits';

    public function handle(Phones $phones): int
    {
        $id = $this->option('revoke');
        if ($id !== null) {
            if (! $phones->revoke((int) $id)) {
                $this->error('No connected phone has this id.');

                return self::FAILURE;
            }
            $this->info('The phone is cut off.');

            return self::SUCCESS;
        }
        $this->table(['Id', 'Name', 'Cards', 'Last seen'], $phones->all()->map(static fn (stdClass $phone): array => [
            $phone->id,
            $phone->name,
            implode(', ', (array) json_decode($phone->cards, true)),
            Carbon::createFromTimestamp((int) $phone->last_seen_at)->diffForHumans(),
        ])->all());

        return self::SUCCESS;
    }
}
