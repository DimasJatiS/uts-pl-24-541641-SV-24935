<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Resources\HoldingResource;
use App\Http\Resources\TransactionResource;
use App\Models\Holding;
use App\Services\HoldingTransactionService;
use App\Support\DecimalString;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TransactionController extends Controller
{
    /**
     * GET /api/holdings/{holding}/transactions → riwayat transaksi, terbaru dulu.
     */
    public function index(Request $request, string $holding): AnonymousResourceCollection
    {
        $transactions = $this->findOwned($request, $holding)->transactions()->orderByDesc('id')->get();

        return TransactionResource::collection($transactions);
    }

    /**
     * POST /api/holdings/{holding}/transactions → catat beli/jual dan perbarui holding.
     */
    public function store(StoreTransactionRequest $request, string $holding, HoldingTransactionService $service): JsonResponse
    {
        $model = $this->findOwned($request, $holding);

        $transaction = $service->record(
            $model,
            $request->validated('type'),
            DecimalString::fromNumber($request->validated('amount')),
            DecimalString::fromNumber($request->validated('price_usd')),
        );

        Log::info('transaction.created', [
            'actor_type' => 'authenticated_user',
            'user_id' => $request->user()->id,
            'action' => 'create_transaction',
            'resource' => 'transaction',
            'resource_id' => $transaction->id,
            'holding_id' => $model->id,
            'type' => $transaction->type,
            'reason' => 'transaction_saved_successfully',
        ]);

        return response()->json([
            'data' => [
                'transaction' => new TransactionResource($transaction),
                'holding' => new HoldingResource($model->fresh('coin')),
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Holding milik user lain dibalas 404, sama seperti HoldingController.
     */
    private function findOwned(Request $request, string $id): Holding
    {
        /** @var Holding */
        return $request->user()->holdings()->with('coin')->findOrFail($id);
    }
}
