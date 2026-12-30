<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Enums\AuditEvent;
use App\Exceptions\BusinessRuleException;
use App\Models\TradeApplication;
use App\Models\TradeApplicationHistory;
use App\Models\User;
use App\Services\Auth\RegistrationService;
use App\Services\Support\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * Wholesale/reseller applications. Applying creates (or reuses) a normal
 * customer account; the trade role is only assigned on approval, so a
 * pending applicant sees exactly what any retail customer sees.
 */
class TradeApplicationService
{
    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly TradeSettings $settings,
        private readonly TradeNotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated form input
     */
    public function apply(string $type, array $data, ?User $existing = null): TradeApplication
    {
        if ($type === 'reseller') {
            $this->settings->assertResellerEnabled();
        }

        $this->assertNoDuplicate($type, $data, $existing);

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

            $this->notifications->notifyAdmin(
                'application_submitted',
                'New '.($type === 'wholesale' ? 'wholesale' : 'reseller').' application',
                "{$data['name']} ({$data['phone']}) applied from {$data['district']}.",
                ['application_id' => $application->id, 'type' => $type, 'user_id' => $user->id],
            );

            return $application->load('user');
        });
    }

    /**
     * One live application per person per channel: the same phone or email
     * may not hold a pending or approved application of the same type.
     * Rejected/suspended applicants may apply again.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNoDuplicate(string $type, array $data, ?User $existing): void
    {
        $userIds = User::query()
            ->where('phone', $data['phone'])
            ->when(! empty($data['email']), fn ($q) => $q->orWhere('email', $data['email']))
            ->pluck('id')
            ->all();
        if ($existing !== null) {
            $userIds[] = $existing->id;
        }
        if ($userIds === []) {
            return;
        }

        $duplicate = TradeApplication::query()
            ->whereIn('user_id', array_unique($userIds))
            ->where('type', $type)
            ->whereIn('status', ['pending', 'approved'])
            ->first();

        if ($duplicate !== null) {
            throw new BusinessRuleException(
                $duplicate->status === 'approved'
                    ? 'This phone/email already has an approved '.$type.' account.'
                    : 'An application with this phone/email is already pending review.',
                'duplicate_application',
                ['status' => $duplicate->status],
                422,
            );
        }
    }

    public function review(
        TradeApplication $application,
        string $status,
        ?string $reason,
        User $by,
        ?string $internalNotes = null,
    ): TradeApplication {
        if (! in_array($status, ['approved', 'rejected', 'suspended'], true)) {
            throw new BusinessRuleException('Unknown application status.', 'invalid_status');
        }
        if ($status !== 'approved' && blank($reason)) {
            throw new BusinessRuleException('A reason is required.', 'reason_required');
        }

        return DB::transaction(function () use ($application, $status, $reason, $by, $internalNotes): TradeApplication {
            $application = TradeApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $from = $application->status;

            $application->forceFill([
                'status' => $status,
                'rejection_reason' => $status === 'approved' ? null : $reason,
                'internal_notes' => $internalNotes ?? $application->internal_notes,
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
            $this->audit->record(
                AuditEvent::StatusChanged,
                $application,
                ['status' => $from],
                ['status' => $status, 'reason' => $reason, 'internal_notes' => $internalNotes],
                ['trade', 'application_review'],
            );

            $channel = $application->type === 'wholesale' ? 'Wholesale' : 'Reseller';
            [$type, $title, $body] = match (true) {
                $status === 'approved' && $from === 'suspended' => [
                    'application_reactivated',
                    "{$channel} account reactivated",
                    'Your account is active again. You can place orders now.',
                ],
                $status === 'approved' => [
                    'application_approved',
                    "{$channel} application approved",
                    'Welcome aboard. Your trade prices and ordering are now unlocked.',
                ],
                $status === 'rejected' => [
                    'application_rejected',
                    "{$channel} application rejected",
                    $reason,
                ],
                default => [
                    'application_suspended',
                    "{$channel} account suspended",
                    $reason,
                ],
            };
            $this->notifications->notifyUser($user, $type, $title, $body, [
                'application_id' => $application->id, 'type' => $application->type, 'status' => $status,
            ]);

            return $application->load('user', 'history');
        });
    }

    /**
     * Ask the applicant for more information. The application stays
     * pending; the message lands in history and in their notifications.
     */
    public function requestInfo(
        TradeApplication $application,
        string $message,
        User $by,
        ?string $internalNotes = null,
    ): TradeApplication {
        if (blank($message)) {
            throw new BusinessRuleException('A message for the applicant is required.', 'reason_required');
        }

        return DB::transaction(function () use ($application, $message, $by, $internalNotes): TradeApplication {
            $application = TradeApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $from = $application->status;

            $application->forceFill([
                'internal_notes' => $internalNotes ?? $application->internal_notes,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();

            $this->history($application, $from, $application->status, 'Info requested: '.$message, $by);
            $this->audit->record(
                AuditEvent::StatusChanged,
                $application,
                ['status' => $from],
                ['action' => 'request_info', 'message' => $message, 'internal_notes' => $internalNotes],
                ['trade', 'application_review'],
            );

            $this->notifications->notifyUser(
                $application->user,
                'application_info_requested',
                'More information needed for your application',
                $message,
                ['application_id' => $application->id, 'type' => $application->type],
            );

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
