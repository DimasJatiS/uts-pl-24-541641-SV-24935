<?php

namespace App\Services;

use App\Models\Holding;
use App\Models\Transaction;
use App\Support\DecimalString;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat transaksi beli/jual dan memperbarui saldo serta harga beli rata-rata holding.
 *
 * - Beli: rata-rata = (saldo × rata-rata + jumlah × harga) / (saldo + jumlah), 8 desimal half-up.
 * - Jual: hanya mengurangi saldo; harga beli rata-rata tidak berubah.
 */
class HoldingTransactionService
{
    /**
     * @param  'buy'|'sell'  $type
     *
     * @throws ValidationException jumlah jual melebihi saldo
     */
    public function record(Holding $holding, string $type, string $amount, string $priceUsd): Transaction
    {
        return DB::transaction(function () use ($holding, $type, $amount, $priceUsd) {
            // Kunci baris holding supaya dua penjualan bersamaan tidak sama-sama lolos cek saldo.
            $locked = Holding::query()->lockForUpdate()->findOrFail($holding->id);

            $held = BigDecimal::of($locked->amount);
            $qty = BigDecimal::of($amount);

            if ($type === 'buy') {
                $newAmount = $held->plus($qty);
                $locked->avg_buy_price_usd = (string) $held->multipliedBy($locked->avg_buy_price_usd)
                    ->plus($qty->multipliedBy($priceUsd))
                    ->dividedBy($newAmount, 8, RoundingMode::HalfUp);
            } else {
                if ($qty->isGreaterThan($held)) {
                    $symbol = $holding->coin->symbol;

                    throw ValidationException::withMessages([
                        'amount' => 'Jumlah jual melebihi saldo yang dimiliki ('.DecimalString::trim((string) $held)." {$symbol}).",
                    ]);
                }

                $newAmount = $held->minus($qty);
            }

            $locked->amount = (string) $newAmount;
            $locked->save();

            return $locked->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'price_usd' => $priceUsd,
            ]);
        });
    }
}
