<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Exceptions\BusinessRuleException;
use App\Models\TradeApplication;
use App\Models\TradeApplicationHistory;
use App\Models\User;
use App\Services\Auth\RegistrationService;
use Illuminate\Support\Facades\DB;

/**
 * Wholesale/reseller applications. Applying creates (or reuses) a normal
 * customer account; the trade role is only assigned on approval, so a
 * pending applicant sees exactly what any retail customer sees.
 */
class TradeApplicationService
{
    public function __construct(private readonly RegistrationService $registrations) {}

    /**
     * @param  array<string, mixed>  $data  validated form input
     */
    public function apply(string $type, array $data, ?User $existing = null): TradeApplication
    {
        return DB::transaction(function () use ($type, $data, $existing): TradeApplication {
            $user = $existing
                ?? User::findByIdentifier($data['phone'])
                ?? (! empty($data['email']) ? User::findByIdentifier($data['email']) : null);

            if ($user === null) {
                $user = $this->registrations->registerCustomer([
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'],
                    'password' => $data['password'],
                ]);
            }

            $application = TradeApplication::firstOrNew([
                'user_id' => $user->id,
                'type' => $type,
            ]);

            if ($application->exists && $application->status === 'approved') {
                throw new BusinessRuleException('This account is already approved.', 'already_approved');
            }

            $from = $application->exists ? $application->status : null;

            $application->fill([
                'status' => 'pending',
                'business_name' => $data['business_name'] ?? null,
                'business_type' => $data['business_type'] ?? null,
                'district' => $data['district'],
                'thana' => $data['thana'] ?? null,
                'address' => $data['address'],
                'payment_method' => $data['payment_method'] ?? null,
                'payment_account' => $data['payment_account'] ?? null,
                'trade_license' => $data['trade_license'] ?? null,
                'nid' => $data['nid'] ?? null,
                'facebook_url' => $data['facebook_url'] ?? null,
                'rejection_reason' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();

            $this->history($application, $from, 'pending', null, null);

            return $application->load('user');
        });
    }

    public function review(TradeApplication $application, string $status, ?string $reason, User $by): TradeApplication
    {
        if (! in_array($status, ['approved', 'rejected', 'suspended'], true)) {
            throw new BusinessRuleException('Unknown application status.', 'invalid_status');
        }
        if ($status !== 'approved' && blank($reason)) {
            throw new BusinessRuleException('A reason is required.', 'reason_required');
        }

        return DB::transaction(function () use ($application, $status, $reason, $by): TradeApplication {
            $application = TradeApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $from = $application->status;

            $application->forceFill([
                'status' => $status,
                'rejection_reason' => $status === 'approved' ? null : $reason,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();

            $user = $application->user;
            if ($status === 'approved') {
                $user->assignRole($application->roleName());
            } else {
                $user->removeRole($application->roleName());
            }

            $this->history($application, $from, $status, $reason, $by);

            return $application->load('user', 'history');
        });
    }

    private function history(TradeApplication $application, ?string $from, string $to, ?string $reason, ?User $by): void
    {
        TradeApplicationHistory::create([
            'trade_application_id' => $application->id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'reviewed_by' => $by?->id,
            'created_at' => now(),
        ]);
    }
}
