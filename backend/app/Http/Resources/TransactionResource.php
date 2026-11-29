<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use App\Support\DecimalString;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => DecimalString::trim((string) $this->amount),
            'price_usd' => DecimalString::trim((string) $this->price_usd),
            'total_usd' => DecimalString::money(BigDecimal::of($this->amount)->multipliedBy($this->price_usd)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
