<?php

declare(strict_types=1);

namespace Tests\Feature\Trade;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\TradeApplication;
use App\Models\TradeNotification;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Support\SettingsService;
use App\Services\Trade\TradeApplicationService;
use App\Services\Trade\WalletService;
use App\Support\Money;
use Database\Seeders\ShippingZoneSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TradePhase2Test extends TestCase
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
        app(TradeApplicationService::class)->review($application, 'approved', null, User::factory()->create());

        return $application->user->fresh();
    }

    private function dropshipPayload(array $overrides = []): array
    {
        return array_merge([
            'order_type' => 'reseller_dropship',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 1, 'selling_price' => '1100.00']],
            'ship_name' => 'Buyer',
            'ship_phone' => '01712345678',
            'ship_address' => 'Road 1',
            'ship_city' => 'Dhaka',
            'ship_district' => 'Dhaka',
        ], $overrides);
    }

    public function test_customer_book_crud_search_idor_and_order_history(): void
    {
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);

        $created = $this->postJson('/api/v1/shop/trade/customers', [
            'name' => 'Karim Uddin', 'phone' => '01812345678', 'district' => 'Dhaka',
            'thana' => 'Mirpur', 'address' => 'House 5, Mirpur', 'notes' => 'Prefers evening delivery',
        ])->assertCreated()->assertJsonPath('data.name', 'Karim Uddin');
        $customerId = $created->json('data.id');

        $this->getJson('/api/v1/shop/trade/customers?search=Karim')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/shop/trade/customers?search=nobody')
            ->assertOk()->assertJsonPath('meta.total', 0);

        $this->putJson("/api/v1/shop/trade/customers/{$customerId}", [
            'name' => 'Karim Uddin', 'phone' => '01812345678', 'district' => 'Gazipur',
            'thana' => 'Tongi', 'address' => 'House 9, Tongi',
        ])->assertOk()->assertJsonPath('data.district', 'Gazipur');

        // Dropship order linked to the customer, then visible in history.
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'reseller_customer_id' => $customerId,
        ]))->assertCreated()->assertJsonPath('data.reseller_customer_id', $customerId);

        $this->getJson("/api/v1/shop/trade/customers/{$customerId}/orders")
            ->assertOk()->assertJsonPath('meta.total', 1);

        // Another reseller: every access is a 404, including using the id in an order.
        $other = $this->approvedUser('reseller');
        $this->actingAs($other);
        $this->getJson("/api/v1/shop/trade/customers/{$customerId}")->assertNotFound();
        $this->putJson("/api/v1/shop/trade/customers/{$customerId}", [
            'name' => 'X', 'phone' => '01700000000',
        ])->assertNotFound();
        $this->deleteJson("/api/v1/shop/trade/customers/{$customerId}")->assertNotFound();
        $this->getJson("/api/v1/shop/trade/customers/{$customerId}/orders")->assertNotFound();
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'reseller_customer_id' => $customerId,
        ]))->assertNotFound();

        // Retail/pending users cannot use the book at all.
        $retail = User::factory()->create();
        $retail->assignRole('customer');
        $this->actingAs($retail)->getJson('/api/v1/shop/trade/customers')->assertStatus(409);

        // Owner deletes; the order survives with the link nulled.
        $this->actingAs($reseller)
            ->deleteJson("/api/v1/shop/trade/customers/{$customerId}")->assertOk();
        $this->assertNull(Order::sole()->reseller_customer_id);
    }

    public function test_delivery_bearer_math_reject_and_earning(): void
    {
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);

        // Customer bears delivery (Dhaka city ৳60): total = 1100 + 60.
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())
            ->assertCreated()
            ->assertJsonPath('data.delivery_charge_bearer', 'customer')
            ->assertJsonPath('data.shipping_charge', '60.00')
            ->assertJsonPath('data.total', '1160.00');

        // Reseller bears it: customer pays 1100 only, snapshot stored.
        $response = $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'delivery_charge_bearer' => 'reseller',
        ]))->assertCreated()
            ->assertJsonPath('data.delivery_charge_bearer', 'reseller')
            ->assertJsonPath('data.total', '1100.00');

        // Profit 50 (850-800) cannot cover ৳60 delivery.
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'delivery_charge_bearer' => 'reseller',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 1, 'selling_price' => '850.00']],
        ]))->assertStatus(409)->assertJsonPath('code', 'delivery_exceeds_profit');

        // Earning = profit 300 - delivery 60 = 240.
        $order = Order::findOrFail($response->json('data.id'));
        $order->forceFill([
            'status' => OrderStatus::Delivered,
            'delivered_at' => now()->subDays(8),
            'payment_verified_at' => now(),
        ])->save();
        $earning = app(WalletService::class)->recordEarningForOrder($order->load('items'));
        $this->assertSame('240.00', (string) $earning->amount);
    }

    public function test_settings_enforcement(): void
    {
        $settings = app(SettingsService::class);
        $reseller = $this->approvedUser('reseller');

        // System off: apply, catalog and orders all blocked; me exposes flags.
        $settings->set('trade_reseller_enabled', false);
        $this->postJson('/api/v1/shop/trade/reseller/apply', [
            'name' => 'New', 'phone' => '01755555555', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 1', 'terms' => true,
        ])->assertStatus(409)->assertJsonPath('code', 'trade_reseller_disabled');
        $this->actingAs($reseller);
        $this->getJson('/api/v1/shop/trade/reseller/catalog')->assertStatus(409);
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())->assertStatus(409);
        $this->getJson('/api/v1/shop/trade/me')
            ->assertOk()->assertJsonPath('data.settings.reseller_enabled', false);

        // Wholesale apply is not gated by the reseller switch.
        $this->postJson('/api/v1/shop/trade/wholesale/apply', [
            'name' => 'Ws', 'phone' => '01766666666', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 1', 'terms' => true,
        ])->assertCreated();

        // Model switch: dropship off, stock still works.
        $settings->set('trade_reseller_enabled', true);
        $settings->set('trade_dropship_model_enabled', false);
        $this->actingAs($reseller);
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())
            ->assertStatus(409)->assertJsonPath('code', 'trade_dropship_model_disabled');
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'order_type' => 'reseller_stock',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 1]],
        ]))->assertCreated();
        $settings->set('trade_dropship_model_enabled', true);

        // Withdrawal minimum from settings.
        $settings->set('trade_min_withdrawal', '1000');
        app(WalletService::class)->adjustWallet(
            $reseller, Money::of('1500'), 'test seed', User::factory()->create(),
        );
        $this->actingAs($reseller);
        $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01711111111',
        ])->assertStatus(409)->assertJsonPath('code', 'withdrawal_below_minimum');
        $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 1000, 'method' => 'bkash', 'account_number' => '01711111111',
        ])->assertCreated();

        // Release days 0: delivered today + verified promotes immediately.
        $settings->set('trade_earning_release_days', 0);
        $orderResponse = $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())->assertCreated();
        $order = Order::findOrFail($orderResponse->json('data.id'));
        $order->forceFill([
            'status' => OrderStatus::Delivered, 'delivered_at' => now(), 'payment_verified_at' => now(),
        ])->save();
        $wallet = app(WalletService::class);
        $wallet->recordEarningForOrder($order->load('items'));
        $this->assertSame(1, $wallet->promoteEligible());

        // Admin GET/PUT settings, audited.
        $this->actingAsRole('manager');
        $this->getJson('/api/v1/admin/trade/settings')->assertOk()
            ->assertJsonPath('data.min_withdrawal', '1000.00')
            ->assertJsonPath('data.earning_release_days', 0);
        $this->putJson('/api/v1/admin/trade/settings', ['min_withdrawal' => 700])
            ->assertOk()->assertJsonPath('data.min_withdrawal', '700.00');
        $this->assertTrue(AuditLog::where('tags', 'like', '%settings%')->exists());
    }

    public function test_notifications_on_approval_withdrawal_and_read_flow(): void
    {
        $this->postJson('/api/v1/shop/trade/reseller/apply', [
            'name' => 'Rina', 'phone' => '01711111111', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 2', 'terms' => true,
        ])->assertCreated();
        $application = TradeApplication::sole();
        $user = $application->user;

        $this->assertSame(1, TradeNotification::where('recipient_type', 'admin')
            ->where('type', 'application_submitted')->count());

        $this->actingAsRole('manager');
        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", [
            'status' => 'approved',
        ])->assertOk();
        $this->getJson('/api/v1/admin/trade/notifications')
            ->assertOk()->assertJsonPath('meta.unread', 1);
        $adminNote = TradeNotification::where('recipient_type', 'admin')->sole();
        $this->postJson("/api/v1/admin/trade/notifications/{$adminNote->id}/read")->assertOk();
        $this->getJson('/api/v1/admin/trade/notifications')->assertJsonPath('meta.unread', 0);

        // Seed balance, request + approve + pay a withdrawal.
        app(WalletService::class)->adjustWallet(
            $user, Money::of('900'), 'seed', User::factory()->create(),
        );
        $this->actingAs($user->fresh());
        $this->getJson('/api/v1/shop/trade/notifications')
            ->assertOk()->assertJsonPath('meta.unread', 1)
            ->assertJsonPath('data.0.type', 'application_approved');

        $withdrawal = $this->postJson('/api/v1/shop/trade/withdrawals', [
            'amount' => 500, 'method' => 'bkash', 'account_number' => '01711111111',
        ])->assertCreated();
        $this->assertSame(1, TradeNotification::where('recipient_type', 'admin')
            ->where('type', 'withdrawal_requested')->count());

        $this->actingAsRole('accountant'); // trade.payout
        $wid = $withdrawal->json('data.id');
        $this->postJson("/api/v1/admin/trade/withdrawals/{$wid}/review", ['action' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/trade/withdrawals/{$wid}/review", [
            'action' => 'paid', 'transaction_reference' => 'TXN123',
        ])->assertOk();

        $this->actingAs($user->fresh());
        $types = $this->getJson('/api/v1/shop/trade/notifications')->assertOk()
            ->json('data.*.type');
        $this->assertContains('withdrawal_approved', $types);
        $this->assertContains('withdrawal_paid', $types);

        $note = TradeNotification::where('user_id', $user->id)->latest('id')->first();
        $this->postJson("/api/v1/shop/trade/notifications/{$note->id}/read")->assertOk();
        $this->postJson('/api/v1/shop/trade/notifications/read-all')
            ->assertOk()->assertJsonPath('data.unread', 0);

        // Someone else's notification is a 404.
        $other = $this->approvedUser('reseller');
        $this->actingAs($other)
            ->postJson("/api/v1/shop/trade/notifications/{$note->id}/read")->assertNotFound();
    }

    public function test_reseller_available_blocks_catalog_and_order(): void
    {
        $this->variation->update(['reseller_available' => false]);
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);

        $catalog = $this->getJson('/api/v1/shop/trade/reseller/catalog')->assertOk();
        $this->assertSame([], $catalog->json('data'));

        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())
            ->assertStatus(409)->assertJsonPath('code', 'not_reseller_available');
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload([
            'order_type' => 'reseller_stock',
            'items' => [['product_variation_id' => $this->variation->id, 'quantity' => 1]],
        ]))->assertStatus(409);

        // Wholesale is unaffected.
        $wholesale = $this->approvedUser('wholesale');
        $this->actingAs($wholesale);
        $this->getJson('/api/v1/shop/trade/wholesale/catalog')
            ->assertOk()->assertJsonPath('data.0.variations.0.sku', 'TRADE-1');
    }

    public function test_bulk_reseller_price_dry_run_apply_and_only_missing(): void
    {
        $this->actingAsRole('manager');

        // Dry run is the default: 10% below supply 700 => 630, nothing written.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'percent_below_supply', 'value' => 10,
        ])->assertOk()
            ->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.matched', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.sample.0.new_reseller_price', '630.00');
        $this->assertSame('800.00', (string) $this->variation->fresh()->reseller_price);

        // Apply.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'percent_below_supply', 'value' => 10, 'dry_run' => false,
        ])->assertOk()->assertJsonPath('data.updated', 1);
        $this->assertSame('630.00', (string) $this->variation->fresh()->reseller_price);
        $this->assertTrue(AuditLog::where('tags', 'like', '%bulk_reseller_price%')->exists());

        // only_missing skips variations that already have a price.
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'fixed_below_supply', 'value' => 50, 'only_missing' => true, 'dry_run' => false,
        ])->assertOk()->assertJsonPath('data.matched', 0);
        $this->assertSame('630.00', (string) $this->variation->fresh()->reseller_price);

        // Percent below retail: 20% below 1000 => 800 for our variation
        // (the product factory's own variation is also matched, so check
        // the stored price rather than sample position).
        $this->postJson('/api/v1/admin/trade/bulk-reseller-price', [
            'mode' => 'percent_below_retail', 'value' => 20, 'dry_run' => false,
        ])->assertOk();
        $this->assertSame('800.00', (string) $this->variation->fresh()->reseller_price);
    }

    public function test_manual_wallet_adjustment_guard_permission_and_audit(): void
    {
        $reseller = $this->approvedUser('reseller');

        // Manager lacks trade.payout.
        $this->actingAsRole('manager');
        $this->postJson("/api/v1/admin/trade/members/{$reseller->id}/wallet-adjustment", [
            'amount' => 100, 'reason' => 'bonus',
        ])->assertForbidden();

        $this->actingAsRole('accountant');
        $this->postJson("/api/v1/admin/trade/members/{$reseller->id}/wallet-adjustment", [
            'amount' => -100, 'reason' => 'clawback',
        ])->assertStatus(409)->assertJsonPath('code', 'adjustment_below_zero');

        $this->postJson("/api/v1/admin/trade/members/{$reseller->id}/wallet-adjustment", [
            'amount' => 250, 'reason' => 'launch bonus',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'manual_adjustment')
            ->assertJsonPath('data.balance', '250.00');

        $this->postJson("/api/v1/admin/trade/members/{$reseller->id}/wallet-adjustment", [
            'amount' => -250, 'reason' => 'reverse bonus',
        ])->assertCreated()->assertJsonPath('data.balance', '0.00');

        $this->assertTrue(AuditLog::where('tags', 'like', '%wallet_adjustment%')->exists());
    }

    public function test_duplicate_application_blocked_by_phone_and_email(): void
    {
        $payload = [
            'name' => 'Rina', 'phone' => '01711111111', 'email' => 'rina@example.com',
            'password' => 'secret123', 'district' => 'Dhaka', 'address' => 'Road 2', 'terms' => true,
        ];
        $this->postJson('/api/v1/shop/trade/reseller/apply', $payload)->assertCreated();

        // Same phone, pending.
        $this->postJson('/api/v1/shop/trade/reseller/apply', $payload)
            ->assertStatus(422)->assertJsonPath('code', 'duplicate_application');
        // Same email, different phone.
        $this->postJson('/api/v1/shop/trade/reseller/apply', [
            ...$payload, 'phone' => '01722222222',
        ])->assertStatus(422)->assertJsonPath('code', 'duplicate_application');
        // Same person, other channel: allowed.
        $this->postJson('/api/v1/shop/trade/wholesale/apply', $payload)->assertCreated();

        // After rejection the same phone may apply again.
        $application = TradeApplication::where('type', 'reseller')->sole();
        app(TradeApplicationService::class)->review(
            $application, 'rejected', 'Incomplete documents', User::factory()->create(),
        );
        $this->postJson('/api/v1/shop/trade/reseller/apply', $payload)->assertCreated();
    }

    public function test_order_status_and_earning_notifications(): void
    {
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);
        $orderId = $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())
            ->assertCreated()->json('data.id');
        $this->assertSame(1, TradeNotification::where('recipient_type', 'admin')
            ->where('type', 'reseller_order_placed')->count());

        $order = Order::findOrFail($orderId);
        app(OrderStatusService::class)
            ->transition($order, OrderStatus::Confirmed, User::factory()->create());
        $this->assertSame(1, TradeNotification::where('user_id', $reseller->id)
            ->where('type', 'order_confirmed')->count());

        // Earning becomes available -> notified; reversal -> notified.
        $order->forceFill([
            'status' => OrderStatus::Delivered,
            'delivered_at' => now()->subDays(8),
            'payment_verified_at' => now(),
        ])->save();
        $wallet = app(WalletService::class);
        $earning = $wallet->recordEarningForOrder($order->load('items'));
        $this->assertSame(1, $wallet->promoteEligible());
        $this->assertSame(1, TradeNotification::where('user_id', $reseller->id)
            ->where('type', 'earning_available')->count());

        $wallet->reverseEarning($earning->fresh(), 'Customer returned the parcel');
        $this->assertSame(1, TradeNotification::where('user_id', $reseller->id)
            ->where('type', 'earning_reversed')->count());
    }

    public function test_dashboard_and_report_shapes(): void
    {
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);
        $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())->assertCreated();

        $this->getJson('/api/v1/shop/trade/dashboard')->assertOk()
            ->assertJsonStructure(['data' => [
                'cards' => ['total_orders', 'pending_orders', 'processing_orders', 'delivered_orders',
                    'total_sales', 'total_earnings', 'pending_earnings', 'available_balance', 'paid_withdrawals'],
                'recent_orders', 'recent_earnings', 'popular_products', 'unread_notifications', 'settings',
            ]])
            ->assertJsonPath('data.cards.total_orders', 1)
            ->assertJsonPath('data.cards.pending_orders', 1)
            ->assertJsonPath('data.popular_products.0.sku', 'TRADE-1');

        $this->getJson('/api/v1/shop/trade/report?period=7d')->assertOk()
            ->assertJsonPath('data.period', '7d')
            ->assertJsonPath('data.orders.total', 1)
            ->assertJsonStructure(['data' => ['orders', 'sales', 'earnings', 'withdrawals_paid', 'wallet']]);
        $this->getJson('/api/v1/shop/trade/report?period=banana')->assertStatus(422);

        // Admin report extensions.
        $this->actingAsRole('manager');
        $this->getJson('/api/v1/admin/trade/report')->assertOk()
            ->assertJsonStructure(['data' => ['channels', 'pending_liabilities',
                'top_resellers', 'cancelled_returned_by_channel', 'product_wise_reseller_sales']])
            ->assertJsonPath('data.top_resellers.0.user_id', $reseller->id)
            ->assertJsonPath('data.product_wise_reseller_sales.0.sku', 'TRADE-1');
    }

    public function test_member_detail_tracking_order_detail_and_request_info(): void
    {
        $reseller = $this->approvedUser('reseller');
        $this->actingAs($reseller);
        $orderId = $this->postJson('/api/v1/shop/trade/orders', $this->dropshipPayload())
            ->assertCreated()->json('data.id');

        // Own order detail; another reseller gets 404.
        $this->getJson("/api/v1/shop/trade/orders/{$orderId}")->assertOk()
            ->assertJsonPath('data.courier_name', null)
            ->assertJsonStructure(['data' => ['status_history', 'earning', 'customer']]);
        $other = $this->approvedUser('reseller');
        $this->actingAs($other)->getJson("/api/v1/shop/trade/orders/{$orderId}")->assertNotFound();

        // Admin sets tracking; reseller sees it.
        $this->actingAsRole('manager');
        $this->putJson("/api/v1/admin/trade/orders/{$orderId}/tracking", [
            'courier_name' => 'Pathao', 'tracking_id' => 'PTH-123',
        ])->assertOk()->assertJsonPath('data.tracking_id', 'PTH-123');
        $this->actingAs($reseller);
        $this->getJson("/api/v1/shop/trade/orders/{$orderId}")
            ->assertJsonPath('data.courier_name', 'Pathao')
            ->assertJsonPath('data.tracking_id', 'PTH-123');

        // Member detail.
        $this->actingAsRole('manager');
        $this->getJson("/api/v1/admin/trade/members/{$reseller->id}")->assertOk()
            ->assertJsonPath('data.user.id', $reseller->id)
            ->assertJsonPath('data.orders_summary.total', 1)
            ->assertJsonStructure(['data' => ['applications', 'recent_orders', 'earnings',
                'wallet', 'wallet_transactions', 'withdrawals', 'activity']]);

        // request_info keeps pending, stores internal notes, notifies.
        $pending = app(TradeApplicationService::class)->apply('reseller', [
            'name' => 'Pending Pete', 'phone' => '01733333333', 'password' => 'secret123',
            'district' => 'Dhaka', 'address' => 'Road 3',
        ]);
        $this->postJson("/api/v1/admin/trade/applications/{$pending->id}/review", [
            'action' => 'request_info',
            'reason' => 'Please share your Facebook page link.',
            'internal_notes' => 'Looks genuine, page missing.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.internal_notes', 'Looks genuine, page missing.');
        $this->assertSame(1, TradeNotification::where('user_id', $pending->user_id)
            ->where('type', 'application_info_requested')->count());

        // Suspend then reactivate: role flips, both notified.
        $application = TradeApplication::where('user_id', $reseller->id)->sole();
        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", [
            'action' => 'suspend', 'reason' => 'Repeated returns',
            'internal_notes' => 'Watch next orders.',
        ])->assertOk()->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.internal_notes', 'Watch next orders.');
        $this->assertFalse($reseller->fresh()->hasRole('reseller'));

        $this->postJson("/api/v1/admin/trade/applications/{$application->id}/review", [
            'action' => 'reactivate',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertTrue($reseller->fresh()->hasRole('reseller'));
        $this->assertSame(1, TradeNotification::where('user_id', $reseller->id)
            ->where('type', 'application_suspended')->count());
        $this->assertSame(1, TradeNotification::where('user_id', $reseller->id)
            ->where('type', 'application_reactivated')->count());
    }
}
