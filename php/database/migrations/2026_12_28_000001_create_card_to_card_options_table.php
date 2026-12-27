<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Negahi\CardToCard\Tables;

// What the shop changes in the app, and not in the config.
return new class extends Migration
{
    public function up(): void
    {
        Tables::schema()->create(Tables::name('options'), static function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('value');
        });
    }

    public function down(): void
    {
        Tables::schema()->dropIfExists(Tables::name('options'));
    }
};
