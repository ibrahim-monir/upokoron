<?php

declare(strict_types=1);

use App\Enums\SettingType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Same reasoning as 2026_08_16_000100_seed_store_favicon_setting: deploys
 * run `migrate`, not `db:seed`, so a new public setting needs its own row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('settings')->where('key', 'store_logo_footer')->exists()) {
            return;
        }

        DB::table('settings')->insert([
            'key' => 'store_logo_footer',
            'group' => 'store',
            'value' => SettingType::String->serialize(''),
            'type' => SettingType::String->value,
            'is_public' => true,
            'label' => 'Store Footer Logo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'store_logo_footer')->delete();
    }
};
