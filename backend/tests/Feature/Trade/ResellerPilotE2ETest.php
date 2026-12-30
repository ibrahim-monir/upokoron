<?php

declare(strict_types=1);

namespace Tests\Feature\Trade;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\ResellerEarning;
use App\Models\TradeApplication;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Order\OrderStatusService;
use App\Services\Trade\WalletService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FiscalYearSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\ShippingZoneSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pre-launch pilot validation (local test DB only, no production data):
 * approve -> catalog -> customer -> COD dropship -> confirm -> dispatch ->
 * delivered -> COD verified -> 7-day hold -> earning -> withdrawal -> paid,
 * plus cancellation / return reversal and bulk-tool selection guards.
 */
class ResellerPilotE2ETest extends TestCase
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
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(FiscalYearSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $product = Product::factory()->create(['name' => 'Pilot Widget']);
        $this->variation = ProductVariation::create([
            'product_id' => $product->id,
            'sku' => 'PILOT-1',
            'selling_price' => '1000.00',   // retail
            'cost_price' => '400.00',       // admin only
            'wholesale_price' => '700.00',
            'supply_price' => '700.00',
            'supply_visible' => true,
            'reseller_price' => '800.00',   // base
            'min_selling_price' => '850.00',
            'max_selling_price' => '1500.00',
            'moq' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);
        (new Inventory)->forceFill([
            'product_variation_id' => $this->variation->id,
            'quantity' => '100',
            'reserved_quantity' => '0',
            'stock_value' => '40000.00',
        ])->save();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'order_type' => 'reseller_dropship',
            'payment_mode' => 'cod',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 2, 'selling_price' => '1100.00']],
            'ship_name' => 'Pilot Buyer',
            'ship_phone' => '01712345678',
            'ship_address' => 'Road 1',
            'ship_city' => 'Dhaka',
            'ship_district' => 'Dhaka',
        ], $overrides);
    }

    public function test_full_pilot_workflow_to_paid_withdrawal(): void
    {
        // 1. Register (pending = no trade access), admin approves.
        $this->postJson('/api/v1/shop/trade/reseller/apply', [
            'name' => 'Pilot Reseller', 'phone' => '01799999999', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 2, Dhaka', 'terms' => true,
            'payment_method' => 'bkash', 'payment_account' => '01799999999',
        ])->assertCreated();
        $application = TradeApplication::where('type', 'reseller')->firstOrFail();
        $reseller = $application->user;
        $this->actingAs($reseller)->getJson('/api/v1/shop/trade/reseller/catalog')->assertStatus(409);

        $this->actingAsRole('manager');
        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", ['status' => 'approved'])
            ->assertOk();
        $this->assertTrue($reseller->fresh()->hasRole('reseller'));

        // 2. Catalog shows base/min/max, never cost price.
        $this->actingAs($reseller->fresh());
        $catalog = $this->getJson('/api/v1/shop/trade/reseller/catalog')->assertOk();
        $catalog->assertDontSee('cost_price')->assertDontSee('400.00')
            ->assertDontSee('wholesale_price')->assertDontSee('supply_price')->assertDontSee('700.00');
        $this->assertSame('800.00', $catalog->json('data.0.variations.0.trade_price'));

        // 3. Saved customer + COD dropship order, customer bears delivery.
        //    Base 2x800=1600, selling 2x1100=2200, Dhaka delivery 60, COD 2260.
        $customerId = $this->postJson('/api/v1/shop/trade/customers', [
            'name' => 'Pilot Buyer', 'phone' => '01712345678',
            'district' => 'Dhaka', 'address' => 'Road 1',
        ])->assertCreated()->json('data.id');

        $reservedBefore = (string) Inventory::where('product_variation_id', $this->variation->id)
            ->value('reserved_quantity');
        $response = $this->postJson('/api/v1/shop/trade/orders', $this->payload([
            'reseller_customer_id' => $customerId,
            'idempotency_key' => 'pilot-order-1',
        ]))->assertCreated()
            ->assertJsonPath('data.subtotal', '1600.00')
            ->assertJsonPath('data.shipping_charge', '60.00')
            ->assertJsonPath('data.total', '2260.00');
        $order = Order::findOrFail($response->json('data.id'));

        // Duplicate submit with same idempotency key returns same order.
        $this->postJson('/api/v1/shop/trade/orders', $this->payload([
            'idempotency_key' => 'pilot-order-1',
        ]))->assertCreated()->assertJsonPath('data.id', $order->id);
        $this->assertSame(1, Order::where('order_type', 'reseller_dropship')->count());
        $this->assertNotSame($reservedBefore, (string) Inventory::where(
            'product_variation_id', $this->variation->id)->value('reserved_quantity'));

        // 4. Admin confirms -> processing -> packed -> ready -> shipped -> delivered.
        $admin = $this->actingAsRole('manager');
        $statuses = app(OrderStatusService::class);
        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Packed,
            OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $to) {
            $order = $statuses->transition($order->fresh(), $to, $admin);
        }
        $this->assertSame(OrderStatus::Delivered, $order->status);

        // Earning exists pending: 2 x (1100-800) = 600. Not yet available.
        $earning = ResellerEarning::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('600.00', (string) $earning->amount);
        $this->assertSame('pending', $earning->status);
        $wallet = app(WalletService::class);
        $this->assertSame('0.00', $wallet->balance($reseller->id)->value());

        // 5. COD verified, but 7-day hold not passed -> still pending.
        $this->postJson("/api/v1/admin/trade/orders/{$order->id}/verify-payment")->assertOk();
        $this->assertSame('pending', $earning->fresh()->status);

        // Simulate hold passing (staging only): backdate delivery 8 days.
        $order->forceFill(['delivered_at' => now()->subDays(8)])->save();
        $this->assertSame(1, $wallet->promoteEligible());
        $this->assertSame('available', $earning->fresh()->status);
        $this->assertSame('600.00', $wallet->balance($reseller->id)->value());

        // 6. Withdrawal 500 reserves; double-spend blocked; admin approves + pays.
        $this->actingAs($reseller->fresh());
        $withdrawalId = $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01799999999',
        ])->assertCreated()->json('data.id');
        $this->assertSame('100.00', $wallet->balance($reseller->id)->value());
        $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01799999999',
        ])->assertStatus(409);

        $this->actingAsRole('accountant');
        $this->postJson("/api/v1/admin/trade/withdrawals/{$withdrawalId}/review", ['action' => 'approve'])
            ->assertOk();
        $this->postJson("/api/v1/admin/trade/withdrawals/{$withdrawalId}/review", [
            'action' => 'paid', 'transaction_reference' => 'PILOT-TXN-1',
        ])->assertOk();
        $withdrawal = WithdrawalRequest::findOrFail($withdrawalId);
        $this->assertSame('paid', $withdrawal->status);
        $this->assertSame('PILOT-TXN-1', $withdrawal->transaction_reference);
        // Ledger: +600 earning, -500 withdrawal reserve => 100 available.
        $this->assertSame('100.00', $wallet->balance($reseller->id)->value());
        $this->assertGreaterThanOrEqual(2, WalletTransaction::where('user_id', $reseller->id)->count());
    }

    public function test_cancellation_and_return_reverse_earning(): void
    {
        $application = app(\App\Services\Trade\TradeApplicationService::class)->apply('reseller', [
            'name' => 'Pilot Two', 'phone' => '01788888888', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 3',
        ]);
        app(\App\Services\Trade\TradeApplicationService::class)
            ->review($application, 'approved', null, User::factory()->create());
        $reseller = $application->user->fresh();
        $admin = User::factory()->create();
        $statuses = app(OrderStatusService::class);
        $wallet = app(WalletService::class);

        // Cancelled before dispatch: no earning, reservation released.
        $this->actingAs($reseller);
        $cancelId = $this->postJson('/api/v1/shop/trade/orders', $this->payload())
            ->assertCreated()->json('data.id');
        $statuses->transition(Order::findOrFail($cancelId), OrderStatus::Cancelled, $admin);
        $this->assertSame(0, ResellerEarning::where('order_id', $cancelId)->count());

        // Delivered, earning available, then admin reverses (return/refund path).
        $orderId = $this->postJson('/api/v1/shop/trade/orders', $this->payload())
            ->assertCreated()->json('data.id');
        $order = Order::findOrFail($orderId);
        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Packed,
            OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $to) {
            $order = $statuses->transition($order->fresh(), $to, $admin);
        }
        $order->forceFill(['delivered_at' => now()->subDays(8), 'payment_verified_at' => now()])->save();
        $wallet->promoteEligible();
        $this->assertSame('600.00', $wallet->balance($reseller->id)->value());

        $earning = ResellerEarning::where('order_id', $orderId)->firstOrFail();
        $wallet->reverseEarning($earning, 'Customer return (pilot test)', $admin);
        $this->assertSame('reversed', $earning->fresh()->status);
        $this->assertSame('0.00', $wallet->balance($reseller->id)->value());
    }

    public function test_bulk_tool_selection_category_and_invalid_guard(): void
    {
        $category = Category::factory()->create();
        $this->variation->product->update(['category_id' => $category->id]);
        $this->actingAsRole('manager');

        // Category filter + full preview (preview_limit), dry-run writes nothing.
        $preview = $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'fixed_below_retail', 'value' => 250,
            'category_id' => $category->id, 'preview_limit' => 100,
        ])->assertOk()->assertJsonPath('data.dry_run', true);
        $row = collect($preview->json('data.sample'))->firstWhere('sku', 'PILOT-1');
        $this->assertSame('750.00', $row['new_reseller_price']);
        $this->assertSame('800.00', (string) $this->variation->fresh()->reseller_price);
        $this->assertSame('1000.00', (string) $this->variation->fresh()->selling_price);

        // Variation selection limits scope.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'percent_below_supply', 'value' => 10,
            'variation_ids' => [$this->variation->id],
        ])->assertOk()->assertJsonPath('data.matched', 1);

        // Invalid: fixed amount above source -> skipped, nothing applied.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'fixed_below_supply', 'value' => 9999, 'dry_run' => false,
            'variation_ids' => [$this->variation->id],
        ])->assertOk()->assertJsonPath('data.matched', 0);
        $this->assertSame('800.00', (string) $this->variation->fresh()->reseller_price);

        // Invalid: percent >= 100 rejected.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'percent_below_supply', 'value' => 100,
        ])->assertStatus(422);
    }
}
