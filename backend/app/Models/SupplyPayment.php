<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplyPayment extends Model { protected $fillable=['supply_order_id','amount','method','note']; protected function casts():array{return['amount'=>'decimal:2'];} public function order():BelongsTo{return $this->belongsTo(SupplyOrder::class,'supply_order_id');} }
