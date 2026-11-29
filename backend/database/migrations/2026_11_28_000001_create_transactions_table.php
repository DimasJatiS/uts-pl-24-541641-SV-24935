<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            // user_id tidak disalin: pemilik transaksi selalu pemilik holding-nya.
            $table->foreignId('holding_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['buy', 'sell']);
            $table->decimal('amount', 30, 10);
            $table->decimal('price_usd', 24, 8);
            $table->timestamps();
        });

        // Holding lama mendapat satu transaksi beli awal supaya riwayat cocok dengan saldo.
        DB::table('transactions')->insertUsing(
            ['holding_id', 'type', 'amount', 'price_usd', 'created_at', 'updated_at'],
            DB::table('holdings')->select('id', DB::raw("'buy'"), 'amount', 'avg_buy_price_usd', 'created_at', 'updated_at'),
        );

        // SQLite (test lokal) tidak mendukung ALTER TABLE ... ADD CONSTRAINT.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_amount_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_price_non_negative CHECK (price_usd >= 0)');
            DB::statement('ALTER TABLE holdings ADD CONSTRAINT holdings_amount_non_negative CHECK (amount >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE holdings DROP CHECK holdings_amount_non_negative');
        }

        Schema::dropIfExists('transactions');
    }
};
