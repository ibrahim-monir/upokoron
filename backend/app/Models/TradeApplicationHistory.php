<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TradeApplicationHistory extends Model
{
    public $timestamps = false;
    protected $table = 'trade_application_history';
    protected $fillable = ['trade_application_id', 'from_status', 'to_status', 'reason', 'reviewed_by', 'created_at'];
    protected function casts(): array { return ['created_at' => 'datetime']; }
}
