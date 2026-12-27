<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Negahi\CardToCard\Tables;

// An iPhone has a secret key, of which only the hash is here, and what it needs to know a forged or repeated SMS by.
return new class extends Migration
{
    public function up(): void
    {
        Tables::schema()->table(Tables::name('devices'), static function (Blueprint $table): void {
            $table->string('key_hash')->nullable()->unique();
            $table->text('heard')->nullable();
        });
    }

    public function down(): void
    {
        Tables::schema()->table(Tables::name('devices'), static function (Blueprint $table): void {
            $table->dropUnique(['key_hash']);
            $table->dropColumn(['key_hash', 'heard']);
        });
    }
};
