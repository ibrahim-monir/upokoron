<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Trade\WalletService;
use Illuminate\Console\Command;

/**
 * Moves reseller earnings from pending to available once the 7-day hold
 * after delivery has passed and payment is verified. Also runs on-read
 * when a reseller opens their wallet, so a missed schedule delays nothing.
 */
class PromoteResellerEarnings extends Command
{
    protected $signature = 'trade:promote-earnings';

    protected $description = 'Promote eligible reseller earnings to available wallet balance';

    public function handle(WalletService $wallet): int
    {
        $promoted = $wallet->promoteEligible();
        $this->info("Promoted {$promoted} earning(s).");

        return self::SUCCESS;
    }
}
