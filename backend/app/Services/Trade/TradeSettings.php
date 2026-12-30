<?php

declare(strict_types=1);

namespace App\Services\Trade;

use App\Exceptions\BusinessRuleException;
use App\Services\Support\SettingsService;
use App\Support\Money;

/**
 * Owner-controlled switches for the reseller system, backed by the shared
 * settings store. Defaults keep today's behaviour when a key was never
 * saved.
 */
class TradeSettings
{
    public function __construct(private readonly SettingsService $settings) {}

    public function resellerEnabled(): bool
    {
        return $this->settings->bool('trade_reseller_enabled', true);
    }

    public function stockModelEnabled(): bool
    {
        return $this->settings->bool('trade_stock_model_enabled', true);
    }

    public function dropshipModelEnabled(): bool
    {
        return $this->settings->bool('trade_dropship_model_enabled', true);
    }

    /** Public reseller registration; off = invitation-only pilot. */
    public function resellerRegistrationOpen(): bool
    {
        return $this->settings->bool('trade_reseller_registration_open', false);
    }

    public function minWithdrawal(): Money
    {
        return Money::of($this->settings->decimal('trade_min_withdrawal', '500'));
    }

    public function earningReleaseDays(): int
    {
        return max(0, $this->settings->int('trade_earning_release_days', 7));
    }

    /** @return array<string, mixed> flags exposed to the storefront (trade/me) */
    public function flags(): array
    {
        return [
            'reseller_enabled' => $this->resellerEnabled(),
            'stock_model_enabled' => $this->stockModelEnabled(),
            'dropship_model_enabled' => $this->dropshipModelEnabled(),
            'min_withdrawal' => $this->minWithdrawal()->value(),
            'earning_release_days' => $this->earningReleaseDays(),
            'reseller_registration_open' => $this->resellerRegistrationOpen(),
        ];
    }

    public function assertResellerEnabled(): void
    {
        if (! $this->resellerEnabled()) {
            throw new BusinessRuleException(
                'The reseller system is currently switched off.',
                'trade_reseller_disabled',
            );
        }
    }

    public function assertOrderModelEnabled(string $orderType): void
    {
        $this->assertResellerEnabled();

        if ($orderType === 'reseller_stock' && ! $this->stockModelEnabled()) {
            throw new BusinessRuleException(
                'Stock-model reseller orders are currently switched off.',
                'trade_stock_model_disabled',
            );
        }
        if ($orderType === 'reseller_dropship' && ! $this->dropshipModelEnabled()) {
            throw new BusinessRuleException(
                'Dropship reseller orders are currently switched off.',
                'trade_dropship_model_disabled',
            );
        }
    }
}
