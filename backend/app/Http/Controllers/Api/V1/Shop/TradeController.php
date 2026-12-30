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
use Illuminate\Support\Facades\DB;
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

    /** The approved channel's own profile (reseller/wholesale panel). */
    public function profile(Request $request, string $type): JsonResponse
    {
        $this->assertApproved($request, $type);

        return response()->json(['data' => $this->profilePayload($request, $type)]);
    }

    /**
     * Update editable profile fields. Email is the login identity and
     * status/roles are admin-controlled, so neither is accepted here.
     */
    public function updateProfile(Request $request, string $type): JsonResponse
    {
        $this->assertApproved($request, $type);
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($user->id)],
            'business_name' => ['nullable', 'string', 'max:190'],
            'business_type' => ['nullable', 'string', 'max:120'],
            'district' => ['required', 'string', 'max:120'],
            'thana' => ['nullable', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:500'],
            'facebook_url' => ['nullable', 'url', 'max:255'],
            'nid' => ['nullable', 'string', 'max:40'],
            'trade_license' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['nullable', Rule::in(['bkash', 'nagad', 'bank', 'cod'])],
            'payment_account' => ['nullable', 'string', 'max:60'],
        ]);

        $application = $this->channelApplication($request, $type);

        DB::transaction(function () use ($user, $application, $data, $type): void {
            $user->forceFill(['name' => $data['name'], 'phone' => $data['phone']])->save();

            $editable = ['business_name', 'business_type', 'district', 'thana', 'address', 'facebook_url'];
            $editable[] = $type === 'reseller' ? 'nid' : 'trade_license';
            if ($type === 'reseller') {
                $editable[] = 'payment_method';
                $editable[] = 'payment_account';
            }
            $application?->forceFill(array_intersect_key($data, array_flip($editable)))->save();
        });

        return response()->json([
            'message' => 'Profile updated.',
            'data' => $this->profilePayload($request, $type),
        ]);
    }

    private function channelApplication(Request $request, string $type): ?TradeApplication
    {
        return $request->user()->tradeApplications()
            ->where('type', $type)->latest('id')->first();
    }

    /** @return array<string, mixed> */
    private function profilePayload(Request $request, string $type): array
    {
        $user = $request->user();
        $a = $this->channelApplication($request, $type);

        return [
            'type' => $type,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'member_since' => $user->created_at?->toIso8601String(),
            'status' => $a?->status,
            'approved_at' => $a?->reviewed_at?->toIso8601String(),
            'business_name' => $a?->business_name,
            'business_type' => $a?->business_type,
            'district' => $a?->district,
            'thana' => $a?->thana,
            'address' => $a?->address,
            'facebook_url' => $a?->facebook_url,
            'nid' => $a?->nid,
            'trade_license' => $a?->trade_license,
            'payment_method' => $a?->payment_method,
            'payment_account' => $a?->payment_account,
            'wallet' => $type === 'reseller' ? $this->wallet->summary($user->id) : null,
        ];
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
