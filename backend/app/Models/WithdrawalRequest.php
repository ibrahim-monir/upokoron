<?php
declare(strict_types=1);
namespace App\Models;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class WithdrawalRequest extends Model
{
    use Auditable;
    protected $fillable = ['user_id', 'amount', 'method', 'account_number', 'account_name', 'bank_name', 'status', 'rejection_reason', 'transaction_reference', 'reviewed_by', 'reviewed_at', 'paid_at'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'reviewed_at' => 'datetime', 'paid_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
