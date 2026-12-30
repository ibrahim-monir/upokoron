<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wholesale (online) and Supply (offline) share one price. The only
 * difference between the channels is delivery: Supply delivery is free,
 * wholesale orders pay the zone delivery charge.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_variations', 'wholesale_price')
            || ! Schema::hasColumn('product_variations', 'supply_price')) {
            return;
        }

        DB::statement('UPDATE product_variations SET wholesale_price = supply_price WHERE supply_price IS NOT NULL');
        DB::statement('UPDATE product_variations SET supply_price = wholesale_price WHERE supply_price IS NULL AND wholesale_price IS NOT NULL');
    }

    public function down(): void
    {
        // Price sync is not reversible; values stay as they are.
    }
};
