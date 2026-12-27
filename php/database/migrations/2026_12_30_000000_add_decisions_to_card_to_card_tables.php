<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Negahi\CardToCard\Tables;

// Who paid, when the bank's SMS says it, and who decided about the deposit.
return new class extends Migration
{
    public function up(): void
    {
        Tables::schema()->table(Tables::name('deposits'), static function (Blueprint $table): void {
            $table->string('payer_card', 4)->nullable();
            $table->string('payer_name', 100)->nullable();
            $table->string('decided_by')->nullable();
            $table->bigInteger('decided_at')->nullable();
            $table->text('reason')->nullable();
        });
        Tables::schema()->table(Tables::name('payments'), static function (Blueprint $table): void {
            $table->string('decided_by')->nullable();
        });
    }

    public function down(): void
    {
        Tables::schema()->table(Tables::name('payments'), static function (Blueprint $table): void {
            $table->dropColumn('decided_by');
        });
        Tables::schema()->table(Tables::name('deposits'), static function (Blueprint $table): void {
            $table->dropColumn(['payer_card', 'payer_name', 'decided_by', 'decided_at', 'reason']);
        });
    }
};
