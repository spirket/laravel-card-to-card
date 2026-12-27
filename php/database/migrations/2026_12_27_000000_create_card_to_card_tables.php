<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Negahi\CardToCard\Tables;

// The times that decide about money are Unix seconds, so no time zone can move them.
return new class extends Migration
{
    public function up(): void
    {
        Tables::schema()->create(Tables::name('payments'), static function (Blueprint $table): void {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('payment_id');
            $table->string('gateway');
            $table->string('card');
            $table->bigInteger('amount');
            $table->bigInteger('payable');
            $table->text('callback_url');
            $table->string('status');
            $table->bigInteger('started_at');
            $table->bigInteger('expires_at');
            $table->bigInteger('reserved_until');
            $table->bigInteger('claimed_at')->nullable();
            $table->bigInteger('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'payment_id']);
            $table->index(['card', 'payable', 'reserved_until']);
            $table->index(['status', 'started_at']);
        });
        // One row for each amount of a card. Its unique index is what keeps two payments from one amount.
        Tables::schema()->create(Tables::name('amounts'), static function (Blueprint $table): void {
            $table->id();
            $table->string('card');
            $table->bigInteger('payable');
            $table->bigInteger('reserved_until');
            $table->unique(['card', 'payable']);
        });
        Tables::schema()->create(Tables::name('devices'), static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code_hash', 64)->nullable()->unique();
            $table->bigInteger('code_expires_at')->nullable();
            $table->text('public_key')->nullable();
            $table->text('cards');
            $table->bigInteger('last_seen_at')->nullable();
            $table->bigInteger('revoked_at')->nullable();
            $table->timestamps();
        });
        Tables::schema()->create(Tables::name('deposits'), static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('device_id');
            $table->string('sms_id', 64)->unique();
            $table->string('card');
            $table->string('sender');
            $table->bigInteger('amount');
            $table->boolean('balance_follows')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('card_to_card_payment_id')->nullable()->index();
            $table->bigInteger('received_at');
            $table->timestamps();
            $table->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        Tables::schema()->dropIfExists(Tables::name('deposits'));
        Tables::schema()->dropIfExists(Tables::name('devices'));
        Tables::schema()->dropIfExists(Tables::name('amounts'));
        Tables::schema()->dropIfExists(Tables::name('payments'));
    }
};
