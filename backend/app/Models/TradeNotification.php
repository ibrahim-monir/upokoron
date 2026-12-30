<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * In-app notification for the trade system. recipient_type 'admin' rows are
 * a shared back-office inbox (user_id null); 'user' rows belong to one
 * wholesale/reseller account.
 */
class TradeNotification extends Model
{
    protected $fillable = [
        'recipient_type', 'user_id', 'type', 'title', 'body', 'data', 'read_at',
    ];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
