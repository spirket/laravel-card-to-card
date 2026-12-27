<?php

namespace Negahi\CardToCard;

use BaconQrCode\Renderer\PlainTextRenderer;
use BaconQrCode\Writer;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Prints the code that connects a phone. */
final class PairCommand extends Command
{
    protected $signature = 'card-to-card:pair {name? : A name to know the phone by} {--iphone= : The id of a card, to connect an iPhone that gets its SMS}';

    protected $description = 'Connect a phone that tells this site about deposits';

    public function handle(Phones $phones, IPhones $iphones): int
    {
        $name = $this->argument('name');
        $card = $this->option('iphone');
        if (is_string($card)) {
            $key = $iphones->pair($card, is_string($name) ? $name : 'iPhone');
            if ($key === null) {
                $this->error('No card has this id.');

                return self::FAILURE;
            }
            $this->line('Write these in the Shortcut on the iPhone in the next 24 hours:');
            $this->newLine();
            $this->line("  URL: $key->address");
            $this->line("  key: $key->key");

            return self::SUCCESS;
        }
        $link = $phones->link(is_string($name) ? $name : 'Phone');
        $this->line('Open the app in the next 10 minutes, and scan this or enter the two below:');
        $this->newLine();
        $this->output->write((new Writer(new PlainTextRenderer(2)))->writeString($link->url()), false, OutputInterface::OUTPUT_RAW);
        $this->newLine();
        $this->line("  Address: $link->address");
        $this->line("  Code:    $link->code");

        return self::SUCCESS;
    }
}
