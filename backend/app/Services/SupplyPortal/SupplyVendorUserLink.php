<?php
namespace App\Services\SupplyPortal;
use App\Models\SupplyVendor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** Link a supply vendor to a main-website user holding the vendor role. */
class SupplyVendorUserLink
{
    public function link(SupplyVendor $vendor): void
    {
        $user = $vendor->user_id ? User::find($vendor->user_id) : null;
        $user ??= User::where('phone', $vendor->mobile)->first();
        if (!$user) {
            $user = User::create([
                'name' => $vendor->owner_name ?: $vendor->shop_name,
                'phone' => $vendor->mobile,
                'password' => Hash::make(Str::random(40)),
                'is_active' => (bool) $vendor->is_active,
            ]);
        }
        Role::findOrCreate('vendor', 'web');
        if (!$user->hasRole('vendor')) {
            $user->assignRole('vendor');
        }
        if ($vendor->user_id !== $user->id) {
            $vendor->forceFill(['user_id' => $user->id])->saveQuietly();
        }
    }
}
