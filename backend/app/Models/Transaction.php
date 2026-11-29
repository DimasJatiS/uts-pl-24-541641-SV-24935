<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris = satu pembelian atau penjualan pada sebuah holding.
 * holding_id sengaja TIDAK fillable: selalu diisi lewat $holding->transactions()->create().
 */
#[Fillable(['type', 'amount', 'price_usd'])]
class Transaction extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:10',
            'price_usd' => 'decimal:8',
        ];
    }

    /**
     * @return BelongsTo<Holding, $this>
     */
    public function holding(): BelongsTo
    {
        return $this->belongsTo(Holding::class);
    }
}
