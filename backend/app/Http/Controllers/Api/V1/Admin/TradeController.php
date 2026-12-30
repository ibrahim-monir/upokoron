<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ProductPriceTier;
use App\Models\ResellerEarning;
use App\Models\TradeApplication;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Trade\TradeApplicationService;
use App\Services\Support\SettingsService;
use App\Services\Trade\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Back-office side of wholesale/reseller: applications, members,
 * withdrawals, earnings and the channel report. Permission checks live in
 * the route definitions (trade.view / trade.manage / trade.payout).
 */
class TradeController extends Controller
{
    public function __construct(
        private readonly TradeApplicationService $applications,
        private readonly WalletService $wallet,
        private readonly SettingsService $settings,
    ) {}

    /** Editable default bulk tiers (20+ pcs / 50+ pcs percent off). */
    public function tierSettings(): JsonResponse
    {
        return response()->json(['data' => [
            'tier1_min_qty' => $this->settings->int('trade_tier1_min_qty', 20),
            'tier1_percent' => $this->settings->decimal('trade_tier1_percent', '3'),
            'tier2_min_qty' => $this->settings->int('trade_tier2_min_qty', 50),
            'tier2_percent' => $this->settings->decimal('trade_tier2_percent', '5'),
        ]]);
    }

    public function updateTierSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tier1_min_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'tier1_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'tier2_min_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'tier2_percent' => ['required', 'numeric', 'min:0', 'max:90'],
        ]);
        $this->settings->setMany([
            'trade_tier1_min_qty' => $data['tier1_min_qty'],
            'trade_tier1_percent' => (string) $data['tier1_percent'],
            'trade_tier2_min_qty' => $data['tier2_min_qty'],
            'trade_tier2_percent' => (string) $data['tier2_percent'],
        ]);

        return $this->tierSettings();
    }

    public function applications(Request $request): JsonResponse
    {
        $applications = TradeApplication::query()
            ->with(['user:id,name,email,phone', 'history'])
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 30), 1), 100));

        return response()->json([
            'data' => collect($applications->items())->map(fn (TradeApplication $a): array => $this->applicationPayload($a))->all(),
            'meta' => ['current_page' => $applications->currentPage(), 'last_page' => $applications->lastPage(), 'total' => $applications->total()],
        ]);
    }

    public function reviewApplication(Request $request, TradeApplication $application): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $application = $this->applications->review($application, $data['status'], $data['reason'] ?? null, $request->user());

        return response()->json(['data' => $this->applicationPayload($application)]);
    }

    /** Approved/suspended members with wallet figures for resellers. */
    public function members(Request $request): JsonResponse
    {
        $members = TradeApplication::query()
            ->with('user:id,name,email,phone')
            ->whereIn('status', ['approved', 'suspended'])
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->latest('id')->limit(200)->get();

        return response()->json(['data' => $members->map(fn (TradeApplication $a): array => [
            ...$this->applicationPayload($a),
            'orders_count' => Order::where('placed_by', $a->user_id)
                ->where('order_type', 'like', $a->type === 'wholesale' ? 'wholesale' : 'reseller%')->count(),
            'wallet' => $a->type === 'reseller' ? $this->wallet->summary($a->user_id) : null,
        ])->all()]);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $withdrawals = WithdrawalRequest::query()
            ->with('user:id,name,email,phone')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('id')->limit(200)->get();

        return response()->json(['data' => $withdrawals->map(fn (WithdrawalRequest $w): array => [
            'id' => $w->id, 'amount' => $w->amount, 'method' => $w->method,
            'account_number' => $w->account_number, 'account_name' => $w->account_name,
            'bank_name' => $w->bank_name, 'status' => $w->status,
            'rejection_reason' => $w->rejection_reason,
            'transaction_reference' => $w->transaction_reference,
            'user' => $w->user,
            'created_at' => $w->created_at?->toIso8601String(),
        ])->all()]);
    }

    public function reviewWithdrawal(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'paid'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $withdrawal = $this->wallet->reviewWithdrawal(
            $withdrawal, $data['action'], $data['reason'] ?? null,
            $data['transaction_reference'] ?? null, $request->user(),
        );

        return response()->json(['data' => ['id' => $withdrawal->id, 'status' => $withdrawal->status]]);
    }

    /** Mark a dropship order's courier payment verified; unlocks earning promotion. */
    public function verifyOrderPayment(Request $request, Order $order): JsonResponse
    {
        $order->forceFill(['payment_verified_at' => now()])->save();
        $this->wallet->recordEarningForOrder($order->load('items'));
        $promoted = $this->wallet->promoteEligible();

        return response()->json(['data' => [
            'order_id' => $order->id,
            'payment_verified_at' => $order->payment_verified_at->toIso8601String(),
            'earnings_promoted' => $promoted,
        ]]);
    }

    public function reverseEarning(Request $request, ResellerEarning $earning): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->wallet->reverseEarning($earning, $data['reason'], $request->user());

        return response()->json(['data' => ['id' => $earning->id, 'status' => 'reversed']]);
    }

    public function report(): JsonResponse
    {
        $channels = Order::query()
            ->selectRaw('order_type, COUNT(*) as orders, COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(total),0) as total')
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->groupBy('order_type')
            ->get()
            ->map(fn ($row): array => [
                'order_type' => $row->order_type ?? 'retail',
                'orders' => (int) $row->orders,
                'subtotal' => (string) $row->subtotal,
                'total' => (string) $row->total,
            ])->all();

        return response()->json(['data' => [
            'channels' => $channels,
            'pending_applications' => TradeApplication::where('status', 'pending')->count(),
            'pending_earning' => (string) ResellerEarning::where('status', 'pending')->sum('amount'),
            'available_earning' => (string) ResellerEarning::where('status', 'available')->sum('amount'),
            'wallet_liability' => (string) WalletTransaction::sum('amount'),
            'pending_withdrawals' => (string) WithdrawalRequest::whereIn('status', ['pending', 'approved'])->sum('amount'),
        ]]);
    }

    /* ---------------- price tiers (minimal CRUD) ---------------- */

    public function tiers(Request $request): JsonResponse
    {
        $tiers = ProductPriceTier::query()
            ->with('variation:id,sku,product_id')
            ->when($request->filled('product_variation_id'), fn ($q) => $q->where('product_variation_id', $request->integer('product_variation_id')))
            ->orderBy('product_variation_id')->orderBy('customer_type')->orderBy('min_qty')
            ->limit(500)->get();

        return response()->json(['data' => $tiers->map(fn (ProductPriceTier $t): array => $this->tierPayload($t))->all()]);
    }

    public function storeTier(Request $request): JsonResponse
    {
        $data = $this->validateTier($request);
        $tier = ProductPriceTier::create($data);

        return response()->json(['data' => $this->tierPayload($tier->load('variation:id,sku'))], 201);
    }

    public function updateTier(Request $request, ProductPriceTier $tier): JsonResponse
    {
        $tier->update($this->validateTier($request));

        return response()->json(['data' => $this->tierPayload($tier->load('variation:id,sku'))]);
    }

    public function destroyTier(ProductPriceTier $tier): JsonResponse
    {
        $tier->delete();

        return response()->json(['message' => 'Tier deleted.']);
    }

    /** @return array<string, mixed> */
    private function validateTier(Request $request): array
    {
        return $request->validate([
            'product_variation_id' => ['required', 'integer', 'exists:product_variations,id'],
            'customer_type' => ['required', Rule::in(['wholesale', 'reseller'])],
            'min_qty' => ['required', 'integer', 'min:1'],
            'max_qty' => ['nullable', 'integer', 'gte:min_qty'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function tierPayload(ProductPriceTier $t): array
    {
        return [
            'id' => $t->id,
            'product_variation_id' => $t->product_variation_id,
            'sku' => $t->variation?->sku,
            'customer_type' => $t->customer_type,
            'min_qty' => $t->min_qty,
            'max_qty' => $t->max_qty,
            'unit_price' => $t->unit_price,
            'is_active' => (bool) $t->is_active,
        ];
    }

    /** @return array<string, mixed> */
    private function applicationPayload(TradeApplication $a): array
    {
        return [
            'id' => $a->id, 'type' => $a->type, 'status' => $a->status,
            'business_name' => $a->business_name, 'business_type' => $a->business_type,
            'district' => $a->district, 'thana' => $a->thana, 'address' => $a->address,
            'payment_method' => $a->payment_method, 'payment_account' => $a->payment_account,
            'trade_license' => $a->trade_license, 'facebook_url' => $a->facebook_url,
            'rejection_reason' => $a->rejection_reason,
            'user' => $a->user,
            'history' => $a->relationLoaded('history') ? $a->history->map(fn ($h): array => [
                'from_status' => $h->from_status, 'to_status' => $h->to_status,
                'reason' => $h->reason, 'created_at' => $h->created_at?->toIso8601String(),
            ])->all() : [],
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
