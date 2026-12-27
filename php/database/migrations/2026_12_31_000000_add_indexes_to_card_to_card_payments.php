<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Negahi\CardToCard\Tables;

// The last payments that the app shows, and a payment by the application's id, without a read of the whole table.
return new class extends Migration
{
    public function up(): void
    {
        Tables::schema()->table(Tables::name('payments'), static function (Blueprint $table): void {
            $table->index(['status', 'paid_at']);
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Tables::schema()->table(Tables::name('payments'), static function (Blueprint $table): void {
            $table->dropIndex(['status', 'paid_at']);
            $table->dropIndex(['payment_id']);
        });
    }
};
