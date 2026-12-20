<?php

declare(strict_types=1);

namespace Tests\Feature\Supply;

use App\Enums\ProductStatus;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\Inventory\InventoryService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FiscalYearSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared stock sync: the wholesale Supply System reserves/deducts from the
 * same pool the storefront sells from, through a dedicated token.
 */
class SupplySyncApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-supply-token';

    private Product $product;

    private ProductVariation $variation;

    protected function setUp(): void
    {
        parent::setUp();

        config(['upokoron.supply_sync.token' => self::TOKEN]);

        $this->seed(UnitSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(FiscalYearSeeder::class);

        $this->product = Product::factory()->create(['name' => 'Sync Test Charger']);
        $this->variation = $this->product->variations()->firstOrFail();
        $this->variation->update(['sku' => 'SYNC-TEST-1', 'selling_price' => '500.00']);

        app(InventoryService::class)->receive(
            $this->variation, '10', '1000.00', counterAccount: 'accounts_payable',
        );
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['X-Supply-Sync-Token' => self::TOKEN];
    }

    private function stock(): Inventory
    {
        return Inventory::where('product_variation_id', $this->variation->id)->firstOrFail();
    }

    public function test_api_is_disabled_when_no_token_is_configured(): void
    {
        config(['upokoron.supply_sync.token' => '']);

        $this->getJson('/api/v1/supply/products', $this->headers())
            ->assertStatus(503)
            ->assertJsonPath('code', 'supply_sync_disabled');
    }

    public function test_wrong_or_missing_token_is_rejected(): void
    {
        $this->getJson('/api/v1/supply/products')->assertStatus(401);
        $this->getJson('/api/v1/supply/products', ['X-Supply-Sync-Token' => 'wrong'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'supply_sync_unauthorized');
    }

    public function test_product_list_shape_includes_sku_price_and_shared_stock(): void
    {
        $this->getJson('/api/v1/supply/products', $this->headers())
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->product->id)
            ->assertJsonPath('data.0.sku', 'SYNC-TEST-1')
            ->assertJsonPath('data.0.retail_price', '500.00')
            ->assertJsonPath('data.0.stock.quantity', '10.000')
            ->assertJsonPath('data.0.stock.available', '10.000')
            ->assertJsonPath('data.0.variations.0.sku', 'SYNC-TEST-1')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page', 'server_time']]);
    }

    public function test_reserve_deduct_and_release_share_the_retail_pool(): void
    {
        $this->postJson('/api/v1/supply/stock/reserve', [
            'idempotency_key' => 'res-1',
            'reference' => 'UP-2001',
            'sku' => 'SYNC-TEST-1',
            'quantity' => 4,
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.stock.reserved', '4.000')
            ->assertJsonPath('data.stock.available', '6.000');

        // Delivery deducts against its own reservation.
        $this->postJson('/api/v1/supply/stock/deduct', [
            'idempotency_key' => 'ded-1',
            'reference' => 'UP-2001',
            'sku' => 'SYNC-TEST-1',
            'quantity' => 3,
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.stock.quantity', '7.000')
            ->assertJsonPath('data.stock.reserved', '1.000')
            ->assertJsonPath('data.stock.available', '6.000');

        $this->postJson('/api/v1/supply/stock/release', [
            'idempotency_key' => 'rel-1',
            'reference' => 'UP-2001',
            'sku' => 'SYNC-TEST-1',
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.released_quantity', '1.000')
            ->assertJsonPath('data.stock.available', '7.000');

        $this->assertSame('7.000', $this->stock()->quantity);
    }

    public function test_stock_writes_are_idempotent_and_key_reuse_conflicts(): void
    {
        $payload = [
            'idempotency_key' => 'ded-idem',
            'reference' => 'UP-2002',
            'sku' => 'SYNC-TEST-1',
            'quantity' => 2,
        ];

        $this->postJson('/api/v1/supply/stock/deduct', $payload, $this->headers())
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', false);

        $this->postJson('/api/v1/supply/stock/deduct', $payload, $this->headers())
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        // Stock moved once, not twice.
        $this->assertSame('8.000', $this->stock()->quantity);

        $this->postJson('/api/v1/supply/stock/deduct', [
            ...$payload,
            'quantity' => 5,
        ], $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_key_conflict');
    }

    public function test_insufficient_stock_is_a_conflict_and_moves_nothing(): void
    {
        $this->postJson('/api/v1/supply/stock/reserve', [
            'idempotency_key' => 'res-big',
            'reference' => 'UP-2003',
            'sku' => 'SYNC-TEST-1',
            'quantity' => 11,
        ], $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'insufficient_stock');

        $this->postJson('/api/v1/supply/stock/deduct', [
            'idempotency_key' => 'ded-big',
            'reference' => 'UP-2003',
            'sku' => 'SYNC-TEST-1',
            'quantity' => 11,
        ], $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'insufficient_stock');

        $this->assertSame('10.000', $this->stock()->quantity);
        $this->assertSame('0.000', $this->stock()->reserved_quantity);
    }

    public function test_adjust_requires_reason_and_moves_stock_both_ways(): void
    {
        $this->postJson('/api/v1/supply/stock/adjust', [
            'idempotency_key' => 'adj-1',
            'reference' => 'COUNT-1',
            'sku' => 'SYNC-TEST-1',
            'quantity_delta' => -2,
            'reason' => 'Damaged in warehouse',
        ], $this->headers())->assertOk();

        $this->assertSame('8.000', $this->stock()->quantity);

        $this->postJson('/api/v1/supply/stock/adjust', [
            'idempotency_key' => 'adj-2',
            'reference' => 'COUNT-1',
            'sku' => 'SYNC-TEST-1',
            'quantity_delta' => 1,
            'reason' => 'Found during recount',
        ], $this->headers())->assertOk();

        $this->assertSame('9.000', $this->stock()->quantity);
    }

    public function test_product_upsert_creates_a_draft_and_never_publishes(): void
    {
        $response = $this->postJson('/api/v1/supply/products', [
            'name' => 'Wholesale Only Cable',
            'sku' => 'WHOLESALE-CABLE-1',
            'category_id' => $this->product->category_id,
            'retail_price' => 250,
            'image_urls' => ['https://example.com/cable.jpg'],
        ], $this->headers())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.sku', 'WHOLESALE-CABLE-1')
            ->assertJsonPath('data.images.0.url', 'https://example.com/cable.jpg');

        $product = Product::findOrFail($response->json('data.id'));
        $this->assertSame(ProductStatus::Draft, $product->status);
        $this->assertNull($product->published_at);
    }

    public function test_live_product_cannot_be_edited_from_supply(): void
    {
        $this->postJson('/api/v1/supply/products', [
            'website_product_id' => $this->product->id,
            'name' => 'Renamed From Wholesale',
            'category_id' => $this->product->category_id,
        ], $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'product_not_draft');

        $this->assertSame('Sync Test Charger', $this->product->fresh()->name);
    }
}
