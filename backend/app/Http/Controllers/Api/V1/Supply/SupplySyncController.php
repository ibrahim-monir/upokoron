<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Supply;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Supply\SupplySyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Supply Sync API: shared stock with the Upokoron Supply System.
 *
 * Authenticated by the dedicated X-Supply-Sync-Token header
 * (EnsureSupplySyncToken), never by an admin session. See SupplySyncService
 * for the stock semantics.
 */
class SupplySyncController extends Controller
{
    public function __construct(private readonly SupplySyncService $sync) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'updated_since' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'archived'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $result = $this->sync->listProducts(
            updatedSince: $validated['updated_since'] ?? null,
            status: $validated['status'] ?? null,
            page: (int) ($validated['page'] ?? 1),
            perPage: (int) ($validated['per_page'] ?? 50),
        );

        return response()->json([
            'success' => true,
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->sync->productPayload($product),
        ]);
    }

    /** Create/update a website product as a DRAFT. Never publishes. */
    public function upsertProduct(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'website_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'sku' => ['nullable', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id', 'required_without_all:category_slug,category_name'],
            'category_slug' => ['nullable', 'string', 'max:255'],
            'category_name' => ['nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            // Explicit retail price only. There is deliberately no
            // wholesale_price field: it must never become the retail price.
            'retail_price' => ['nullable', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'image_urls' => ['nullable', 'array', 'max:12'],
            'image_urls.*' => ['url', 'max:2048'],
        ]);

        $result = $this->sync->upsertDraftProduct($validated);

        return response()->json([
            'success' => true,
            'data' => $result['product'],
        ], $result['created'] ? 201 : 200);
    }

    public function reserve(Request $request): JsonResponse
    {
        $validated = $request->validate($this->stockRules() + [
            'expires_in_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
        ]);

        return $this->stockResponse($this->sync->reserve($validated, $request->ip()));
    }

    public function release(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:128'],
            'reference' => ['required', 'string', 'max:128'],
            'sku' => ['nullable', 'string', 'max:60'],
            'variation_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->requireVariationIdentifier($request);

        return $this->stockResponse($this->sync->release($validated, $request->ip()));
    }

    public function deduct(Request $request): JsonResponse
    {
        $validated = $request->validate($this->stockRules());

        return $this->stockResponse($this->sync->deduct($validated, $request->ip()));
    }

    public function adjust(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:128'],
            'reference' => ['required', 'string', 'max:128'],
            'sku' => ['nullable', 'string', 'max:60'],
            'variation_id' => ['nullable', 'integer'],
            'quantity_delta' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $this->requireVariationIdentifier($request);

        return $this->stockResponse($this->sync->adjust($validated, $request->ip()));
    }

    /** @return array<string, mixed> */
    private function stockRules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:128'],
            'reference' => ['required', 'string', 'max:128'],
            'sku' => ['nullable', 'string', 'max:60', 'required_without:variation_id'],
            'variation_id' => ['nullable', 'integer', 'required_without:sku'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function requireVariationIdentifier(Request $request): void
    {
        if (! $request->filled('sku') && ! $request->filled('variation_id')) {
            abort(response()->json([
                'message' => 'Either sku or variation_id is required.',
                'code' => 'variation_identifier_required',
            ], 422));
        }
    }

    /** @param array<string, mixed> $result */
    private function stockResponse(array $result): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
