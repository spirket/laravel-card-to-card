<?php

namespace Negahi\CardToCard;

use Illuminate\Console\Command;

/** Does what vendor:publish does, with the name that the command has in Go and Rust too. */
final class PublishCommand extends Command
{
    protected $signature = 'card-to-card:publish {what : migrations, views, or config} {--force : Write over the files that are there}';

    protected $description = 'Copy the migrations, the sample pages, or the config into the application';

    public function handle(): int
    {
        $what = $this->argument('what');
        if (! in_array($what, ['migrations', 'views', 'config'], true)) {
            $this->error('Choose migrations, views, or config.');

            return self::FAILURE;
        }

        return $this->call('vendor:publish', ['--tag' => "card-to-card-$what", '--force' => $this->option('force')]);
    }
}
