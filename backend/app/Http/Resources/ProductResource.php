<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Product;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_featured' => $this->is_featured,
            'free_shipping' => (bool) $this->free_shipping,
            'shipping_class_id' => $this->shipping_class_id,
            'video_url' => $this->video_url,
            'is_stock_tracked' => $this->is_stock_tracked,
            'published_at' => $this->published_at?->toIso8601String(),

            'short_description' => $this->short_description,
            'short_description_style' => $this->short_description_style,
            'description' => $this->when(
                $request->routeIs('*.show'),
                fn () => $this->description,
            ),

            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'name' => $this->category?->name,
                'slug' => $this->category?->slug,
            ]),
            // Every shelf it sits on, primary first. The pivot holds only the
            // extras, so the listing puts the two together rather than showing
            // a product filed in four places as filed in one.
            'categories' => $this->whenLoaded('categories', fn () => collect([$this->category])
                ->concat($this->categories)
                ->filter()
                ->unique('id')
                ->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                ])->values()),

            'brand' => $this->whenLoaded('brand', fn () => $this->brand === null ? null : [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ]),
            'unit' => $this->whenLoaded('unit', fn () => $this->unit === null ? null : [
                'id' => $this->unit->id,
                'name' => $this->unit->name,
                'short_name' => $this->unit->short_name,
                'allow_decimal' => $this->unit->allow_decimal,
            ]),
            'additional_categories' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]),
            ),

            'weight' => $this->weight,
            'dimensions' => $this->when(
                $this->length !== null || $this->width !== null || $this->height !== null,
                fn () => ['length' => $this->length, 'width' => $this->width, 'height' => $this->height],
            ),
            'warranty' => $this->warranty,
            'additional_info' => $this->additional_info ?? [],

            'seo' => $this->when($request->routeIs('*.show'), fn () => [
                'meta_title' => $this->meta_title,
                'meta_description' => $this->meta_description,
                'meta_keywords' => $this->meta_keywords,
                'canonical_url' => $this->canonical_url,
            ]),

            'primary_image' => $this->whenLoaded(
                'primaryImage',
                fn () => $this->primaryImage?->url(),
            ),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->url(),
                'alt' => $i->alt,
                'position' => $i->position,
                'is_primary' => $i->is_primary,
            ])),

            /*
             * Present only on the list, where the controller adds the
             * aggregates. Keyed off the attribute actually being there
             * rather than off the route, so a caller that does not ask for
             * the sums does not get a block of zeroes that reads like real
             * data meaning "nothing in stock".
             */
            'stock' => $this->when(
                array_key_exists('stock_on_hand', $this->getAttributes()),
                fn (): array => [
                    'tracked' => (bool) $this->is_stock_tracked,
                    'on_hand' => Quantity::of((string) ($this->stock_on_hand ?? '0'))->value(),
                    'available' => Quantity::of((string) ($this->stock_available ?? '0'))->value(),
                    'value' => Money::of((string) ($this->stock_value ?? '0'))->value(),
                    'is_low' => (bool) $this->has_low_stock,
                    // Untracked products are never out of stock: a
                    // made-to-order item has no stock row and can always be
                    // sold. Flagging it red would be a standing false alarm.
                    'is_out' => (bool) $this->is_stock_tracked
                        && (float) ($this->stock_available ?? 0) <= 0,
                ],
            ),

            // List only: unit cost behind the cost/profit column, or null
            // when the product has no known cost yet.
            'unit_cost' => $this->when(
                array_key_exists('list_unit_cost', $this->getAttributes()),
                fn () => $this->list_unit_cost === null ? null : Money::of((string) $this->list_unit_cost)->value(),
            ),

            'variations_count' => $this->whenCounted('variations'),
            'default_variation' => $this->whenLoaded(
                'defaultVariation',
                fn () => $this->defaultVariation === null
                    ? null
                    : new ProductVariationResource($this->defaultVariation),
            ),
            'variations' => ProductVariationResource::collection($this->whenLoaded('variations')),

            // Ids only -- the admin form matches them against the product
            // list it is already searching.
            'paired_product_ids' => $this->whenLoaded(
                'pairedProducts',
                fn () => $this->pairedProducts->pluck('id'),
            ),

            'specifications' => $this->whenLoaded('attributeValues', fn () => $this->attributeValues
                ->groupBy(fn ($v) => $v->attribute->name)
                ->map(fn ($values) => $values->pluck('value'))),

            'sold_count' => $this->sold_count,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
