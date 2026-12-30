<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditEvent;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\ProductPriceTier;
use App\Models\ProductVariation;
use App\Models\ResellerEarning;
use App\Models\TradeApplication;
use App\Models\TradeInviteCode;
use App\Models\TradeNotification;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Support\AuditService;
use App\Services\Support\SettingsService;
use App\Services\Trade\TradeApplicationService;
use App\Services\Trade\TradeNotificationService;
use App\Services\Trade\TradeSettings;
use App\Services\Trade\WalletService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        private readonly TradeSettings $tradeSettings,
        private readonly TradeNotificationService $notifications,
        private readonly AuditService $audit,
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
            'status' => ['nullable', Rule::in(['approved', 'rejected', 'suspended'])],
            'action' => ['nullable', Rule::in(['approve', 'reject', 'suspend', 'reactivate', 'request_info'])],
            'reason' => ['nullable', 'string', 'max:1000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (($data['action'] ?? null) === 'request_info') {
            $application = $this->applications->requestInfo(
                $application,
                $data['reason'] ?? '',
                $request->user(),
                $data['internal_notes'] ?? null,
            );
        } else {
            $status = $data['status'] ?? match ($data['action'] ?? null) {
                'approve', 'reactivate' => 'approved',
                'reject' => 'rejected',
                'suspend' => 'suspended',
                default => null,
            };
            if ($status === null) {
                throw new BusinessRuleException('Provide a status or an action.', 'invalid_status', [], 422);
            }
            $application = $this->applications->review(
                $application, $status, $data['reason'] ?? null,
                $request->user(), $data['internal_notes'] ?? null,
            );
        }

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

        $pendingEarning = (string) ResellerEarning::where('status', 'pending')->sum('amount');
        $walletLiability = (string) WalletTransaction::sum('amount');
        $pendingWithdrawals = (string) WithdrawalRequest::whereIn('status', ['pending', 'approved'])->sum('amount');

        $topResellers = Order::query()
            ->join('users', 'users.id', '=', 'orders.placed_by')
            ->whereIn('orders.order_type', ['reseller_stock', 'reseller_dropship'])
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->groupBy('orders.placed_by', 'users.name', 'users.phone')
            ->selectRaw('orders.placed_by as user_id, users.name, users.phone, COUNT(*) as orders, SUM(orders.total) as sales, SUM(orders.subtotal) as base_subtotal')
            ->orderByDesc('sales')->limit(10)->get()
            ->map(fn ($row): array => [
                'user_id' => (int) $row->user_id, 'name' => $row->name, 'phone' => $row->phone,
                'orders' => (int) $row->orders, 'sales' => (string) $row->sales,
                'base_subtotal' => (string) $row->base_subtotal,
                'earnings_available' => (string) ResellerEarning::where('reseller_id', $row->user_id)
                    ->where('status', 'available')->sum('amount'),
            ])->all();

        $cancelledReturned = Order::query()
            ->whereIn('status', ['cancelled', 'returned'])
            ->selectRaw('order_type, status, COUNT(*) as orders, COALESCE(SUM(total),0) as total')
            ->groupBy('order_type', 'status')
            ->orderBy('order_type')->orderBy('status')->get()
            ->map(fn ($row): array => [
                'order_type' => $row->order_type ?? 'retail',
                'status' => $row->status,
                'orders' => (int) $row->orders,
                'total' => (string) $row->total,
            ])->all();

        $productWise = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.order_type', ['reseller_stock', 'reseller_dropship'])
            ->whereNotIn('orders.status', ['cancelled', 'returned'])
            ->whereNull('orders.deleted_at')
            ->groupBy('order_items.product_variation_id', 'order_items.product_name', 'order_items.sku')
            ->selectRaw('order_items.product_variation_id, order_items.product_name, order_items.sku, SUM(order_items.quantity) as quantity, SUM(order_items.line_total) as sales, COUNT(DISTINCT orders.id) as orders')
            ->orderByDesc('sales')->limit(10)->get()
            ->map(fn ($row): array => [
                'product_variation_id' => (int) $row->product_variation_id,
                'product_name' => $row->product_name, 'sku' => $row->sku,
                'quantity' => (string) $row->quantity, 'sales' => (string) $row->sales,
                'orders' => (int) $row->orders,
            ])->all();

        return response()->json(['data' => [
            'channels' => $channels,
            'pending_applications' => TradeApplication::where('status', 'pending')->count(),
            'pending_earning' => $pendingEarning,
            'available_earning' => (string) ResellerEarning::where('status', 'available')->sum('amount'),
            'wallet_liability' => $walletLiability,
            'pending_withdrawals' => $pendingWithdrawals,
            'pending_liabilities' => [
                'pending_earning' => $pendingEarning,
                'wallet_balance' => $walletLiability,
                'pending_withdrawals' => $pendingWithdrawals,
                // What the shop may still have to pay out: earnings not yet
                // available plus money already sitting in wallets (pending
                // withdrawals are already reserved out of wallet balances).
                'total' => Money::of($pendingEarning)->plus(Money::of($walletLiability))->value(),
            ],
            'top_resellers' => $topResellers,
            'cancelled_returned_by_channel' => $cancelledReturned,
            'product_wise_reseller_sales' => $productWise,
        ]]);
    }

    /* ---------------- invite codes + phone verification ---------------- */

    public function inviteCodes(): JsonResponse
    {
        $codes = TradeInviteCode::query()->with(['usedBy:id,name,phone', 'creator:id,name'])
            ->latest('id')->limit(200)->get();
        return response()->json(['data' => $codes->map(fn (TradeInviteCode $c): array => $this->invitePayload($c))->all()]);
    }

    public function storeInviteCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'expires_at' => ['nullable', 'date', 'after:now'],
            'count' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $created = collect(range(1, $data['count'] ?? 1))->map(fn () => TradeInviteCode::create([
            'code' => TradeInviteCode::generateCode(),
            'type' => 'reseller',
            'expires_at' => $data['expires_at'] ?? null,
            'created_by' => $request->user()->id,
        ]));
        $this->audit->record(AuditEvent::Created, $request->user(), null,
            ['codes' => $created->pluck('code')->all()], ['trade', 'invite_codes']);
        return response()->json(['data' => $created->map(fn (TradeInviteCode $c): array => $this->invitePayload($c))->all()], 201);
    }

    public function revokeInviteCode(Request $request, TradeInviteCode $inviteCode): JsonResponse
    {
        if ($inviteCode->used_at === null && $inviteCode->revoked_at === null) {
            $inviteCode->update(['revoked_at' => now()]);
            $this->audit->record(AuditEvent::Updated, $request->user(),
                ['code' => $inviteCode->code, 'revoked_at' => null],
                ['code' => $inviteCode->code, 'revoked_at' => $inviteCode->revoked_at?->toIso8601String()],
                ['trade', 'invite_codes']);
        }
        return response()->json(['data' => $this->invitePayload($inviteCode->fresh())]);
    }

    /** Manual phone verification (OTP not integrated; verify by call/WhatsApp). */
    public function setPhoneVerified(Request $request, TradeApplication $application): JsonResponse
    {
        $data = $request->validate(['verified' => ['required', 'boolean']]);
        $application->update($data['verified']
            ? ['phone_verified_at' => now(), 'phone_verified_by' => $request->user()->id]
            : ['phone_verified_at' => null, 'phone_verified_by' => null]);
        return response()->json(['data' => $this->applicationPayload($application->fresh()->load('user:id,name,email,phone'))]);
    }

    private function invitePayload(TradeInviteCode $c): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'type' => $c->type,
            'status' => $c->used_at ? 'used' : ($c->revoked_at ? 'revoked' : ($c->expires_at?->isPast() ? 'expired' : 'active')),
            'used_by' => $c->relationLoaded('usedBy') ? $c->usedBy : null,
            'used_at' => $c->used_at?->toIso8601String(),
            'expires_at' => $c->expires_at?->toIso8601String(),
            'revoked_at' => $c->revoked_at?->toIso8601String(),
            'created_by' => $c->relationLoaded('creator') ? $c->creator : null,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /* ---------------- settings ---------------- */

    public function tradeSettings(): JsonResponse
    {
        return response()->json(['data' => $this->tradeSettings->flags()]);
    }

    public function updateTradeSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reseller_enabled' => ['nullable', 'boolean'],
            'stock_model_enabled' => ['nullable', 'boolean'],
            'dropship_model_enabled' => ['nullable', 'boolean'],
            'min_withdrawal' => ['nullable', 'numeric', 'min:0'],
            'earning_release_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'reseller_registration_open' => ['nullable', 'boolean'],
        ]);

        $before = $this->tradeSettings->flags();
        $map = [
            'reseller_enabled' => 'trade_reseller_enabled',
            'stock_model_enabled' => 'trade_stock_model_enabled',
            'dropship_model_enabled' => 'trade_dropship_model_enabled',
            'min_withdrawal' => 'trade_min_withdrawal',
            'earning_release_days' => 'trade_earning_release_days',
            'reseller_registration_open' => 'trade_reseller_registration_open',
        ];
        $values = [];
        foreach ($map as $field => $key) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $values[$key] = $field === 'min_withdrawal' ? (string) $data[$field] : $data[$field];
            }
        }
        if ($values !== []) {
            $this->settings->setMany($values);
            $this->audit->record(
                AuditEvent::Updated,
                $request->user(),
                $before,
                $this->tradeSettings->flags(),
                ['trade', 'settings'],
            );
        }

        return $this->tradeSettings();
    }

    /* ---------------- notifications (admin inbox) ---------------- */

    public function notifications(Request $request): JsonResponse
    {
        $notifications = TradeNotification::query()
            ->where('recipient_type', 'admin')
            ->when($request->boolean('unread_only'), fn ($q) => $q->whereNull('read_at'))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 30), 1), 100));

        return response()->json([
            'data' => collect($notifications->items())->map(fn (TradeNotification $n): array => [
                'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body,
                'data' => $n->data, 'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
                'unread' => $this->notifications->unreadCountForAdmin(),
            ],
        ]);
    }

    public function readNotification(TradeNotification $notification): JsonResponse
    {
        abort_unless($notification->recipient_type === 'admin', 404);
        $notification->forceFill(['read_at' => $notification->read_at ?? now()])->save();

        return response()->json(['data' => ['id' => $notification->id, 'read_at' => $notification->read_at->toIso8601String()]]);
    }

    public function readAllNotifications(): JsonResponse
    {
        $updated = TradeNotification::where('recipient_type', 'admin')
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['marked_read' => $updated, 'unread' => 0]]);
    }

    /* ---------------- member detail + wallet adjustment ---------------- */

    public function memberDetail(User $user): JsonResponse
    {
        $applications = $user->tradeApplications()->with('history')->latest('id')->get();
        abort_if($applications->isEmpty(), 404);

        $orders = Order::where('placed_by', $user->id)
            ->whereIn('order_type', ['wholesale', 'reseller_stock', 'reseller_dropship']);

        return response()->json(['data' => [
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'phone' => $user->phone, 'roles' => $user->getRoleNames()->all(),
                'member_since' => $user->created_at?->toIso8601String(),
            ],
            'applications' => $applications->map(fn (TradeApplication $a): array => [
                ...$this->applicationPayload($a->setRelation('user', $user)),
            ])->all(),
            'orders_summary' => [
                'total' => (clone $orders)->count(),
                'by_status' => (clone $orders)->selectRaw('status, COUNT(*) as c')
                    ->groupBy('status')->pluck('c', 'status')
                    ->map(fn ($c): int => (int) $c)->all(),
                'by_type' => (clone $orders)->selectRaw('order_type, COUNT(*) as c')
                    ->groupBy('order_type')->pluck('c', 'order_type')
                    ->map(fn ($c): int => (int) $c)->all(),
                'gross_total' => (string) (clone $orders)
                    ->whereNotIn('status', ['cancelled', 'returned'])->sum('total'),
            ],
            'recent_orders' => (clone $orders)->latest('id')->limit(10)->get()
                ->map(fn (Order $o): array => [
                    'id' => $o->id, 'number' => $o->number, 'order_type' => $o->order_type,
                    'status' => $o->status->value, 'subtotal' => $o->subtotal,
                    'shipping_charge' => $o->shipping_charge, 'total' => $o->total,
                    'delivery_charge_bearer' => $o->delivery_charge_bearer ?? 'customer',
                    'courier_name' => $o->courier_name, 'tracking_id' => $o->tracking_id,
                    'placed_at' => $o->placed_at?->toIso8601String(),
                ])->all(),
            'earnings' => [
                'pending' => (string) ResellerEarning::where('reseller_id', $user->id)->where('status', 'pending')->sum('amount'),
                'available' => (string) ResellerEarning::where('reseller_id', $user->id)->where('status', 'available')->sum('amount'),
                'reversed' => (string) ResellerEarning::where('reseller_id', $user->id)->where('status', 'reversed')->sum('amount'),
                'recent' => ResellerEarning::where('reseller_id', $user->id)
                    ->with('order:id,number')->latest('id')->limit(10)->get()
                    ->map(fn (ResellerEarning $e): array => [
                        'id' => $e->id, 'order_number' => $e->order?->number,
                        'amount' => $e->amount, 'status' => $e->status,
                        'eligible_at' => $e->eligible_at?->toIso8601String(),
                        'available_at' => $e->available_at?->toIso8601String(),
                    ])->all(),
            ],
            'wallet' => $this->wallet->summary($user->id),
            'wallet_transactions' => WalletTransaction::where('user_id', $user->id)
                ->latest('id')->limit(20)->get()
                ->map(fn (WalletTransaction $t): array => [
                    'id' => $t->id, 'type' => $t->type, 'amount' => $t->amount,
                    'note' => $t->note, 'created_by' => $t->created_by,
                    'created_at' => $t->created_at?->toIso8601String(),
                ])->all(),
            'withdrawals' => WithdrawalRequest::where('user_id', $user->id)
                ->latest('id')->limit(10)->get()
                ->map(fn (WithdrawalRequest $w): array => [
                    'id' => $w->id, 'amount' => $w->amount, 'method' => $w->method,
                    'account_number' => $w->account_number, 'status' => $w->status,
                    'rejection_reason' => $w->rejection_reason,
                    'transaction_reference' => $w->transaction_reference,
                    'created_at' => $w->created_at?->toIso8601String(),
                    'paid_at' => $w->paid_at?->toIso8601String(),
                ])->all(),
            'customers_count' => $user->resellerCustomers()->count(),
            'activity' => AuditLog::query()
                ->where(fn ($q) => $q->where('user_id', $user->id)
                    ->orWhere(fn ($w) => $w->where('auditable_type', User::class)
                        ->where('auditable_id', $user->id)))
                ->latest('id')->limit(20)->get()
                ->map(fn (AuditLog $log): array => [
                    'id' => $log->id, 'event' => $log->event->value,
                    'auditable_type' => $log->auditable_type, 'auditable_id' => $log->auditable_id,
                    'tags' => $log->tags, 'new_values' => $log->new_values,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
        ]]);
    }

    public function walletAdjustment(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $result = $this->wallet->adjustWallet(
            $user, Money::of($data['amount']), $data['reason'], $request->user(),
        );

        return response()->json(['data' => [
            'transaction_id' => $result['transaction']->id,
            'type' => 'manual_adjustment',
            'amount' => $result['transaction']->amount,
            'balance' => $result['balance'],
            'wallet' => $this->wallet->summary($user->id),
        ]], 201);
    }

    /* ---------------- courier tracking ---------------- */

    public function updateTracking(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'courier_name' => ['nullable', 'string', 'max:120'],
            'tracking_id' => ['nullable', 'string', 'max:120'],
        ]);

        $order->forceFill([
            'courier_name' => $data['courier_name'] ?? $order->courier_name,
            'tracking_id' => $data['tracking_id'] ?? $order->tracking_id,
        ])->save();

        return response()->json(['data' => [
            'order_id' => $order->id,
            'number' => $order->number,
            'courier_name' => $order->courier_name,
            'tracking_id' => $order->tracking_id,
        ]]);
    }

    /* ---------------- bulk reseller price tool ---------------- */

    /**
     * Compute (dry_run, default) or write reseller_price for every
     * variation from its supply/retail price. A tool, not a sync: later
     * supply price changes do not move reseller prices until re-run.
     */
    public function bulkResellerPrice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['percent_below_supply', 'fixed_below_supply', 'percent_below_retail', 'fixed_below_retail'])],
            'value' => ['required', 'numeric', 'gt:0'],
            'only_missing' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer'],
            'variation_ids' => ['nullable', 'array', 'max:500'],
            'variation_ids.*' => ['integer'],
            'preview_limit' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);
        if (str_starts_with($data['mode'], 'percent') && (float) $data['value'] >= 100) {
            throw new BusinessRuleException('Percent must be below 100.', 'invalid_bulk_value', [], 422);
        }

        $onlyMissing = (bool) ($data['only_missing'] ?? false);
        $dryRun = (bool) ($data['dry_run'] ?? true);
        $value = (string) $data['value'];

        $previewLimit = (int) ($data['preview_limit'] ?? 10);
        $query = ProductVariation::query()
            ->when($onlyMissing, fn ($q) => $q->whereNull('reseller_price'))
            ->when(! empty($data['variation_ids']), fn ($q) => $q->whereIn('id', $data['variation_ids']))
            ->when(! empty($data['product_ids']), fn ($q) => $q->whereIn('product_id', $data['product_ids']))
            ->when(! empty($data['category_id']), fn ($q) => $q->whereHas('product', fn ($p) => $p
                ->where('category_id', $data['category_id'])
                ->orWhereHas('categories', fn ($c) => $c->whereKey($data['category_id']))))
            ->orderBy('id');

        $matched = 0;
        $skipped = 0;
        $sample = [];
        $updates = [];

        $query->chunkById(500, function ($variations) use ($data, $value, $previewLimit, &$matched, &$skipped, &$sample, &$updates): void {
            foreach ($variations as $variation) {
                $source = str_ends_with($data['mode'], '_retail')
                    ? $variation->selling_price
                    : ($variation->supply_price ?? $variation->wholesale_price);
                if ($source === null) {
                    $skipped++;

                    continue;
                }
                $sourceMoney = Money::of($source);
                $new = str_starts_with($data['mode'], 'fixed')
                    ? $sourceMoney->minus(Money::of($value))
                    : $sourceMoney->times(bcsub('1', bcdiv($value, '100', 6), 6));
                // Invalid: non-positive, or reseller base at/above retail
                // (reseller could never earn). Retail price is never written.
                if (! $new->isPositive()
                    || ($variation->selling_price !== null && ! $new->lessThan(Money::of($variation->selling_price)))) {
                    $skipped++;

                    continue;
                }
                $matched++;
                $updates[$variation->id] = $new->value();
                if (count($sample) < $previewLimit) {
                    $sample[] = [
                        'product_variation_id' => $variation->id,
                        'sku' => $variation->sku,
                        'source_price' => $sourceMoney->value(),
                        'current_reseller_price' => $variation->reseller_price,
                        'new_reseller_price' => $new->value(),
                    ];
                }
            }
        });

        if (! $dryRun && $updates !== []) {
            DB::transaction(function () use ($updates): void {
                foreach ($updates as $id => $price) {
                    ProductVariation::whereKey($id)->update(['reseller_price' => $price]);
                }
            });
            $this->audit->record(
                AuditEvent::Updated,
                $request->user(),
                null,
                ['mode' => $data['mode'], 'value' => $value, 'only_missing' => $onlyMissing,
                    'updated' => $matched, 'skipped' => $skipped, 'category_id' => $data['category_id'] ?? null, 'product_ids' => $data['product_ids'] ?? null, 'variation_ids' => $data['variation_ids'] ?? null, 'sample' => array_slice($sample, 0, 10)],
                ['trade', 'bulk_reseller_price'],
            );
        }

        return response()->json(['data' => [
            'dry_run' => $dryRun,
            'mode' => $data['mode'],
            'value' => $value,
            'only_missing' => $onlyMissing,
            'matched' => $matched,
            'updated' => $dryRun ? 0 : $matched,
            'skipped' => $skipped,
            'sample' => $sample,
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
            'internal_notes' => $a->internal_notes,
            'phone_verified_at' => $a->phone_verified_at?->toIso8601String(),
            'phone_verified_by' => $a->phone_verified_by,
            'user' => $a->user,
            'history' => $a->relationLoaded('history') ? $a->history->map(fn ($h): array => [
                'from_status' => $h->from_status, 'to_status' => $h->to_status,
                'reason' => $h->reason, 'created_at' => $h->created_at?->toIso8601String(),
            ])->all() : [],
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
