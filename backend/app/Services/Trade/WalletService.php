<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Enums\AuditEvent;
use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\ResellerEarning;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Support\AuditService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Reseller earnings and wallet. Balances are derived from the immutable
 * wallet_transactions ledger; an earning becomes spendable only when it is
 * promoted, which writes the credit row. Withdrawal requests reserve by
 * writing a negative row up front, so two requests can never spend the
 * same taka; rejection refunds with an opposing row.
 */
class WalletService
{
    /** Fallbacks only; the live values come from trade settings. */
    public const MIN_WITHDRAWAL = '500';

    public const EARNING_HOLD_DAYS = 7;

    public function __construct(
        private readonly TradeSettings $settings,
        private readonly TradeNotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    /** Create the pending earning for a delivered dropship order, once. */
    public function recordEarningForOrder(Order $order): ?ResellerEarning
    {
        if ($order->order_type !== 'reseller_dropship' || $order->reseller_id === null) {
            return null;
        }

        $existing = ResellerEarning::where('order_id', $order->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $profit = Money::zero();
        foreach ($order->items as $item) {
            if ($item->customer_selling_price !== null && $item->reseller_base_price !== null) {
                $profit = $profit->plus(
                    Money::of($item->customer_selling_price)
                        ->minus(Money::of($item->reseller_base_price))
                        ->times((string) $item->quantity)
                );
            }
        }

        // Reseller bore the delivery charge: it comes out of the profit.
        // Placement already refused profit < delivery, so this is >= 0.
        if (($order->delivery_charge_bearer ?? 'customer') === 'reseller') {
            $profit = $profit->minus(Money::of($order->shipping_charge ?? '0'));
        }

        if (! $profit->isPositive()) {
            return null;
        }

        $deliveredAt = $order->delivered_at ?? now();

        return ResellerEarning::create([
            'reseller_id' => $order->reseller_id,
            'order_id' => $order->id,
            'amount' => $profit->value(),
            'status' => 'pending',
            'eligible_at' => $deliveredAt->copy()->addDays($this->settings->earningReleaseDays()),
        ]);
    }

    /**
     * Promote every earning whose hold has passed and whose order payment
     * is verified and not returned. Returns how many were promoted.
     */
    public function promoteEligible(): int
    {
        $count = 0;

        $releaseDays = $this->settings->earningReleaseDays();

        ResellerEarning::query()
            ->where('status', 'pending')
            ->with('order')
            ->chunkById(100, function ($earnings) use (&$count, $releaseDays): void {
                foreach ($earnings as $earning) {
                    $order = $earning->order;
                    if ($order === null
                        || $order->status !== OrderStatus::Delivered
                        || $order->payment_verified_at === null
                        || $order->returned_at !== null) {
                        continue;
                    }
                    // The configured hold is authoritative, so changing
                    // trade_earning_release_days moves pending earnings too.
                    $eligibleAt = $order->delivered_at !== null
                        ? $order->delivered_at->copy()->addDays($releaseDays)
                        : $earning->eligible_at;
                    if ($eligibleAt !== null && $eligibleAt->isFuture()) {
                        continue;
                    }
                    $this->makeAvailable($earning);
                    $count++;
                }
            });

        return $count;
    }

    public function makeAvailable(ResellerEarning $earning, ?User $by = null): void
    {
        DB::transaction(function () use ($earning, $by): void {
            $earning = ResellerEarning::whereKey($earning->id)->lockForUpdate()->firstOrFail();
            if ($earning->status !== 'pending') {
                return;
            }
            $earning->forceFill(['status' => 'available', 'available_at' => now()])->save();
            $this->write($earning->reseller_id, 'earning_available', Money::of($earning->amount),
                'reseller_earning', $earning->id, 'Earning available', $by);
            $this->notifications->notifyUser(
                $earning->reseller_id,
                'earning_available',
                'Earning available: ৳'.$earning->amount,
                'This amount is now in your wallet balance and can be withdrawn.',
                ['earning_id' => $earning->id, 'order_id' => $earning->order_id, 'amount' => (string) $earning->amount],
            );
        });
    }

    /** Reverse an earning (return/refund). Available money is clawed back. */
    public function reverseEarning(ResellerEarning $earning, string $reason, ?User $by = null): void
    {
        DB::transaction(function () use ($earning, $reason, $by): void {
            $earning = ResellerEarning::whereKey($earning->id)->lockForUpdate()->firstOrFail();
            if ($earning->status === 'reversed') {
                return;
            }
            $wasAvailable = $earning->status === 'available';
            $earning->forceFill(['status' => 'reversed', 'note' => $reason])->save();
            if ($wasAvailable) {
                $this->write($earning->reseller_id, 'earning_reversal',
                    Money::of($earning->amount)->negated(),
                    'reseller_earning', $earning->id, $reason, $by);
            }
            $this->notifications->notifyUser(
                $earning->reseller_id,
                'earning_reversed',
                'Earning reversed: ৳'.$earning->amount,
                $reason,
                ['earning_id' => $earning->id, 'order_id' => $earning->order_id, 'amount' => (string) $earning->amount],
            );
        });
    }

    public function balance(int $userId): Money
    {
        return Money::of((string) WalletTransaction::where('user_id', $userId)->sum('amount'));
    }

    /** @return array{available: string, pending_earning: string, reserved: string} */
    public function summary(int $userId): array
    {
        $reserved = WithdrawalRequest::where('user_id', $userId)
            ->whereIn('status', ['pending', 'approved'])->sum('amount');

        return [
            'available' => $this->balance($userId)->value(),
            'pending_earning' => Money::of((string) ResellerEarning::where('reseller_id', $userId)
                ->where('status', 'pending')->sum('amount'))->value(),
            'reserved' => Money::of((string) $reserved)->value(),
        ];
    }

    /** @param array{amount: mixed, method: string, account_number: string, account_name?: ?string, bank_name?: ?string} $data */
    public function requestWithdrawal(User $user, array $data): WithdrawalRequest
    {
        $amount = Money::of($data['amount']);

        $minimum = $this->settings->minWithdrawal();
        if ($amount->lessThan($minimum)) {
            throw new BusinessRuleException(
                'Minimum withdrawal is ৳'.$minimum->value().'.',
                'withdrawal_below_minimum',
                ['min_withdrawal' => $minimum->value()],
            );
        }

        return DB::transaction(function () use ($user, $data, $amount): WithdrawalRequest {
            // Lock the user's ledger rows so concurrent requests serialise.
            WalletTransaction::where('user_id', $user->id)->lockForUpdate()->get(['id']);

            if ($this->balance($user->id)->lessThan($amount)) {
                throw new BusinessRuleException('Insufficient wallet balance.', 'insufficient_balance');
            }

            $request = WithdrawalRequest::create([
                'user_id' => $user->id,
                'amount' => $amount->value(),
                'method' => $data['method'],
                'account_number' => $data['account_number'],
                'account_name' => $data['account_name'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'status' => 'pending',
            ]);

            $this->write($user->id, 'withdrawal_reserve', $amount->negated(),
                'withdrawal_request', $request->id, 'Withdrawal requested');

            $this->notifications->notifyAdmin(
                'withdrawal_requested',
                'Withdrawal requested: ৳'.$amount->value(),
                "{$user->name} requested a {$data['method']} withdrawal to {$data['account_number']}.",
                ['withdrawal_id' => $request->id, 'user_id' => $user->id, 'amount' => $amount->value()],
            );

            return $request;
        });
    }

    public function reviewWithdrawal(WithdrawalRequest $request, string $action, ?string $reason, ?string $reference, User $by): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $action, $reason, $reference, $by): WithdrawalRequest {
            $request = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            match ($action) {
                'approve' => $this->assertStatus($request, ['pending']),
                'reject' => $this->assertStatus($request, ['pending', 'approved']),
                'paid' => $this->assertStatus($request, ['approved']),
                default => throw new BusinessRuleException('Unknown action.', 'invalid_action'),
            };

            if ($action === 'reject') {
                if (blank($reason)) {
                    throw new BusinessRuleException('A rejection reason is required.', 'reason_required');
                }
                $this->write($request->user_id, 'withdrawal_refund', Money::of($request->amount),
                    'withdrawal_request', $request->id, $reason, $by);
            }

            $request->forceFill([
                'status' => match ($action) {
                    'approve' => 'approved', 'reject' => 'rejected', 'paid' => 'paid'
                },
                'rejection_reason' => $action === 'reject' ? $reason : $request->rejection_reason,
                'transaction_reference' => $action === 'paid' ? $reference : $request->transaction_reference,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'paid_at' => $action === 'paid' ? now() : $request->paid_at,
            ])->save();

            $this->audit->record(
                AuditEvent::StatusChanged,
                $request,
                null,
                ['action' => $action, 'status' => $request->status, 'reason' => $reason,
                    'transaction_reference' => $reference, 'amount' => (string) $request->amount],
                ['trade', 'withdrawal_review'],
            );

            [$type, $title, $body] = match ($action) {
                'approve' => ['withdrawal_approved', 'Withdrawal approved: ৳'.$request->amount,
                    'Your withdrawal is approved and will be paid shortly.'],
                'reject' => ['withdrawal_rejected', 'Withdrawal rejected: ৳'.$request->amount, $reason],
                'paid' => ['withdrawal_paid', 'Withdrawal paid: ৳'.$request->amount,
                    $reference ? 'Transaction reference: '.$reference : 'Payment sent.'],
            };
            $this->notifications->notifyUser($request->user_id, $type, $title, $body, [
                'withdrawal_id' => $request->id, 'amount' => (string) $request->amount,
                'transaction_reference' => $request->transaction_reference,
            ]);

            return $request;
        });
    }

    /**
     * Signed manual wallet adjustment by an admin (trade.payout). The
     * ledger row is the record; available balance may never go negative.
     *
     * @return array{transaction: WalletTransaction, balance: string}
     */
    public function adjustWallet(User $user, Money $amount, string $reason, User $by): array
    {
        if ($amount->isZero()) {
            throw new BusinessRuleException('Adjustment amount must not be zero.', 'adjustment_zero');
        }
        if (blank($reason)) {
            throw new BusinessRuleException('A reason is required.', 'reason_required');
        }

        return DB::transaction(function () use ($user, $amount, $reason, $by): array {
            WalletTransaction::where('user_id', $user->id)->lockForUpdate()->get(['id']);

            $balance = $this->balance($user->id);
            if ($balance->plus($amount)->isNegative()) {
                throw new BusinessRuleException(
                    'Adjustment would take the available balance below zero (current ৳'.$balance->value().').',
                    'adjustment_below_zero',
                    ['balance' => $balance->value()],
                );
            }

            $transaction = WalletTransaction::create([
                'user_id' => $user->id,
                'type' => 'manual_adjustment',
                'amount' => $amount->value(),
                'reference_type' => 'user',
                'reference_id' => $user->id,
                'note' => $reason,
                'created_by' => $by->id,
                'created_at' => now(),
            ]);

            $this->audit->record(
                AuditEvent::Posted,
                $user,
                ['balance' => $balance->value()],
                ['adjustment' => $amount->value(), 'reason' => $reason,
                    'balance' => $balance->plus($amount)->value(), 'wallet_transaction_id' => $transaction->id],
                ['trade', 'wallet_adjustment'],
            );

            return ['transaction' => $transaction, 'balance' => $this->balance($user->id)->value()];
        });
    }

    /** @param array<int, string> $allowed */
    private function assertStatus(WithdrawalRequest $request, array $allowed): void
    {
        if (! in_array($request->status, $allowed, true)) {
            throw new BusinessRuleException('This withdrawal cannot change state now.', 'invalid_withdrawal_state');
        }
    }

    private function write(int $userId, string $type, Money $amount, string $refType, int $refId, ?string $note, ?User $by = null): void
    {
        WalletTransaction::create([
            'user_id' => $userId,
            'type' => $type,
            'amount' => $amount->value(),
            'reference_type' => $refType,
            'reference_id' => $refId,
            'note' => $note,
            'created_by' => $by?->id,
            'created_at' => now(),
        ]);
    }
}
