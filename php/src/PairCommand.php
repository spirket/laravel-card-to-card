<?php

namespace Negahi\CardToCard;

use Illuminate\Console\Command;

/** Prints the code that connects a phone. */
final class PairCommand extends Command
{
    protected $signature = 'card-to-card:pair {name=Phone : A name to know the phone by}';

    protected $description = 'Connect a phone that tells this site about deposits';

    public function handle(Phones $phones): int
    {
        $name = $this->argument('name');
        $code = $phones->invite(is_string($name) ? $name : 'Phone');
        $this->line('Open the app and enter these two in the next 10 minutes:');
        $this->newLine();
        $this->line('  Address: '.route('card-to-card.home'));
        $this->line('  Code:    '.substr($code, 0, 5).'-'.substr($code, 5));

        return self::SUCCESS;
    }
}
