<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Immutable ledger row. Corrections are new opposing rows, never edits. */
class WalletTransaction extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'type', 'amount', 'reference_type', 'reference_id', 'note', 'created_by', 'created_at'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'created_at' => 'datetime']; }
}
