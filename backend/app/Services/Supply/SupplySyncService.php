<?php

declare(strict_types=1);

namespace App\Services\Supply;

use App\Enums\InventoryDirection;
use App\Enums\InventoryTransactionType;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Models\StockReservation;
use App\Models\SupplySyncOperation;
use App\Services\Catalog\ProductService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\ReservationService;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shared stock between upokoron.com (retail) and the Upokoron Supply System
 * (wholesale): ONE physical pool. A vendor order reserves/deducts through
 * here and the storefront immediately sees less available stock, and the
 * reverse holds for retail orders.
 *
 * Every stock write goes through InventoryService / ReservationService, so
 * the ledger, weighted-average costing and journal entries stay exactly as
 * correct as a retail sale. Nothing here writes inventories directly.
 *
 * Writes are idempotent: the caller sends an idempotency_key, the first
 * execution stores its response in supply_sync_operations, and a retry with
 * the same key and payload replays that response instead of moving stock
 * twice. The same key with a different payload is a 409.
 */
class SupplySyncService
{
    public const SOURCE = 'supply';

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly ReservationService $reservations,
        private readonly ProductService $products,
    ) {}

    /**
     * Products changed since a timestamp (catalogue or stock), paginated.
     *
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listProducts(?string $updatedSince, ?string $status, int $page, int $perPage): array
    {
        $query = Product::query()
            ->with(['category', 'images', 'variations.inventory'])
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->when($updatedSince !== null, function (Builder $q) use ($updatedSince): void {
                // A stock-only movement does not touch products.updated_at,
                // so "changed" must include inventory movement too, or the
                // Supply System would never learn retail stock went down.
                $q->where(fn (Builder $w) => $w
                    ->where('products.updated_at', '>=', $updatedSince)
                    ->orWhereHas('inventories', fn (Builder $i) => $i->where('inventories.updated_at', '>=', $updatedSince)));
            })
            ->orderBy('products.updated_at')
            ->orderBy('products.id');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (Product $p) => $this->productPayload($p))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'server_time' => now()->toIso8601String(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function productPayload(Product $product): array
    {
        $product->loadMissing(['category', 'images', 'variations.inventory']);

        $variations = $product->variations->map(function (ProductVariation $variation): array {
            $stock = $variation->inventory;

            return [
                'variation_id' => $variation->id,
                'sku' => $variation->sku,
                'barcode' => $variation->barcode,
                'name' => $variation->displayName(),
                'is_default' => (bool) $variation->is_default,
                'is_active' => (bool) $variation->is_active,
                'retail_price' => (string) $variation->selling_price,
                'compare_at_price' => $variation->compare_at_price !== null ? (string) $variation->compare_at_price : null,
                'stock' => [
                    'quantity' => $stock !== null ? (string) $stock->quantity : '0.000',
                    'reserved' => $stock !== null ? (string) $stock->reserved_quantity : '0.000',
                    'available' => $stock !== null ? (string) $stock->available_quantity : '0.000',
                ],
            ];
        })->all();

        $default = collect($variations)->firstWhere('is_default', true) ?? ($variations[0] ?? null);

        $sum = fn (string $key): string => collect($variations)
            ->reduce(fn (Quantity $carry, array $v) => $carry->plus($v['stock'][$key]), Quantity::of('0'))
            ->value();

        return [
            'id' => $product->id,
            'sku' => $default['sku'] ?? null,
            'slug' => $product->slug,
            'name' => $product->name,
            'status' => $product->status->value,
            'is_stock_tracked' => (bool) $product->is_stock_tracked,
            'category' => $product->category !== null ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ] : null,
            'images' => $product->images->map(fn (ProductImage $image) => [
                'url' => $image->url(),
                'alt' => $image->alt,
                'is_primary' => (bool) $image->is_primary,
                'position' => (int) $image->position,
            ])->all(),
            'retail_price' => $default['retail_price'] ?? null,
            'compare_at_price' => $default['compare_at_price'] ?? null,
            'stock' => [
                'quantity' => $sum('quantity'),
                'reserved' => $sum('reserved'),
                'available' => $sum('available'),
            ],
            'variations' => $variations,
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Create or update a product as a DRAFT from the Supply System.
     *
     * Never publishes, and never derives a retail price from a wholesale
     * price: retail_price is only set when explicitly sent. Updating a
     * product that is already live is refused (409) rather than silently
     * unpublishing or editing the storefront from the wholesale side.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function upsertDraftProduct(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $existing = $this->findProductForUpsert($data);

            if ($existing !== null && $existing->status !== ProductStatus::Draft) {
                throw new BusinessRuleException(
                    'This product is already live on the website and cannot be edited from the Supply System.',
                    'product_not_draft',
                    ['product_id' => $existing->id, 'status' => $existing->status->value],
                );
            }

            $categoryId = $this->resolveCategoryId($data);

            if ($categoryId === null) {
                throw new BusinessRuleException(
                    'A valid category (category_id, category_slug or category_name) is required.',
                    'category_not_found',
                    [],
                    422,
                );
            }

            $payload = [
                'name' => $data['name'],
                'category_id' => $categoryId,
                'type' => ProductType::Simple->value,
                'status' => ProductStatus::Draft->value,
                'published_at' => null,
                'is_stock_tracked' => true,
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
            ];

            if (array_key_exists('sku', $data) && filled($data['sku'])) {
                $payload['sku'] = $data['sku'];
            }

            if (array_key_exists('retail_price', $data) && $data['retail_price'] !== null) {
                $payload['selling_price'] = (string) $data['retail_price'];
            } elseif ($existing === null) {
                // Draft with no retail price yet; Monir sets it before publish.
                $payload['selling_price'] = '0.00';
            }

            if (array_key_exists('compare_at_price', $data)) {
                $payload['compare_at_price'] = $data['compare_at_price'] !== null
                    ? (string) $data['compare_at_price'] : null;
            }

            $product = $existing !== null
                ? $this->products->update($existing, $payload)
                : $this->products->create($payload);

            if (array_key_exists('image_urls', $data)) {
                $this->syncExternalImages($product, $data['image_urls'] ?? []);
            }

            Log::info('supply_sync.product_draft_upserted', [
                'product_id' => $product->id,
                'created' => $existing === null,
            ]);

            return [
                'created' => $existing === null,
                'product' => $this->productPayload($product->fresh()),
            ];
        });
    }

    /**
     * Reserve shared stock for a wholesale order. Holds indefinitely unless
     * expires_in_minutes is sent, matching a confirmed order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function reserve(array $data, ?string $ip): array
    {
        return $this->idempotent('reserve', $data, $ip, function (SupplySyncOperation $operation) use ($data): array {
            $variation = $this->resolveVariation($data);

            $reservation = $this->reservations->reserve(
                variation: $variation,
                quantity: (string) $data['quantity'],
                expiresInMinutes: isset($data['expires_in_minutes']) ? (int) $data['expires_in_minutes'] : null,
                indefinite: ! isset($data['expires_in_minutes']),
                externalSource: self::SOURCE,
                externalReference: (string) $data['reference'],
            );

            $operation->forceFill(['product_variation_id' => $variation->id])->save();

            return $this->stockResult($variation, $data, [
                'reservation_id' => $reservation->id,
                'expires_at' => $reservation->expires_at?->toIso8601String(),
            ]);
        });
    }

    /**
     * Release a wholesale hold (order cancelled / reduced). Quantity omitted
     * releases the whole hold for that reference + variation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function release(array $data, ?string $ip): array
    {
        return $this->idempotent('release', $data, $ip, function (SupplySyncOperation $operation) use ($data): array {
            $variation = $this->resolveVariation($data);
            $operation->forceFill(['product_variation_id' => $variation->id])->save();

            $released = $this->reservations->releaseExternal(
                self::SOURCE,
                (string) $data['reference'],
                $variation,
                isset($data['quantity']) ? (string) $data['quantity'] : null,
            );

            return $this->stockResult($variation, $data, [
                'released_quantity' => $released->value(),
            ]);
        });
    }

    /**
     * Deduct shared stock for a delivered wholesale order.
     *
     * Draws against this reference's own reservation first, then unreserved
     * available stock. It can never take stock reserved by retail carts or
     * other supply orders: quantity must fit available + own reservation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function deduct(array $data, ?string $ip): array
    {
        return $this->idempotent('deduct', $data, $ip, function (SupplySyncOperation $operation) use ($data): array {
            $variation = $this->resolveVariation($data);
            $operation->forceFill(['product_variation_id' => $variation->id])->save();
            $quantity = Quantity::of((string) $data['quantity']);

            $ownReserved = $this->activeExternalReservationTotal((string) $data['reference'], $variation);
            $inventory = $this->inventory->inventoryFor($variation);
            $usable = $inventory->available()->plus($ownReserved);

            if ($usable->lessThan($quantity)) {
                throw new BusinessRuleException(
                    sprintf(
                        'Not enough stock for %s. Available %s, requested %s.',
                        $variation->sku,
                        $usable->format(),
                        $quantity->format(),
                    ),
                    'insufficient_stock',
                    [
                        'sku' => $variation->sku,
                        'product_variation_id' => $variation->id,
                        'available' => $usable->value(),
                        'requested' => $quantity->value(),
                    ],
                );
            }

            $movement = $this->inventory->issue(
                variation: $variation,
                quantity: $quantity,
                type: InventoryTransactionType::Sale,
                reference: $operation,
                counterAccount: 'cogs',
                note: $this->note($data, 'Wholesale delivery'),
                allowReserved: $ownReserved->isPositive(),
            );

            if ($ownReserved->isPositive()) {
                $consume = $ownReserved->lessThan($quantity) ? $ownReserved : $quantity;
                $this->reservations->consumeExternal(
                    self::SOURCE,
                    (string) $data['reference'],
                    $variation,
                    $consume,
                );
            }

            return $this->stockResult($variation, $data, [
                'inventory_transaction_id' => $movement->id,
                'unit_cost' => (string) $movement->unit_cost,
                'total_cost' => (string) $movement->total_cost,
            ]);
        });
    }

    /**
     * Signed stock correction (found / damaged / recount) with a reason.
     * Positive adds stock, negative removes unreserved stock only.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function adjust(array $data, ?string $ip): array
    {
        return $this->idempotent('adjust', $data, $ip, function (SupplySyncOperation $operation) use ($data): array {
            $variation = $this->resolveVariation($data);
            $operation->forceFill(['product_variation_id' => $variation->id])->save();

            $delta = (string) $data['quantity_delta'];
            $isNegative = str_starts_with(trim($delta), '-');
            $quantity = Quantity::of(ltrim(trim($delta), '+-'));

            $movement = $this->inventory->adjust(
                variation: $variation,
                quantity: $quantity,
                direction: $isNegative ? InventoryDirection::Out : InventoryDirection::In,
                type: InventoryTransactionType::Adjustment,
                reference: $operation,
                note: $this->note($data, 'Supply stock adjustment'),
            );

            return $this->stockResult($variation, $data, [
                'inventory_transaction_id' => $movement->id,
                'quantity_delta' => $delta,
            ]);
        });
    }

    /**
     * Run a write once per idempotency key, replaying the stored response
     * on retry. The operation row and the stock movement commit together.
     *
     * @param  array<string, mixed>  $data
     * @param  callable(SupplySyncOperation): array<string, mixed>  $work
     * @return array<string, mixed>
     */
    private function idempotent(string $operationName, array $data, ?string $ip, callable $work): array
    {
        $key = (string) $data['idempotency_key'];
        $hash = hash('sha256', json_encode([$operationName, $this->canonical($data)], JSON_THROW_ON_ERROR));

        $existing = SupplySyncOperation::where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($operationName, $data, $ip, $key, $hash, $work): array {
                $operation = SupplySyncOperation::create([
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                    'operation' => $operationName,
                    'reference' => (string) $data['reference'],
                    'quantity' => $data['quantity'] ?? $data['quantity_delta'] ?? null,
                    'reason' => $data['reason'] ?? null,
                    'ip_address' => $ip,
                ]);

                $result = $work($operation);
                $result['operation_id'] = $operation->id;
                $result['idempotent_replay'] = false;

                $operation->forceFill(['response' => $result])->save();

                Log::info('supply_sync.'.$operationName, [
                    'operation_id' => $operation->id,
                    'reference' => $operation->reference,
                    'product_variation_id' => $operation->product_variation_id,
                    'quantity' => $operation->quantity,
                ]);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent retry won the insert; replay its stored response.
            $winner = SupplySyncOperation::where('idempotency_key', $key)->firstOrFail();

            return $this->replay($winner, $hash);
        }
    }

    /** @return array<string, mixed> */
    private function replay(SupplySyncOperation $existing, string $hash): array
    {
        if (! hash_equals($existing->request_hash, $hash)) {
            throw new BusinessRuleException(
                'This idempotency key was already used with a different payload.',
                'idempotency_key_conflict',
                ['idempotency_key' => $existing->idempotency_key],
            );
        }

        $response = $existing->response ?? [];
        $response['idempotent_replay'] = true;

        return $response;
    }

    /** @param array<string, mixed> $data */
    private function canonical(array $data): array
    {
        unset($data['idempotency_key']);
        ksort($data);

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function resolveVariation(array $data): ProductVariation
    {
        $variation = null;

        if (! empty($data['variation_id'])) {
            $variation = ProductVariation::with('product')->find((int) $data['variation_id']);
        } elseif (! empty($data['sku'])) {
            $variation = ProductVariation::with('product')->where('sku', (string) $data['sku'])->first();
        }

        if ($variation === null) {
            throw new BusinessRuleException(
                'No product variation matches the given sku / variation_id.',
                'variation_not_found',
                ['sku' => $data['sku'] ?? null, 'variation_id' => $data['variation_id'] ?? null],
            );
        }

        return $variation;
    }

    private function activeExternalReservationTotal(string $reference, ProductVariation $variation): Quantity
    {
        $total = StockReservation::active()
            ->where('external_source', self::SOURCE)
            ->where('external_reference', $reference)
            ->where('product_variation_id', $variation->id)
            ->sum('quantity');

        return Quantity::of((string) $total);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function stockResult(ProductVariation $variation, array $data, array $extra): array
    {
        $stock = Inventory::where('product_variation_id', $variation->id)->first();

        return array_merge([
            'reference' => (string) $data['reference'],
            'variation_id' => $variation->id,
            'sku' => $variation->sku,
            'quantity' => isset($data['quantity']) ? Quantity::of((string) $data['quantity'])->value() : null,
            'stock' => [
                'quantity' => $stock !== null ? (string) $stock->quantity : '0.000',
                'reserved' => $stock !== null ? (string) $stock->reserved_quantity : '0.000',
                'available' => $stock !== null ? (string) $stock->available_quantity : '0.000',
            ],
        ], $extra);
    }

    /** @param array<string, mixed> $data */
    private function note(array $data, string $fallback): string
    {
        $note = $fallback.' ['.$data['reference'].']';

        return filled($data['reason'] ?? null) ? $note.': '.$data['reason'] : $note;
    }

    /** @param array<string, mixed> $data */
    private function findProductForUpsert(array $data): ?Product
    {
        if (! empty($data['website_product_id'])) {
            return Product::find((int) $data['website_product_id']);
        }

        if (! empty($data['sku'])) {
            $variation = ProductVariation::where('sku', (string) $data['sku'])->first();

            return $variation !== null ? Product::find($variation->product_id) : null;
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private function resolveCategoryId(array $data): ?int
    {
        if (! empty($data['category_id'])) {
            return (int) $data['category_id'];
        }

        if (! empty($data['category_slug'])) {
            return Category::where('slug', (string) $data['category_slug'])->value('id');
        }

        if (! empty($data['category_name'])) {
            return Category::where('name', (string) $data['category_name'])->value('id');
        }

        return null;
    }

    /**
     * External image URLs are stored as-is (ProductImage::url() already
     * passes full URLs through); the server does not fetch them, so there is
     * no SSRF surface here.
     *
     * @param  array<int, string>  $urls
     */
    private function syncExternalImages(Product $product, array $urls): void
    {
        $product->images()->where('path', 'like', 'http%')->delete();

        foreach (array_values($urls) as $position => $url) {
            $product->images()->create([
                'disk' => 'uploads',
                'path' => $url,
                'alt' => $product->name,
                'position' => $position,
                'is_primary' => $position === 0,
            ]);
        }
    }
}
