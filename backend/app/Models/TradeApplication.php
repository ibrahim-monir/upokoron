<?php
declare(strict_types=1);
namespace App\Models;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class TradeApplication extends Model
{
    use Auditable;
    protected $fillable = ['user_id', 'type', 'status', 'business_name', 'business_type', 'district', 'thana', 'address', 'payment_method', 'payment_account', 'trade_license', 'nid', 'facebook_url', 'rejection_reason', 'internal_notes', 'reviewed_by', 'reviewed_at', 'phone_verified_at', 'phone_verified_by'];
    protected function casts(): array { return ['reviewed_at' => 'datetime', 'phone_verified_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function history(): HasMany { return $this->hasMany(TradeApplicationHistory::class)->orderBy('id'); }
    public function roleName(): string { return $this->type === 'wholesale' ? 'wholesale_customer' : 'reseller'; }
}
