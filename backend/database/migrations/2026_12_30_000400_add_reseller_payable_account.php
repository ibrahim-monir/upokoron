<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dropship delivered journal credits the reseller's earning to a payable
 * liability (reseller_payable). Existing installs need the account row;
 * fresh installs get it from ChartOfAccountsSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounts') || ! Schema::hasTable('account_types')) {
            return;
        }
        if (DB::table('accounts')->where('system_key', 'reseller_payable')->exists()) {
            return;
        }
        $typeId = DB::table('account_types')->where('code', 'current_liability')->value('id');
        if ($typeId === null) {
            return;
        }
        $parentId = DB::table('accounts')->where('code', '2100')->value('id');
        DB::table('accounts')->insert([
            'code' => '2145',
            'name' => 'Reseller Earnings Payable',
            'account_type_id' => $typeId,
            'parent_id' => $parentId,
            'is_group' => false,
            'system_key' => 'reseller_payable',
            'is_system' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep the account: journal lines may reference it.
    }
};
