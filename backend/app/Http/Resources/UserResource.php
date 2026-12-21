<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar' => $this->avatar ?: ($this->relationLoaded('supplyVendor') ? $this->supplyVendor?->profile_image : null),
            'is_active' => $this->is_active,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),

            /*
             * Flattened so the frontend can gate a button with a simple
             * includes() check rather than walking the role graph itself.
             *
             * BOTH relations must be loaded, not either: getAllPermissions()
             * merges role permissions with directly-assigned ones, so with
             * only `roles` loaded it lazy-loads `permissions` behind the
             * scenes -- an N+1 on every row of a user list.
             */
            'permissions' => $this->when(
                $this->relationLoaded('roles') && $this->relationLoaded('permissions'),
                fn () => $this->getAllPermissions()->pluck('name'),
            ),

            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'supply_vendor' => $this->whenLoaded('supplyVendor', function () { $v = $this->supplyVendor; if (! $v) return null; $num = $v->whatsapp ?: $v->mobile; if (str_starts_with((string) $num, '0')) $num = '88'.$num; $greet = $v->owner_name ? trim($v->owner_name).' bhai' : $v->shop_name; return ['id' => $v->id, 'shop_name' => $v->shop_name, 'owner_name' => $v->owner_name, 'mobile' => $v->mobile, 'whatsapp' => $v->whatsapp, 'district' => $v->district, 'thana' => $v->thana, 'address' => $v->address, 'profile_image' => $v->profile_image, 'status' => $v->status ?? 'approved', 'is_active' => (bool) $v->is_active, 'registered_at' => optional($v->created_at)->toDateTimeString(), 'last_login_at' => optional($v->last_login_at)->toDateTimeString(), 'wa_approval_link' => ($v->status ?? 'approved') === 'approved' ? 'https://wa.me/'.$num.'?text='.urlencode("Assalamu Alaikum {$greet}, your shop {$v->shop_name} Upokoron Supply vendor account is approved. Login here: https://supply.upokoron.com with your mobile number and PIN. Delivery is always free.") : null]; }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
