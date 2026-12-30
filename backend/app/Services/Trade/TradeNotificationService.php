<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Models\TradeNotification;
use App\Models\User;
use App\Notifications\TradeMail;
use App\Services\Support\SettingsService;
use App\Services\Support\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * In-app trade notifications, mirrored to the existing SMS gateway and mail
 * setup when those are configured. The in-app row is the record of truth;
 * SMS/email are best-effort courtesies sent after commit and never fail the
 * business action that triggered them.
 */
class TradeNotificationService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SmsService $sms,
    ) {}

    /** @param array<string, mixed> $data */
    public function notifyUser(User|int $user, string $type, string $title, ?string $body = null, array $data = []): TradeNotification
    {
        $userId = $user instanceof User ? $user->id : $user;

        $notification = TradeNotification::create([
            'recipient_type' => 'user',
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data ?: null,
        ]);

        DB::afterCommit(function () use ($userId, $title, $body): void {
            $account = User::find($userId);
            if ($account === null) {
                return;
            }

            if (filled($account->phone) && $this->sms->isConfigured()) {
                $this->attempt('trade SMS', fn () => $this->sms->send(
                    $account->phone,
                    trim($title.($body ? ' '.$body : '')),
                ));
            }

            if (filled($account->email) && $this->settings->bool('notify_customer_email', true)) {
                $this->attempt('trade email', fn () => Notification::route('mail', $account->email)
                    ->notifyNow(new TradeMail($title, $body)));
            }
        });

        return $notification;
    }

    /** @param array<string, mixed> $data */
    public function notifyAdmin(string $type, string $title, ?string $body = null, array $data = []): TradeNotification
    {
        $notification = TradeNotification::create([
            'recipient_type' => 'admin',
            'user_id' => null,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data ?: null,
        ]);

        DB::afterCommit(function () use ($title, $body): void {
            $to = trim((string) ($this->settings->get('notify_admin_email') ?: $this->settings->get('store_email')));
            if ($to !== '') {
                $this->attempt('trade admin email', fn () => Notification::route('mail', $to)
                    ->notifyNow(new TradeMail($title, $body)));
            }
        });

        return $notification;
    }

    public function unreadCountForUser(int $userId): int
    {
        return TradeNotification::where('recipient_type', 'user')
            ->where('user_id', $userId)->whereNull('read_at')->count();
    }

    public function unreadCountForAdmin(): int
    {
        return TradeNotification::where('recipient_type', 'admin')
            ->whereNull('read_at')->count();
    }

    private function attempt(string $what, callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning("{$what} failed.", ['error' => $e->getMessage()]);
        }
    }
}
