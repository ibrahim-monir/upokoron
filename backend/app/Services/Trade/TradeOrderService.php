<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\SendOrderNotifications;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariation;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\Inventory\ReservationService;
use App\Services\Shipping\ShippingService;
use App\Services\Support\DocumentNumberService;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Wholesale / reseller orders on the shared orders table and shared stock.
 *
 * Prices are resolved here from the catalogue (tier, then flat trade
 * price); the browser only states variation, quantity, and -- for a
 * dropship line -- the price the end customer agreed, which is validated
 * against the product's min/max bounds. Stock is held through the same
 * ReservationService retail checkout uses, so channels cannot oversell
 * each other.
 */
class TradeOrderService
{
    public const WHOLESALE_MIN_SUBTOTAL = '3000';

    public function __construct(
        private readonly TradePricingService $pricing,
        private readonly ReservationService $reservations,
        private readonly ShippingService $shipping,
        private readonly DocumentNumberService $numbers,
    ) {}

    /**
     * @param  array<int, array{product_variation_id: int, quantity: int, selling_price?: mixed}>  $lines
     * @param  array{name: string, phone: string, address_line1: string, area?: ?string, city?: ?string, district: string}  $ship
     */
    public function place(string $orderType, User $user, array $lines, array $ship, string $paymentMode = 'cod', ?string $idempotencyKey = null): Order
    {
        if ($idempotencyKey !== null && ($existing = Order::where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }

        $customerType = $orderType === 'wholesale' ? 'wholesale' : 'reseller';
        $priced = [];
        $subtotal = Money::zero();       // what the channel pays us for goods
        $customerSubtotal = Money::zero(); // dropship: what the end customer pays

        foreach ($lines as $line) {
            $variation = ProductVariation::with('product')->active()
                ->find($line['product_variation_id']);
            if ($variation === null) {
                throw new BusinessRuleException('A product in this order is unavailable.', 'variation_unavailable');
            }
            $quantity = (int) $line['quantity'];

            if ($orderType === 'wholesale' && ! $variation->supply_visible) {
                throw new BusinessRuleException(
                    "{$variation->sku} is not enabled for wholesale.",
                    'not_wholesale_enabled',
                    ['sku' => $variation->sku],
                );
            }

            if ($orderType === 'wholesale' && $quantity < $this->pricing->moq($variation)) {
                throw new BusinessRuleException(
                    "Minimum order quantity for {$variation->sku} is {$this->pricing->moq($variation)}.",
                    'below_moq',
                    ['sku' => $variation->sku, 'moq' => $this->pricing->moq($variation)],
                );
            }

            $base = $this->pricing->priceFor($variation, $customerType, $quantity);
            if ($base === null) {
                throw new BusinessRuleException(
                    "{$variation->sku} has no {$customerType} price yet.",
                    'trade_price_missing',
                    ['sku' => $variation->sku],
                );
            }

            $selling = null;
            if ($orderType === 'reseller_dropship') {
                $selling = isset($line['selling_price']) ? Money::of($line['selling_price']) : $base;
                $bounds = $this->pricing->sellingBounds($variation, $base);
                if ($selling->lessThan($bounds['min']) || $selling->greaterThan($bounds['max'])) {
                    throw new BusinessRuleException(
                        "Selling price for {$variation->sku} must be between {$bounds['min']->value()} and {$bounds['max']->value()}.",
                        'selling_price_out_of_bounds',
                        ['sku' => $variation->sku, 'min' => $bounds['min']->value(), 'max' => $bounds['max']->value()],
                    );
                }
                $customerSubtotal = $customerSubtotal->plus($selling->times($quantity));
            }

            $subtotal = $subtotal->plus($base->times($quantity));
            $priced[] = compact('variation', 'quantity', 'base', 'selling');
        }

        if ($orderType === 'wholesale' && $subtotal->lessThan(Money::of(self::WHOLESALE_MIN_SUBTOTAL))) {
            throw new BusinessRuleException('Wholesale minimum order is ৳3,000.', 'below_wholesale_minimum');
        }

        // Delivery charge is always separate and priced from the address
        // district, cheapest active rate in that zone.
        $zone = $this->shipping->zoneFor($ship['district'], $ship['city'] ?? null);
        $rate = ShippingRate::where('shipping_zone_id', $zone->id)->active()
            ->orderBy('position')->orderBy('id')->first();
        $delivery = $rate === null ? Money::zero()
            : $this->shipping->chargeForRate($rate, $subtotal, requiresCod: $paymentMode === 'cod');

        // Dropship total is what the end customer hands the courier
        // (selling prices + delivery); other channels pay base + delivery.
        $total = ($orderType === 'reseller_dropship' ? $customerSubtotal : $subtotal)->plus($delivery);

        return DB::transaction(function () use ($orderType, $user, $priced, $ship, $paymentMode, $idempotencyKey, $subtotal, $delivery, $total, $zone, $rate): Order {
            $order = new Order;
            $order->forceFill([
                'number' => $this->numbers->next('order'),
                'customer_id' => $user->customer?->id,
                'order_type' => $orderType,
                'reseller_id' => str_starts_with($orderType, 'reseller') ? $user->id : null,
                'payment_mode' => $paymentMode,
                'delivery_charge_bearer' => 'customer',
                'idempotency_key' => $idempotencyKey,
                'status' => OrderStatus::Pending,
                'payment_status' => PaymentStatus::Unpaid,
                'ship_name' => $ship['name'],
                'ship_phone' => $ship['phone'],
                'ship_address_line1' => $ship['address_line1'],
                'ship_area' => $ship['area'] ?? null,
                'ship_city' => $ship['city'] ?? $ship['district'],
                'ship_district' => $ship['district'],
                'ship_country' => 'BD',
                'shipping_zone_id' => $zone->id,
                'shipping_rate_id' => $rate?->id,
                'shipping_method_name' => $rate?->name,
                'subtotal' => $subtotal->value(),
                'shipping_charge' => $delivery->value(),
                'total' => $total->value(),
                'placed_at' => now(),
                'placed_by' => $user->id,
            ])->save();

            foreach ($priced as $line) {
                $variation = $line['variation'];
                $unitPrice = $line['selling'] ?? $line['base'];

                $item = new OrderItem;
                $item->forceFill([
                    'order_id' => $order->id,
                    'product_variation_id' => $variation->id,
                    'product_name' => $variation->product?->name ?? $variation->sku,
                    'variation_name' => $variation->displayName() ?: null,
                    'sku' => $variation->sku,
                    'quantity' => $line['quantity'],
                    'list_price' => $variation->selling_price,
                    'unit_price' => $unitPrice->value(),
                    'line_total' => $unitPrice->times($line['quantity'])->value(),
                    'reseller_base_price' => $orderType === 'reseller_dropship' ? $line['base']->value() : null,
                    'customer_selling_price' => $line['selling']?->value(),
                ])->save();

                $this->reservations->reserve(
                    $variation, Quantity::of((string) $line['quantity']),
                    orderId: $order->id, indefinite: true,
                );
            }

            $history = new OrderStatusHistory;
            $history->forceFill([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => OrderStatus::Pending,
                'note' => ucfirst(str_replace('_', ' ', $orderType)).' order placed',
                'user_id' => $user->id,
                'created_at' => now(),
            ])->save();

            SendOrderNotifications::dispatch($order->id, 'placed');

            return $order->refresh()->load('items');
        });
    }

    /** Owner cancels before shipping; the reservation hold is released. */
    public function cancelOwn(Order $order, User $user): Order
    {
        if ((int) $order->placed_by !== $user->id) {
            throw new BusinessRuleException('This order is not yours.', 'not_your_order');
        }
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::OnHold, OrderStatus::Confirmed], true)) {
            throw new BusinessRuleException('This order can no longer be cancelled.', 'cannot_cancel');
        }

        return DB::transaction(function () use ($order, $user): Order {
            $this->reservations->releaseForOrder($order->id);
            $from = $order->status;
            $order->forceFill(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()])->save();

            $history = new OrderStatusHistory;
            $history->forceFill([
                'order_id' => $order->id,
                'from_status' => $from,
                'to_status' => OrderStatus::Cancelled,
                'note' => 'Cancelled by account holder',
                'user_id' => $user->id,
                'created_at' => now(),
            ])->save();

            return $order->refresh();
        });
    }
}
