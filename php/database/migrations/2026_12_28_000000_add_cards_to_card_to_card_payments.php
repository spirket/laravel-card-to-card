<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The customer chooses among all the cards. The card column becomes the one that the money came to.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_to_card_payments', static function (Blueprint $table): void {
            $table->text('cards')->nullable();
            $table->index(['payable', 'reserved_until']);
        });
    }

    public function down(): void
    {
        Schema::table('card_to_card_payments', static function (Blueprint $table): void {
            $table->dropIndex(['payable', 'reserved_until']);
            $table->dropColumn('cards');
        });
    }
};
