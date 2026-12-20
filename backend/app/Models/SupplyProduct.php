<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplyProduct extends Model { protected $fillable=['product_variation_id','supply_category_id','bulk_price','is_active']; protected function casts():array{return['is_active'=>'boolean','bulk_price'=>'decimal:2'];} public function variation():BelongsTo{return $this->belongsTo(ProductVariation::class,'product_variation_id');} public function category():BelongsTo{return $this->belongsTo(SupplyCategory::class,'supply_category_id');} public function name():string{$v=$this->variation; $n=$v?->product?->name??'Product'; $d=$v?->displayName(); return $d? $n.' - '.$d : $n;} public function imageUrl():?string{return $this->variation?->product?->primaryImage?->url() ?? $this->variation?->product?->images?->first()?->url();} public function available():float{return (float)($this->variation?->inventory?->available_quantity ?? 0);} }
