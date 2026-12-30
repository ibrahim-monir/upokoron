<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Exceptions\BusinessRuleException;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Support\LocalDateTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Creates and updates products together with their variations.
 *
 * The rule that shapes this whole class: EVERY product ends up with at least
 * one variation row, including simple ones. Inventory, order items, and
 * purchase items all reference a variation, so guaranteeing one exists removes
 * a null check from every module that follows.
 */
class ProductService
{
    public function __construct(
        private readonly VariationGenerator $generator,
        private readonly SkuGenerator $skus,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $product = Product::create($this->productAttributes($data) + ['created_by' => Auth::id()]);

            $this->syncCategories($product, $data);
            $this->syncPairings($product, $data);
            $this->syncSpecs($product, $data);
            $this->syncVariations($product, $data);

            return $this->loaded($product);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $product->update($this->productAttributes($data, $product));

            $this->syncCategories($product, $data);
            $this->syncPairings($product, $data);
            $this->syncSpecs($product, $data);
            $this->syncVariations($product->refresh(), $data);

            return $this->loaded($product);
        });
    }

    /**
     * Copy a product, everything about it except its history.
     *
     * What a duplicate is FOR is starting the next product from this one:
     * same brand, same specs, same photographs, one field different. So the
     * description of the goods is copied in full, and every trace of trading
     * is left behind -- stock, sales, ratings, reviews, the cost the last
     * purchase came in at. A copy that inherited a rating of 4.8 from 200
     * reviews it never earned would be a lie told by a convenience feature.
     *
     * It lands as a DRAFT, never live. The whole point is that it is about to
     * be edited, and a half-edited clone of a real product appearing on the
     * storefront -- at the original's price, under a name ending in "(Copy)"
     * -- is the obvious way for this feature to embarrass a shop.
     */
    public function duplicate(Product $product, ?string $name = null): Product
    {
        return DB::transaction(function () use ($product, $name): Product {
            // load, not loadMissing: a product arriving here with variations
            // already loaded would keep that copy -- and it would be the one
            // without attributeValues, which lazy loading is disabled to
            // catch rather than paper over.
            $product->load(['categories', 'images', 'attributeValues', 'pairedProducts']);

            $copy = $product->replicate([
                // Regenerated from the new name by HasSlug.
                'slug',
                // Trading history. None of it belongs to a product that has
                // never been sold.
                'view_count', 'sold_count', 'rating_avg', 'rating_count',
                'published_at', 'created_by',
            ]);

            $copy->name = filled($name) ? $name : $product->name.' (Copy)';
            $copy->slug = null;
            $copy->status = ProductStatus::Draft;

            // Two identical products in the featured row is a mistake nobody
            // meant to make; the copy can be featured again on purpose.
            $copy->is_featured = false;
            $copy->published_at = null;
            $copy->created_by = Auth::id();
            $copy->save();

            $copy->categories()->sync($product->categories->pluck('id')->all());

            $copy->pairedProducts()->sync(
                $product->pairedProducts
                    ->mapWithKeys(fn (Product $p) => [$p->id => ['position' => $p->pivot->position]])
                    ->all(),
            );

            $copy->attributeValues()->sync(
                $product->attributeValues
                    ->mapWithKeys(fn (AttributeValue $v) => [$v->id => ['attribute_id' => $v->pivot->attribute_id]])
                    ->all(),
            );

            $images = $this->copyImages($product, $copy);

            $this->copyVariations($product, $copy, $images);

            return $this->loaded($copy);
        });
    }

    /**
     * The photographs, as rows pointing at the same files.
     *
     * No file is copied: two rows naming one path is exactly what already
     * happens when the same library image is attached to two products, and
     * ProductImageService::delete only removes a file once no row still
     * refers to it.
     *
     * @return array<int, int>  old image id => new image id, for the
     *                          variation thumbnails that point at them
     */
    private function copyImages(Product $product, Product $copy): array
    {
        $map = [];

        foreach ($product->images as $image) {
            $new = $image->replicate(['product_id']);
            $new->product_id = $copy->id;
            $new->save();

            $map[$image->id] = $new->id;
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $imageMap
     */
    private function copyVariations(Product $product, Product $copy, array $imageMap): void
    {
        $takenSkus = [];

        $variations = $product->variations()
            ->withTrashed()
            ->with('attributeValues')
            ->orderBy('position')
            ->get();

        foreach ($variations as $variation) {
            // A variation deleted from the original is not part of what is
            // being copied -- it is part of what was undone. Loaded with the
            // trashed ones only so this can leave them out on purpose rather
            // than by not thinking about them.
            if ($variation->trashed()) {
                continue;
            }

            $labels = $variation->attributeValues->pluck('value')->all();

            $new = $variation->replicate([
                // Both are unique columns, and both name a thing in the real
                // world rather than a description of one. A barcode is
                // printed on a box; the copy is not that box.
                'sku', 'barcode',
                // What the ORIGINAL last cost to buy in. The copy has never
                // been purchased, and carrying this over would put an
                // invented cost into the first margin report that reads it.
                'last_purchase_price',
                'product_id',
            ]);

            $sku = $this->skus->generate($copy, $labels, $takenSkus);
            $takenSkus[] = $sku;

            $new->product_id = $copy->id;
            $new->sku = $sku;
            $new->barcode = null;
            $new->last_purchase_price = null;
            $new->image_id = $imageMap[$variation->image_id] ?? null;
            $new->save();

            // attribute_id rides on the pivot as well as on the value, so the
            // variation's options can be read per attribute without a join
            // back to attribute_values. Copied from the pivot rather than
            // from the value, so it stays whatever the original recorded.
            $new->attributeValues()->attach(
                $variation->attributeValues
                    ->mapWithKeys(fn (AttributeValue $v) => [
                        $v->id => ['attribute_id' => $v->pivot->attribute_id ?? $v->attribute_id],
                    ])
                    ->all(),
            );
        }
    }

    /**
     * Reconcile the variation set with what was submitted.
     *
     * Variations that disappear from the selection are DEACTIVATED and
     * soft-deleted, never hard-deleted. By Phase 8 they will be referenced by
     * order items and inventory ledger rows, and removing the row would orphan
     * a customer's order history. Soft-deleting also keeps the SKU reserved,
     * so re-adding the same combination later restores the original row rather
     * than colliding with it.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncVariations(Product $product, array $data): void
    {
        $type = $product->type;

        if ($type === ProductType::Simple) {
            $this->syncSimpleVariation($product, $data);

            return;
        }

        $this->syncVariableVariations($product, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncSimpleVariation(Product $product, array $data): void
    {
        $existing = ProductVariation::withTrashed()
            ->where('product_id', $product->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $attributes = [
            'selling_price' => $data['selling_price'] ?? $existing->first()?->selling_price ?? '0.00',
            'compare_at_price' => $data['compare_at_price'] ?? null,
            'special_price' => $data['special_price'] ?? null,
            'special_starts_at' => LocalDateTime::toUtc($data['special_starts_at'] ?? null),
            'special_ends_at' => LocalDateTime::toUtc($data['special_ends_at'] ?? null),
            'barcode' => $data['barcode'] ?? null,
            'weight' => $data['weight'] ?? null,
            'cost_price' => array_key_exists('cost_price', $data) ? $data['cost_price'] : $existing->first()?->cost_price,
            'supply_price' => array_key_exists('supply_price', $data) ? $data['supply_price'] : ($data['wholesale_price'] ?? $existing->first()?->supply_price ?? $existing->first()?->wholesale_price),
            'supply_visible' => array_key_exists('supply_visible', $data) && $data['supply_visible'] !== null ? (bool) $data['supply_visible'] : ($existing->first()?->supply_visible ?? false),
            'wholesale_price' => array_key_exists('wholesale_price', $data) ? $data['wholesale_price'] : ($data['supply_price'] ?? $existing->first()?->wholesale_price ?? $existing->first()?->supply_price),
            'reseller_price' => array_key_exists('reseller_price', $data) ? $data['reseller_price'] : $existing->first()?->reseller_price,
            'reseller_available' => array_key_exists('reseller_available', $data) && $data['reseller_available'] !== null ? (bool) $data['reseller_available'] : ($existing->first()?->reseller_available ?? true),
            'min_selling_price' => array_key_exists('min_selling_price', $data) ? $data['min_selling_price'] : $existing->first()?->min_selling_price,
            'max_selling_price' => array_key_exists('max_selling_price', $data) ? $data['max_selling_price'] : $existing->first()?->max_selling_price,
            'moq' => $data['moq'] ?? $existing->first()?->moq ?? 5,
            'is_default' => true,
            'is_active' => true,
            'position' => 0,
        ];

        $primary = $existing->first();

        if ($primary === null) {
            $product->variations()->create($attributes + [
                'sku' => filled($data['sku'] ?? null)
                    ? $data['sku']
                    : $this->skus->generate($product),
            ]);
        } else {
            if ($primary->trashed()) {
                $primary->restore();
            }

            if (filled($data['sku'] ?? null)) {
                $attributes['sku'] = $data['sku'];
            }

            $primary->update($attributes);
            $primary->attributeValues()->detach();
        }

        // A product converted from variable to simple keeps exactly one live
        // variation; the rest are retired but retained for history.
        $existing->skip(1)->each(function (ProductVariation $variation): void {
            $variation->update(['is_active' => false, 'is_default' => false]);

            if (! $variation->trashed()) {
                $variation->delete();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncVariableVariations(Product $product, array $data): void
    {
        /** @var array<int, array<int, int>> $selection */
        $selection = $data['attributes'] ?? [];

        $values = $this->generator->resolveValues($selection);
        $combinations = $this->generator->combinations($selection);

        if ($combinations === []) {
            throw new BusinessRuleException(
                'A variable product needs at least one attribute with a value selected.',
                'no_variant_attributes',
            );
        }

        $existing = ProductVariation::withTrashed()
            ->with('attributeValues')
            ->where('product_id', $product->id)
            ->get()
            ->keyBy(fn (ProductVariation $v) => $this->generator->key(
                $v->attributeValues->mapWithKeys(
                    fn ($value) => [(int) $value->pivot->attribute_id => (int) $value->id]
                )->all()
            ));

        $overrides = collect($data['variations'] ?? [])->keyBy('key');

        $keptKeys = [];
        $takenSkus = [];

        // Position comes from the loop index rather than a counter: an earlier
        // version incremented it after a `continue`, so every newly created
        // variation was left at position 0 and flagged as the default.
        foreach ($combinations as $position => $combination) {
            $key = $this->generator->key($combination);
            $keptKeys[] = $key;

            $override = $overrides->get($key, []);
            $labels = $this->generator->labels($combination, $values);

            /*
             * Product-level values are the starting point for every
             * variation, and an override replaces one.
             *
             * The offer fields used to be the exception: selling price and
             * weight fell back to the product, while the special price only
             * ever came from an override. So a shop that set an offer on a
             * variable product got a product with no offer at all -- no
             * error, no warning, just the normal price everywhere. The form
             * says "each variation can override it", and now that is true of
             * all of them rather than only some.
             */
            $attributes = [
                'name' => implode(' / ', $labels),
                'selling_price' => $override['selling_price'] ?? $data['selling_price'] ?? '0.00',
                'compare_at_price' => $override['compare_at_price'] ?? $data['compare_at_price'] ?? null,
                'special_price' => $override['special_price'] ?? $data['special_price'] ?? null,
                'special_starts_at' => LocalDateTime::toUtc($override['special_starts_at'] ?? $data['special_starts_at'] ?? null),
                'special_ends_at' => LocalDateTime::toUtc($override['special_ends_at'] ?? $data['special_ends_at'] ?? null),
                'barcode' => $override['barcode'] ?? null,
                'weight' => $override['weight'] ?? $data['weight'] ?? null,
                'cost_price' => $override['cost_price'] ?? (array_key_exists('cost_price', $data) ? $data['cost_price'] : ($existing->get($key)?->cost_price)),
                'supply_price' => $override['supply_price'] ?? $override['wholesale_price'] ?? $data['supply_price'] ?? $data['wholesale_price'] ?? $existing->get($key)?->supply_price ?? $existing->get($key)?->wholesale_price,
                'supply_visible' => isset($override['supply_visible']) ? (bool) $override['supply_visible'] : (array_key_exists('supply_visible', $data) && $data['supply_visible'] !== null ? (bool) $data['supply_visible'] : ($existing->get($key)?->supply_visible ?? false)),
                'wholesale_price' => $override['wholesale_price'] ?? $override['supply_price'] ?? $data['wholesale_price'] ?? $data['supply_price'] ?? $existing->get($key)?->wholesale_price ?? $existing->get($key)?->supply_price,
                'reseller_price' => $override['reseller_price'] ?? (array_key_exists('reseller_price', $data) ? $data['reseller_price'] : ($existing->get($key)?->reseller_price)),
                'reseller_available' => isset($override['reseller_available']) ? (bool) $override['reseller_available'] : (array_key_exists('reseller_available', $data) && $data['reseller_available'] !== null ? (bool) $data['reseller_available'] : ($existing->get($key)?->reseller_available ?? true)),
                'min_selling_price' => $override['min_selling_price'] ?? (array_key_exists('min_selling_price', $data) ? $data['min_selling_price'] : ($existing->get($key)?->min_selling_price)),
                'max_selling_price' => $override['max_selling_price'] ?? (array_key_exists('max_selling_price', $data) ? $data['max_selling_price'] : ($existing->get($key)?->max_selling_price)),
                'moq' => $override['moq'] ?? $data['moq'] ?? $existing->get($key)?->moq ?? 5,
                'is_default' => $position === 0,
                'is_active' => $override['is_active'] ?? true,
                'position' => $position,
            ];

            $variation = $existing->get($key);

            if ($variation === null) {
                $sku = filled($override['sku'] ?? null)
                    ? $override['sku']
                    : $this->skus->generate($product, $labels, $takenSkus);

                $takenSkus[] = $sku;

                $variation = $product->variations()->create($attributes + ['sku' => $sku]);

                $variation->attributeValues()->attach(
                    collect($combination)->mapWithKeys(
                        fn (int $valueId, int $attributeId) => [$valueId => ['attribute_id' => $attributeId]]
                    )->all()
                );

                continue;
            }

            // Reappeared after being removed: bring the original row back so
            // its stock ledger and order history stay attached to it.
            if ($variation->trashed()) {
                $variation->restore();
            }

            if (filled($override['sku'] ?? null)) {
                $attributes['sku'] = $override['sku'];
            }

            $variation->update($attributes);
        }

        $existing->reject(fn ($v, string $key) => in_array($key, $keptKeys, true))
            ->each(function (ProductVariation $variation): void {
                $variation->update(['is_active' => false, 'is_default' => false]);

                if (! $variation->trashed()) {
                    $variation->delete();
                }
            });

        $this->ensureExactlyOneDefault($product);
    }

    /**
     * Exactly one live variation must be the default, or the storefront has
     * nothing to price a product card against.
     */
    private function ensureExactlyOneDefault(Product $product): void
    {
        $live = $product->variations()->active()->orderBy('position')->get();

        if ($live->isEmpty()) {
            throw new BusinessRuleException(
                'A product must keep at least one active variation.',
                'no_active_variation',
            );
        }

        $product->variations()->whereKeyNot($live->first()->id)->update(['is_default' => false]);
        $live->first()->update(['is_default' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function productAttributes(array $data, ?Product $product = null): array
    {
        $attributes = collect($data)->only([
            'name', 'slug', 'category_id', 'brand_id', 'unit_id', 'type',
            'short_description', 'short_description_style', 'description', 'is_stock_tracked',
            'status', 'is_featured', 'free_shipping', 'shipping_class_id', 'video_url', 'published_at',
            'weight', 'length', 'width', 'height', 'warranty', 'additional_info',
            'meta_title', 'meta_description', 'meta_keywords', 'canonical_url',
        ])->all();

        // The admin form submits a bare wall-clock string with no timezone
        // of its own. Read as UTC (Carbon's default), it drifts by whatever
        // offset the admin's own browser happens to be in -- every edit of
        // an already-published product pushed its publish date further into
        // the future until the storefront quietly 404'd it. Converted here,
        // from the shop's own timezone, exactly once.
        if (array_key_exists('published_at', $attributes)) {
            $attributes['published_at'] = LocalDateTime::toUtc($attributes['published_at']);
        }

        // Publishing without an explicit date means "now", so a product does
        // not sit invisible because nobody filled the field in.
        if (($attributes['status'] ?? null) === 'active'
            && blank($attributes['published_at'] ?? null)
            && $product?->published_at === null) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * The accessories picked for this product.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncPairings(Product $product, array $data): void
    {
        if (! array_key_exists('paired_product_ids', $data)) {
            return;
        }

        // A product paired with itself would offer the shopper the page they
        // are already on.
        $ids = collect($data['paired_product_ids'] ?? [])
            ->reject(fn ($id) => (int) $id === $product->id)
            ->unique()
            ->values();

        // The order they were sent in is the order the storefront shows them.
        $product->pairedProducts()->sync(
            $ids->mapWithKeys(fn ($id, $index) => [$id => ['position' => $index]])->all(),
        );
    }

    private function syncCategories(Product $product, array $data): void
    {
        if (! array_key_exists('category_ids', $data)) {
            return;
        }

        // The primary category lives on the product row; the pivot holds only
        // the extras, so it is never double-counted in a category listing.
        $extra = collect($data['category_ids'] ?? [])
            ->reject(fn ($id) => (int) $id === (int) $product->category_id)
            ->unique()
            ->all();

        $product->categories()->sync($extra);
    }

    /**
     * Descriptive, non-variant attributes.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncSpecs(Product $product, array $data): void
    {
        if (! array_key_exists('specifications', $data)) {
            return;
        }

        $values = collect($data['specifications'] ?? [])->flatten()->unique();

        if ($values->isEmpty()) {
            $product->attributeValues()->detach();

            return;
        }

        $resolved = AttributeValue::whereIn('id', $values)->get();

        $product->attributeValues()->sync(
            $resolved->mapWithKeys(fn ($v) => [$v->id => ['attribute_id' => $v->attribute_id]])->all()
        );
    }

    private function loaded(Product $product): Product
    {
        return $product->fresh([
            'category', 'brand', 'unit', 'categories', 'images',
            'variations.attributeValues.attribute',
            'attributeValues.attribute',
        ]);
    }

    /**
     * @return Collection<int, ProductVariation>
     */
    public function activeVariations(Product $product): Collection
    {
        return $product->variations()->active()->orderBy('position')->get();
    }
}
