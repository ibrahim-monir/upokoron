<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Models\ResellerEarning;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WithdrawalRequest;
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
    public const MIN_WITHDRAWAL = '500';

    public const EARNING_HOLD_DAYS = 7;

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

        if (! $profit->isPositive()) {
            return null;
        }

        $deliveredAt = $order->delivered_at ?? now();

        return ResellerEarning::create([
            'reseller_id' => $order->reseller_id,
            'order_id' => $order->id,
            'amount' => $profit->value(),
            'status' => 'pending',
            'eligible_at' => $deliveredAt->copy()->addDays(self::EARNING_HOLD_DAYS),
        ]);
    }

    /**
     * Promote every earning whose hold has passed and whose order payment
     * is verified and not returned. Returns how many were promoted.
     */
    public function promoteEligible(): int
    {
        $count = 0;

        ResellerEarning::query()
            ->where('status', 'pending')
            ->where('eligible_at', '<=', now())
            ->with('order')
            ->chunkById(100, function ($earnings) use (&$count): void {
                foreach ($earnings as $earning) {
                    $order = $earning->order;
                    if ($order === null
                        || $order->status !== OrderStatus::Delivered
                        || $order->payment_verified_at === null
                        || $order->returned_at !== null) {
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

        if ($amount->lessThan(Money::of(self::MIN_WITHDRAWAL))) {
            throw new BusinessRuleException('Minimum withdrawal is ৳500.', 'withdrawal_below_minimum');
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
                'status' => match ($action) { 'approve' => 'approved', 'reject' => 'rejected', 'paid' => 'paid' },
                'rejection_reason' => $action === 'reject' ? $reason : $request->rejection_reason,
                'transaction_reference' => $action === 'paid' ? $reference : $request->transaction_reference,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'paid_at' => $action === 'paid' ? now() : $request->paid_at,
            ])->save();

            return $request;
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
