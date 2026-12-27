<?php

namespace Negahi\CardToCard;

use Closure;

/**
 * Asks the application for the settings, in each operation again. Nothing of
 * the answer is kept, so a change works without a restart in Octane and in
 * queue workers too.
 *
 * @internal use CardToCard::settingsUsing()
 */
final class SettingsResolver
{
    private ?Closure $using = null;

    /** @param  (Closure(): (array<string, mixed>|null))|null  $using */
    public function using(?Closure $using): void
    {
        $this->using = $using;
    }

    public function get(): Settings
    {
        $given = $this->using === null ? [] : app()->call($this->using) ?? [];

        return Settings::from($given, config('card-to-card'));
    }
}
