<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One write performed through the Supply Sync API.
 *
 * This row is both the idempotency record (a retried request with the same
 * key replays the stored response instead of moving stock twice) and the
 * audit trail for wholesale stock movements. It is also the morph reference
 * on inventory_transactions, so the ledger shows exactly which supply
 * operation moved the stock.
 */
class SupplySyncOperation extends Model
{
    protected $fillable = [
        'idempotency_key',
        'request_hash',
        'operation',
        'reference',
        'product_variation_id',
        'quantity',
        'reason',
        'response',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'response' => 'array',
        ];
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(ProductVariation::class, 'product_variation_id');
    }
}
