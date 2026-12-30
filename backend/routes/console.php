<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
|
| cPanel cannot keep a queue worker alive, so the scheduler drains the queue
| itself once a minute rather than relying on a long-running daemon. One cron
| entry drives everything:
|
|   * * * * * php /home/USER/laravel/artisan schedule:run >> /dev/null 2>&1
|
*/

// Keep catalog import pages ahead of product-image downloads so a large
// image backlog cannot stall the import progress chain.
Schedule::command('queue:work --queue=imports,default --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

// DropShipping.com.bd: starts an import + price/stock sync when automatic
// sync is on and the interval has passed. The run itself is a chain of
// queued jobs drained by the worker above.
Schedule::command('dropshipping:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Abandoned checkouts must give their stock back, or the shop shows itself
// as sold out while the shelves are full.
Schedule::command('reservations:release-expired')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Rebuild the reserved_quantity caches from the reservation rows overnight.
Schedule::command('reservations:release-expired --reconcile')
    ->dailyAt('01:00');

// The invariants no report would otherwise reveal. If this fails, something
// wrote to the ledger or the stock tables without going through a service.
Schedule::command('accounting:check')
    ->dailyAt('02:00')
    ->emailOutputOnFailure(config('mail.from.address'));

// Birthday bonuses and point expiry both turn on the calendar date, not on
// anything a request triggers.
Schedule::command('rewards:process')
    ->dailyAt('00:30');

// Reseller earnings become withdrawable after the 7-day hold + verified
// payment; the wallet screen also promotes on-read as a backstop.
Schedule::command('trade:promote-earnings')->hourly()->withoutOverlapping();
