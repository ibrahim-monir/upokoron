<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerEarning;
use App\Models\TradeApplication;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Trade\TradeApplicationService;
use App\Services\Trade\TradeOrderService;
use App\Services\Trade\TradePricingService;
use App\Services\Trade\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Wholesale + reseller storefront API. Trade prices are only ever returned
 * to an approved account of that channel; everyone else gets a 403 here
 * and plain retail prices from the public catalogue.
 */
class TradeController extends Controller
{
    public function __construct(
        private readonly TradeApplicationService $applications,
        private readonly TradeOrderService $orders,
        private readonly TradePricingService $pricing,
        private readonly WalletService $wallet,
    ) {}

    public function apply(Request $request, string $type): JsonResponse
    {
        abort_unless(in_array($type, ['wholesale', 'reseller'], true), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'password' => [$request->user() ? 'nullable' : 'required', 'string', 'min:6', 'max:72'],
            'business_name' => ['nullable', 'string', 'max:190'],
            'business_type' => ['nullable', 'string', 'max:120'],
            'district' => ['required', 'string', 'max:120'],
            'thana' => ['nullable', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:500'],
            'payment_method' => ['nullable', Rule::in(['bkash', 'nagad', 'bank', 'cod'])],
            'payment_account' => ['nullable', 'string', 'max:60'],
            'trade_license' => ['nullable', 'string', 'max:120'],
            'nid' => ['nullable', 'string', 'max:40'],
            'facebook_url' => ['nullable', 'url', 'max:255'],
            'terms' => ['accepted'],
        ]);

        $application = $this->applications->apply($type, $data, $request->user());

        return response()->json([
            'message' => 'Application received. We will review and notify you.',
            'data' => $this->applicationPayload($application),
        ], 201);
    }

    /** The signed-in user's trade status for both channels. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'roles' => $user->getRoleNames()->all(),
            'applications' => $user->tradeApplications()->get()
                ->map(fn (TradeApplication $a): array => $this->applicationPayload($a))->all(),
            'wallet' => $user->hasRole('reseller') ? $this->wallet->summary($user->id) : null,
        ]]);
    }

    /** Approved-channel catalogue with that channel's prices only. */
    public function catalog(Request $request, string $type): JsonResponse
    {
        $this->assertApproved($request, $type);

        $products = Product::query()->published()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->string('search').'%'))
            ->with(['variations' => fn ($q) => $q->active()->with('inventory', 'priceTiers')])
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 24), 1), 60));

        return response()->json([
            'data' => collect($products->items())->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'variations' => $product->variations->map(function ($variation) use ($type): array {
                    $base = $this->pricing->priceFor($variation, $type, $this->pricing->moq($variation));
                    $bounds = $base === null ? null : $this->pricing->sellingBounds($variation, $base);

                    if ($type === 'wholesale' && ! $variation->supply_visible) {
                        return null; // online wholesale mirrors the Supply-enabled set
                    }

                    $manualTiers = $variation->priceTiers
                        ->where('customer_type', $type)->where('is_active', true)
                        ->sortBy('min_qty')->values();
                    $tiers = $manualTiers->map(fn ($tier): array => [
                        'min_qty' => $tier->min_qty,
                        'max_qty' => $tier->max_qty,
                        'unit_price' => $tier->unit_price,
                    ])->all();
                    if ($type === 'wholesale' && $base !== null && $manualTiers->isEmpty()) {
                        // Default bulk tiers, computed from the synced price.
                        $tiers = [
                            ['min_qty' => 20, 'max_qty' => 49, 'unit_price' => $this->pricing->priceFor($variation, $type, 20)?->value()],
                            ['min_qty' => 50, 'max_qty' => null, 'unit_price' => $this->pricing->priceFor($variation, $type, 50)?->value()],
                        ];
                    }

                    return [
                        'id' => $variation->id,
                        'sku' => $variation->sku,
                        'name' => $variation->displayName(),
                        'retail_price' => $variation->effectivePrice()->value(),
                        'trade_price' => $base?->value(),
                        'min_selling_price' => $bounds['min']->value() ?? null,
                        'max_selling_price' => $bounds['max']->value() ?? null,
                        'moq' => $this->pricing->moq($variation),
                        'tiers' => $tiers,
                        'available_quantity' => $variation->inventory?->available()->value() ?? '0.000',
                    ];
                })->filter(fn (?array $v): bool => $v !== null && $v['trade_price'] !== null)->values()->all(),
            ])->filter(fn (array $p): bool => $p['variations'] !== [])->values()->all(),
            'meta' => ['current_page' => $products->currentPage(), 'last_page' => $products->lastPage(), 'total' => $products->total()],
        ]);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_type' => ['required', Rule::in(['wholesale', 'reseller_stock', 'reseller_dropship'])],
            'payment_mode' => ['nullable', Rule::in(['cod', 'prepaid'])],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variation_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'ship_name' => ['required', 'string', 'max:120'],
            'ship_phone' => ['required', 'string', 'max:20'],
            'ship_address' => ['required', 'string', 'max:500'],
            'ship_area' => ['nullable', 'string', 'max:120'],
            'ship_city' => ['nullable', 'string', 'max:120'],
            'ship_district' => ['required', 'string', 'max:120'],
        ]);

        $this->assertApproved($request, $data['order_type'] === 'wholesale' ? 'wholesale' : 'reseller');

        $order = $this->orders->place(
            $data['order_type'],
            $request->user(),
            $data['items'],
            [
                'name' => $data['ship_name'],
                'phone' => $data['ship_phone'],
                'address_line1' => $data['ship_address'],
                'area' => $data['ship_area'] ?? null,
                'city' => $data['ship_city'] ?? null,
                'district' => $data['ship_district'],
            ],
            $data['payment_mode'] ?? 'cod',
            $data['idempotency_key'] ?? null,
        );

        return response()->json(['data' => $this->orderPayload($order)], 201);
    }

    public function myOrders(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('placed_by', $request->user()->id)
            ->whereIn('order_type', ['wholesale', 'reseller_stock', 'reseller_dropship'])
            ->when($request->filled('order_type'), fn ($q) => $q->where('order_type', $request->string('order_type')))
            ->with('items')
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 20), 1), 50));

        return response()->json([
            'data' => collect($orders->items())->map(fn (Order $o): array => $this->orderPayload($o))->all(),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()],
        ]);
    }

    public function cancelOrder(Request $request, Order $order): JsonResponse
    {
        $order = $this->orders->cancelOwn($order, $request->user());

        return response()->json(['data' => $this->orderPayload($order->load('items'))]);
    }

    /** Reorder payload for quick reorder: lines of a previous own order. */
    public function reorder(Request $request, Order $order): JsonResponse
    {
        abort_unless((int) $order->placed_by === $request->user()->id, 404);

        return response()->json(['data' => [
            'order_type' => $order->order_type,
            'items' => $order->items->map(fn ($item): array => [
                'product_variation_id' => $item->product_variation_id,
                'quantity' => (int) $item->quantity,
                'selling_price' => $item->customer_selling_price,
            ])->all(),
        ]]);
    }

    public function earnings(Request $request): JsonResponse
    {
        $this->assertApproved($request, 'reseller');
        $this->wallet->promoteEligible();

        return response()->json([
            'data' => ResellerEarning::where('reseller_id', $request->user()->id)
                ->with('order:id,number,status')
                ->latest('id')->limit(100)->get()
                ->map(fn (ResellerEarning $e): array => [
                    'id' => $e->id,
                    'order_number' => $e->order?->number,
                    'amount' => $e->amount,
                    'status' => $e->status,
                    'eligible_at' => $e->eligible_at?->toIso8601String(),
                    'available_at' => $e->available_at?->toIso8601String(),
                ])->all(),
            'wallet' => $this->wallet->summary($request->user()->id),
            'transactions' => WalletTransaction::where('user_id', $request->user()->id)
                ->latest('id')->limit(100)->get()
                ->map(fn (WalletTransaction $t): array => [
                    'id' => $t->id, 'type' => $t->type, 'amount' => $t->amount,
                    'note' => $t->note, 'created_at' => $t->created_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $this->assertApproved($request, 'reseller');

        return response()->json(['data' => WithdrawalRequest::where('user_id', $request->user()->id)
            ->latest('id')->limit(100)->get()
            ->map(fn (WithdrawalRequest $w): array => $this->withdrawalPayload($w))->all()]);
    }

    public function storeWithdrawal(Request $request): JsonResponse
    {
        $this->assertApproved($request, 'reseller');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:500'],
            'method' => ['required', Rule::in(['bkash', 'nagad', 'bank'])],
            'account_number' => ['required', 'string', 'max:60'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['nullable', 'string', 'max:120'],
        ]);

        $withdrawal = $this->wallet->requestWithdrawal($request->user(), $data);

        return response()->json(['data' => $this->withdrawalPayload($withdrawal)], 201);
    }

    private function assertApproved(Request $request, string $type): void
    {
        $role = $type === 'wholesale' ? 'wholesale_customer' : 'reseller';
        if (! $request->user()->hasRole($role)) {
            throw new BusinessRuleException(
                'Your '.($type === 'wholesale' ? 'wholesale' : 'reseller').' account is not approved yet.',
                'trade_not_approved',
            );
        }
    }

    /** @return array<string, mixed> */
    private function applicationPayload(TradeApplication $a): array
    {
        return [
            'id' => $a->id, 'type' => $a->type, 'status' => $a->status,
            'business_name' => $a->business_name, 'district' => $a->district,
            'rejection_reason' => $a->rejection_reason,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function orderPayload(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'order_type' => $order->order_type,
            'status' => $order->status->value,
            'payment_mode' => $order->payment_mode,
            'ship_name' => $order->ship_name,
            'ship_phone' => $order->ship_phone,
            'ship_district' => $order->ship_district,
            'subtotal' => $order->subtotal,
            'shipping_charge' => $order->shipping_charge,
            'total' => $order->total,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item): array => [
                'product_variation_id' => $item->product_variation_id,
                'product_name' => $item->product_name,
                'sku' => $item->sku,
                'quantity' => (string) $item->quantity,
                'unit_price' => $item->unit_price,
                'reseller_base_price' => $item->reseller_base_price,
                'customer_selling_price' => $item->customer_selling_price,
                'line_total' => $item->line_total,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function withdrawalPayload(WithdrawalRequest $w): array
    {
        return [
            'id' => $w->id, 'amount' => $w->amount, 'method' => $w->method,
            'account_number' => $w->account_number, 'status' => $w->status,
            'rejection_reason' => $w->rejection_reason,
            'transaction_reference' => $w->transaction_reference,
            'created_at' => $w->created_at?->toIso8601String(),
            'paid_at' => $w->paid_at?->toIso8601String(),
        ];
    }
}
