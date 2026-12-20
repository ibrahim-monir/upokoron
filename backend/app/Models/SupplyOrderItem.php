<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplyOrderItem extends Model { protected $fillable=['supply_order_id','supply_product_id','product_variation_id','product_name','sku','unit_price','quantity','reserved_quantity','delivered_quantity','cost_total']; protected function casts():array{return['unit_price'=>'decimal:2','cost_total'=>'decimal:2'];} public function order():BelongsTo{return $this->belongsTo(SupplyOrder::class,'supply_order_id');} public function supplyProduct():BelongsTo{return $this->belongsTo(SupplyProduct::class,'supply_product_id');} public function variation():BelongsTo{return $this->belongsTo(ProductVariation::class,'product_variation_id');} }
