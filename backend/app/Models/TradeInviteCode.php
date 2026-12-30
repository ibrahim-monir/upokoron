<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Single-use invitation code for the invitation-only reseller pilot. */
class TradeInviteCode extends Model
{
    protected $fillable = ['code', 'type', 'used_by', 'used_at', 'expires_at', 'revoked_at', 'created_by'];
    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
    public function usedBy(): BelongsTo { return $this->belongsTo(User::class, 'used_by'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public static function generateCode(): string
    {
        do {
            $code = 'UPK-'.Str::upper(Str::random(8));
        } while (self::where('code', $code)->exists());
        return $code;
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
