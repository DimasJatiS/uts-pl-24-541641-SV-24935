<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\User;
use Database\Seeders\CoinSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Acceptance criteria fitur transaksi beli/jual (lihat PRD.md).
 * Nomor AC di komentar sama dengan nomor di PRD.
 */
class TransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CoinSeeder::class);

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function holding(string $amount, string $avg): Holding
    {
        return Holding::factory()->for($this->user)->forCoin('bitcoin')->create([
            'amount' => $amount,
            'avg_buy_price_usd' => $avg,
        ]);
    }

    private function trade(Holding $holding, string $type, string $amount, string $price): TestResponse
    {
        return $this->postJson("/api/holdings/{$holding->id}/transactions", [
            'type' => $type,
            'amount' => $amount,
            'price_usd' => $price,
        ]);
    }

    // AC1
    public function test_buy_updates_weighted_average_price(): void
    {
        $holding = $this->holding('0.1', '60000');

        $this->trade($holding, 'buy', '0.1', '70000')
            ->assertCreated()
            ->assertJsonPath('data.transaction.type', 'buy')
            ->assertJsonPath('data.transaction.amount', '0.1')
            ->assertJsonPath('data.transaction.price_usd', '70000')
            ->assertJsonPath('data.transaction.total_usd', '7000.00')
            ->assertJsonPath('data.holding.amount', '0.2')
            ->assertJsonPath('data.holding.avg_buy_price_usd', '65000');
    }

    // AC2 — aturan bisnis: menjual tidak mengubah harga beli rata-rata.
    public function test_sell_reduces_amount_but_keeps_average_price(): void
    {
        $holding = $this->holding('0.2', '65000');

        $this->trade($holding, 'sell', '0.05', '80000')
            ->assertCreated()
            ->assertJsonPath('data.holding.amount', '0.15')
            ->assertJsonPath('data.holding.avg_buy_price_usd', '65000');
    }

    // AC3
    public function test_selling_more_than_held_is_rejected(): void
    {
        $holding = $this->holding('0.15', '65000');

        $this->trade($holding, 'sell', '0.2', '80000')
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->getJson("/api/holdings/{$holding->id}")->assertJsonPath('data.amount', '0.15');
        $this->assertDatabaseCount('transactions', 0);
    }

    // AC4
    public function test_selling_everything_keeps_holding_with_zero_amount(): void
    {
        $holding = $this->holding('0.15', '65000');

        $this->trade($holding, 'sell', '0.15', '80000')
            ->assertCreated()
            ->assertJsonPath('data.holding.amount', '0')
            ->assertJsonPath('data.holding.avg_buy_price_usd', '65000');

        $this->getJson("/api/holdings/{$holding->id}")->assertOk();
    }

    // AC5
    public function test_average_is_rounded_to_8_decimals_half_up(): void
    {
        $holding = $this->holding('1', '1');

        $this->trade($holding, 'buy', '2', '2')
            ->assertCreated()
            ->assertJsonPath('data.holding.avg_buy_price_usd', '1.66666667');
    }

    // AC6
    public function test_cannot_view_or_trade_other_users_holding(): void
    {
        $own = $this->holding('1', '100');
        $other = Holding::factory()->forCoin('ethereum')->create();

        // Kontrol: endpoint yang sama bekerja untuk holding milik sendiri.
        $this->getJson("/api/holdings/{$own->id}/transactions")->assertOk();

        $this->getJson("/api/holdings/{$other->id}/transactions")->assertNotFound();
        $this->trade($other, 'buy', '1', '1')->assertNotFound();

        $this->assertDatabaseCount('transactions', 0);
    }

    // AC7
    #[DataProvider('invalidPayloads')]
    public function test_invalid_payload_is_rejected(array $override, string $field): void
    {
        $holding = $this->holding('1', '100');

        $this->postJson("/api/holdings/{$holding->id}/transactions", array_merge([
            'type' => 'buy',
            'amount' => '0.1',
            'price_usd' => '100',
        ], $override))
            ->assertStatus(422)
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('transactions', 0);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'type bukan buy/sell' => [['type' => 'swap'], 'type'],
            'amount nol' => [['amount' => '0'], 'amount'],
            'amount negatif' => [['amount' => '-1'], 'amount'],
            'amount lebih dari 10 desimal' => [['amount' => '0.00000000001'], 'amount'],
            'harga negatif' => [['price_usd' => '-5'], 'price_usd'],
        ];
    }

    // AC8
    public function test_history_is_newest_first(): void
    {
        $holding = $this->holding('1', '100');

        $this->trade($holding, 'buy', '1', '100')->assertCreated();
        $this->trade($holding, 'sell', '0.5', '120')->assertCreated();

        $this->getJson("/api/holdings/{$holding->id}/transactions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.type', 'sell')
            ->assertJsonPath('data.1.type', 'buy');
    }

    // AC8
    public function test_creating_holding_records_initial_buy(): void
    {
        $holdingId = $this->postJson('/api/holdings', [
            'coin_id' => 'bitcoin',
            'amount' => '0.5',
            'avg_buy_price_usd' => '60000',
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/holdings/{$holdingId}/transactions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'buy')
            ->assertJsonPath('data.0.amount', '0.5')
            ->assertJsonPath('data.0.price_usd', '60000');
    }

    public function test_transactions_require_authentication(): void
    {
        $holding = $this->holding('1', '100');
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', '')
            ->getJson("/api/holdings/{$holding->id}/transactions")
            ->assertUnauthorized();
        $this->withHeader('Authorization', '')
            ->postJson("/api/holdings/{$holding->id}/transactions", ['type' => 'buy', 'amount' => '1', 'price_usd' => '1'])
            ->assertUnauthorized();
    }

    public function test_buy_after_selling_everything_uses_new_price(): void
    {
        $holding = $this->holding('0.1', '60000');

        $this->trade($holding, 'sell', '0.1', '70000')->assertCreated();

        $this->trade($holding, 'buy', '0.2', '50000')
            ->assertCreated()
            ->assertJsonPath('data.holding.amount', '0.2')
            ->assertJsonPath('data.holding.avg_buy_price_usd', '50000');
    }

    public function test_deleting_holding_deletes_its_transactions(): void
    {
        $holding = $this->holding('1', '100');
        $this->trade($holding, 'buy', '1', '100')->assertCreated();
        $this->assertDatabaseCount('transactions', 1);

        $this->deleteJson("/api/holdings/{$holding->id}")->assertOk();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_summary_still_works_with_zero_amount_holding(): void
    {
        $this->holding('0', '65000');
        Http::fake(['api.coingecko.com/*' => Http::response(['bitcoin' => ['usd' => 70000]])]);

        $this->getJson('/api/portfolio/summary')
            ->assertOk()
            ->assertJsonPath('data.holdings.0.value_usd', '0.00')
            ->assertJsonPath('data.holdings.0.pnl_percent', null);
    }
}
