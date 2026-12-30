<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Models\ProductPriceTier;
use App\Models\ProductVariation;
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

        return $flat === null ? null : Money::of($flat);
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
