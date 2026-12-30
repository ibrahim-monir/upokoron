<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Models\ProductPriceTier;
use App\Models\ProductVariation;
use App\Services\Support\SettingsService;
use App\Support\Money;

/**
 * Trade price resolution. Server-side only: wholesale/reseller prices are
 * never sent to retail or pending users, and order placement re-resolves
 * here instead of trusting anything the browser calculated.
 *
 * A quantity tier that covers the quantity wins; otherwise the flat
 * wholesale_price / reseller_price on the variation; otherwise null, which
 * means the product is simply not offered to that channel yet.
 */
class TradePricingService
{
    public function __construct(private readonly SettingsService $settings) {}

    public function priceFor(ProductVariation $variation, string $customerType, int $quantity): ?Money
    {
        $tier = ProductPriceTier::query()
            ->where('product_variation_id', $variation->id)
            ->where('customer_type', $customerType)
            ->where('is_active', true)
            ->where('min_qty', '<=', $quantity)
            ->where(fn ($q) => $q->whereNull('max_qty')->orWhere('max_qty', '>=', $quantity))
            ->orderByDesc('min_qty')
            ->first();

        if ($tier !== null) {
            return Money::of($tier->unit_price);
        }

        // Wholesale (online) and Supply (offline) share one price: the supply
        // price is the source of truth, wholesale_price is its mirror.
        $flat = $customerType === 'wholesale'
            ? ($variation->supply_price ?? $variation->wholesale_price)
            : $variation->reseller_price;

        if ($flat === null) {
            return null;
        }

        $price = Money::of($flat);

        // Default bulk tiers (owner decision 30 Dec 2026, editable in
        // Admin > Wholesale & Resellers > Tiers): 20+ pcs 3% off, 50+ pcs
        // 5% off the synced price. A product-wise tier row above always
        // overrides these defaults.
        if ($customerType === 'wholesale') {
            $qty2 = $this->settings->int('trade_tier2_min_qty', 50);
            $qty1 = $this->settings->int('trade_tier1_min_qty', 20);
            if ($qty2 > 0 && $quantity >= $qty2) {
                $off = $this->settings->decimal('trade_tier2_percent', '5');
                return $price->times(bcsub('1', bcdiv($off, '100', 6), 6));
            }
            if ($qty1 > 0 && $quantity >= $qty1) {
                $off = $this->settings->decimal('trade_tier1_percent', '3');
                return $price->times(bcsub('1', bcdiv($off, '100', 6), 6));
            }
        }

        return $price;
    }

    /** @return array{min: Money, max: Money} selling-price bounds for a reseller line */
    public function sellingBounds(ProductVariation $variation, Money $base): array
    {
        return [
            'min' => $variation->min_selling_price !== null
                ? Money::of($variation->min_selling_price) : $base,
            'max' => $variation->max_selling_price !== null
                ? Money::of($variation->max_selling_price) : $base->times(2),
        ];
    }

    public function moq(ProductVariation $variation): int
    {
        return max(1, (int) ($variation->moq ?? 5));
    }
}
