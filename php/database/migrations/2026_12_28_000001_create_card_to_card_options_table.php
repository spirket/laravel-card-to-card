<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What the shop changes in the app, and not in the config.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_to_card_options', static function (Blueprint $table): void {
            $table->string('name')->primary();
            $table->string('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_to_card_options');
    }
};
