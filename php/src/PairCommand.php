<?php

namespace Negahi\CardToCard;

use BaconQrCode\Renderer\PlainTextRenderer;
use BaconQrCode\Writer;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Prints the code that connects a phone. */
final class PairCommand extends Command
{
    protected $signature = 'card-to-card:pair {name=Phone : A name to know the phone by}';

    protected $description = 'Connect a phone that tells this site about deposits';

    public function handle(Phones $phones): int
    {
        $name = $this->argument('name');
        $code = $phones->invite(is_string($name) ? $name : 'Phone');
        $address = route('card-to-card.home');
        $this->line('Open the app in the next 10 minutes, and scan this or enter the two below:');
        $this->newLine();
        // The code is after the #, so a camera app that opens the address doesn't send it anywhere.
        $this->output->write((new Writer(new PlainTextRenderer(2)))->writeString("$address#$code"), false, OutputInterface::OUTPUT_RAW);
        $this->newLine();
        $this->line("  Address: $address");
        $this->line('  Code:    '.substr($code, 0, 5).'-'.substr($code, 5));

        return self::SUCCESS;
    }
}
