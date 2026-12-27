<?php

namespace Negahi\CardToCard;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Builder as Schema;
use Illuminate\Support\Facades\DB;

/** Where the config says that the tables are. The published migrations use it too. */
final class Tables
{
    /** @param  string  $table  payments, deposits, cards, devices, amounts, or options */
    public static function name(string $table): string
    {
        return config("card-to-card.tables.$table") ?? "card_to_card_$table";
    }

    public static function connection(): Connection
    {
        return DB::connection(config('card-to-card.connection'));
    }

    public static function schema(): Schema
    {
        return self::connection()->getSchemaBuilder();
    }

    /** @internal */
    public static function query(string $table): Builder
    {
        return self::connection()->table(self::name($table));
    }
}
