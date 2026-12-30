<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ResellerEarning extends Model
{
    protected $fillable = ['reseller_id', 'order_id', 'amount', 'status', 'eligible_at', 'available_at', 'note'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'eligible_at' => 'datetime', 'available_at' => 'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function reseller(): BelongsTo { return $this->belongsTo(User::class, 'reseller_id'); }
}
