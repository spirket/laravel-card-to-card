<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The cards that the manager added. A removed one stays, because a deposit to it may still come.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_to_card_cards', static function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->string('holder');
            $table->string('bank');
            $table->string('account');
            $table->string('sheba');
            $table->bigInteger('removed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_to_card_cards');
    }
};
