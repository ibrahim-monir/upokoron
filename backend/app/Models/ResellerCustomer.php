<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A reseller's own end-customer address book entry (dropship buyers). */
class ResellerCustomer extends Model
{
    protected $fillable = [
        'reseller_id', 'name', 'phone', 'district', 'thana', 'address', 'notes',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'reseller_customer_id');
    }
}
