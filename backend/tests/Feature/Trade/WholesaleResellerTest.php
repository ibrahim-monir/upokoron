<?php

declare(strict_types=1);

namespace Tests\Feature\Trade;

use App\Enums\OrderStatus;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\ProductVariation;
use App\Models\ResellerEarning;
use App\Models\TradeApplication;
use App\Models\User;
use App\Services\Trade\TradeApplicationService;
use App\Services\Trade\WalletService;
use Database\Seeders\ShippingZoneSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WholesaleResellerTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariation $variation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitSeeder::class);
        $this->seed(ShippingZoneSeeder::class);
        // Existing flows assume open registration; pilot gate tested separately.
        app(\App\Services\Support\SettingsService::class)->set('trade_reseller_registration_open', true);

        $product = Product::factory()->create(['name' => 'Trade Widget']);
        $this->variation = ProductVariation::create([
            'product_id' => $product->id,
            'sku' => 'TRADE-1',
            'selling_price' => '1000.00',
            'cost_price' => '400.00',
            'wholesale_price' => '700.00',
            'supply_price' => '700.00',
            'supply_visible' => true,
            'reseller_price' => '800.00',
            'min_selling_price' => '850.00',
            'max_selling_price' => '1500.00',
            'moq' => 5,
            'is_default' => true,
            'is_active' => true,
        ]);
        (new Inventory)->forceFill([
            'product_variation_id' => $this->variation->id,
            'quantity' => '500',
            'reserved_quantity' => '0',
            'stock_value' => '200000.00',
        ])->save();
    }

    private function approvedUser(string $type): User
    {
        $application = app(TradeApplicationService::class)->apply($type, [
            'name' => 'Trade User',
            'phone' => '017'.random_int(10000000, 99999999),
            'password' => 'secret123',
            'district' => 'Dhaka',
            'address' => 'Road 1, Dhaka',
            'business_name' => 'Shop',
        ]);
        $admin = User::factory()->create();
        app(TradeApplicationService::class)->review($application, 'approved', null, $admin);

        return $application->user->fresh();
    }

    private function orderPayload(array $overrides = []): array
    {
        return array_merge([
            'order_type' => 'wholesale',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 5]],
            'ship_name' => 'Buyer',
            'ship_phone' => '01712345678',
            'ship_address' => 'Road 1',
            'ship_city' => 'Dhaka',
            'ship_district' => 'Dhaka',
        ], $overrides);
    }

    public function test_trade_prices_are_hidden_from_public_and_pending_users(): void
    {
        $this->getJson('/api/v1/shop/products')
            ->assertOk()
            ->assertDontSee('wholesale_price')
            ->assertDontSee('reseller_price')
            ->assertDontSee('cost_price');

        $pending = User::factory()->create();
        $pending->assignRole('customer');
        $this->actingAs($pending)
            ->getJson('/api/v1/shop/trade/wholesale/catalog')
            ->assertStatus(409);
    }

    public function test_application_approval_grants_role_and_rejection_needs_reason(): void
    {
        $this->postJson('/api/v1/shop/trade/reseller/apply', [
            'name' => 'Rina', 'phone' => '01711111111', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 2', 'terms' => true,
            'payment_method' => 'bkash', 'payment_account' => '01711111111',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $application = TradeApplication::sole();
        $this->assertFalse($application->user->hasRole('reseller'));

        $admin = $this->actingAsRole('manager');
        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", [
            'status' => 'rejected',
        ])->assertStatus(409);

        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertTrue($application->user->fresh()->hasRole('reseller'));
        $this->assertDatabaseCount('trade_application_history', 2);
    }

    public function test_wholesale_moq_minimum_and_tier_pricing(): void
    {
        $user = $this->approvedUser('wholesale');
        $this->actingAs($user);

        // Below MOQ.
        $this->postJson('/api/v1/shop/trade/orders', $this->orderPayload([
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 4]],
        ]))->assertStatus(409)->assertJsonPath('code', 'below_moq');

        // Tier 20+ at 600 beats the flat 700.
        ProductPriceTier::create([
            'product_variation_id' => $this->variation->id,
            'customer_type' => 'wholesale',
            'min_qty' => 20, 'max_qty' => 49, 'unit_price' => '600.00', 'is_active' => true,
        ]);

        $this->postJson('/api/v1/shop/trade/orders', $this->orderPayload([
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 20]],
            'idempotency_key' => 'ws-test-1',
        ]))->assertCreated()
            ->assertJsonPath('data.order_type', 'wholesale')
            ->assertJsonPath('data.subtotal', '12000.00');

        // Same idempotency key returns the same order, no duplicate.
        $this->postJson('/api/v1/shop/trade/orders', $this->orderPayload([
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 20]],
            'idempotency_key' => 'ws-test-1',
        ]))->assertCreated();
        $this->assertSame(1, Order::where('order_type', 'wholesale')->count());
    }

    public function test_reseller_selling_price_bounds_and_earning_lifecycle(): void
    {
        $user = $this->approvedUser('reseller');
        $this->actingAs($user);

        $payload = $this->orderPayload([
            'order_type' => 'reseller_dropship',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 2, 'selling_price' => '800.00']],
        ]);
        $this->postJson('/api/v1/shop/trade/orders', $payload)
            ->assertStatus(409)->assertJsonPath('code', 'selling_price_out_of_bounds');

        // Above max (1500) is also rejected server-side.
        $payload['items'][0]['selling_price'] = '1600.00';
        $this->postJson('/api/v1/shop/trade/orders', $payload)
            ->assertStatus(409)->assertJsonPath('code', 'selling_price_out_of_bounds');

        $payload['items'][0]['selling_price'] = '1100.00';
        $response = $this->postJson('/api/v1/shop/trade/orders', $payload)->assertCreated();
        $order = Order::findOrFail($response->json('data.id'));
        $this->assertSame('1600.00', (string) $order->subtotal); // 2 x 800 base

        // Delivered + payment verified + hold passed => earning available.
        $order->forceFill([
            'status' => OrderStatus::Delivered,
            'delivered_at' => now()->subDays(8),
            'payment_verified_at' => now(),
        ])->save();

        $wallet = app(WalletService::class);
        $earning = $wallet->recordEarningForOrder($order->load('items'));
        $this->assertSame('600.00', (string) $earning->amount); // 2 x (1100-800)
        $this->assertSame(1, $wallet->promoteEligible());
        $this->assertSame('600.00', $wallet->balance($user->id)->value());

        // Withdrawal reserves; a second one cannot spend the same money.
        $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01711111111',
        ])->assertCreated();
        $this->assertSame('100.00', $wallet->balance($user->id)->value());

        $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01711111111',
        ])->assertStatus(409);
    }

    public function test_users_only_see_their_own_trade_orders(): void
    {
        $owner = $this->approvedUser('wholesale');
        $this->actingAs($owner);
        $this->postJson('/api/v1/shop/trade/orders', $this->orderPayload())->assertCreated();

        $other = $this->approvedUser('wholesale');
        $this->actingAs($other)
            ->getJson('/api/v1/shop/trade/orders')
            ->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_reseller_profile_read_update_and_guards(): void
    {
        $user = $this->approvedUser('reseller');
        $this->actingAs($user);

        $this->getJson('/api/v1/shop/trade/reseller/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Trade User')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.business_name', 'Shop')
            ->assertJsonStructure(['data' => ['member_since', 'approved_at', 'wallet' => ['available', 'pending_earning', 'reserved']]]);

        // Update persists; status/email in the payload are ignored.
        $this->putJson('/api/v1/shop/trade/reseller/profile', [
            'name' => 'Rina Akter',
            'phone' => $user->phone,
            'business_name' => 'Rina Shop',
            'district' => 'Chattogram',
            'thana' => 'Pahartali',
            'address' => 'Road 9, Chattogram',
            'facebook_url' => 'https://facebook.com/rinashop',
            'nid' => '1234567890',
            'payment_method' => 'nagad',
            'payment_account' => '01812345678',
            'status' => 'suspended',
            'email' => 'changed@example.com',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Rina Akter')
            ->assertJsonPath('data.business_name', 'Rina Shop')
            ->assertJsonPath('data.payment_method', 'nagad')
            ->assertJsonPath('data.status', 'approved');

        $application = TradeApplication::where('user_id', $user->id)->sole();
        $this->assertSame('approved', $application->status);
        $this->assertSame('01812345678', $application->payment_account);
        $this->assertNotSame('changed@example.com', $user->fresh()->email);
        $this->assertTrue($user->fresh()->hasRole('reseller'));

        // Phone already used by someone else is a validation error.
        $other = User::factory()->create(['phone' => '01999999999']);
        $this->putJson('/api/v1/shop/trade/reseller/profile', [
            'name' => 'Rina Akter', 'phone' => $other->phone,
            'district' => 'Chattogram', 'address' => 'Road 9',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');

        // Pending/retail users cannot read or update a trade profile.
        $pending = User::factory()->create();
        $pending->assignRole('customer');
        $this->actingAs($pending)
            ->getJson('/api/v1/shop/trade/reseller/profile')
            ->assertStatus(409)->assertJsonPath('code', 'trade_not_approved');
        $this->actingAs($pending)
            ->putJson('/api/v1/shop/trade/wholesale/profile', [
                'name' => 'X', 'phone' => '01700000000', 'district' => 'Dhaka', 'address' => 'Road 1',
            ])->assertStatus(409);
    }
}
