<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        Log::warning('transaction.validation_failed', [
            'actor_type' => $this->user() ? 'authenticated_user' : 'anonymous_user',
            'user_id' => $this->user()?->id,
            'action' => 'validate_create_transaction',
            'reason' => 'request_validation_failed',
            'failed_fields' => array_keys($validator->errors()->toArray()),
        ]);

        throw new HttpResponseException(
            response()->json([
                'message' => 'Data yang dikirim tidak valid.',
                'errors' => $validator->errors(),
            ], 422)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:buy,sell'],
            'amount' => ['required', 'numeric', 'decimal:0,10', 'gt:0', 'max:999999999999'],
            'price_usd' => ['required', 'numeric', 'decimal:0,8', 'gte:0', 'max:9999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Jenis transaksi wajib dipilih.',
            'type.in' => 'Jenis transaksi harus buy atau sell.',
            'amount.required' => 'Jumlah koin wajib diisi.',
            'amount.numeric' => 'Jumlah koin harus berupa angka.',
            'amount.decimal' => 'Jumlah koin maksimal 10 angka di belakang koma.',
            'amount.gt' => 'Jumlah koin harus lebih dari 0.',
            'price_usd.required' => 'Harga per koin wajib diisi.',
            'price_usd.numeric' => 'Harga per koin harus berupa angka.',
            'price_usd.decimal' => 'Harga per koin maksimal 8 angka di belakang koma.',
            'price_usd.gte' => 'Harga per koin tidak boleh negatif.',
        ];
    }
}
