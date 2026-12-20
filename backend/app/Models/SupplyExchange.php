<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplyExchange extends Model { protected $fillable=['supply_vendor_id','supply_order_id','supply_order_item_id','quantity','reason','status','defective_quantity','note']; public function vendor():BelongsTo{return $this->belongsTo(SupplyVendor::class,'supply_vendor_id');} public function order():BelongsTo{return $this->belongsTo(SupplyOrder::class,'supply_order_id');} public function item():BelongsTo{return $this->belongsTo(SupplyOrderItem::class,'supply_order_item_id');} }
