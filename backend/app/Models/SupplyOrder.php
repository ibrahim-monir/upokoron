<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SupplyOrder extends Model { protected $fillable=['supply_vendor_id','status','source','total','delivered_total','cost_total','due_date','note','history','delivered_at']; protected function casts():array{return['history'=>'array','due_date'=>'date','delivered_at'=>'datetime','total'=>'decimal:2','delivered_total'=>'decimal:2','cost_total'=>'decimal:2'];} public function vendor():BelongsTo{return $this->belongsTo(SupplyVendor::class,'supply_vendor_id');} public function items():HasMany{return $this->hasMany(SupplyOrderItem::class);} public function payments():HasMany{return $this->hasMany(SupplyPayment::class);} public function exchanges():HasMany{return $this->hasMany(SupplyExchange::class);} public function paid():float{return (float)$this->payments->sum('amount');} public function due():float{return max(0,(float)$this->delivered_total-$this->paid());} public function log(string $msg):void{$h=$this->history??[];$h[]=['at'=>now()->toDateTimeString(),'message'=>$msg];$this->history=$h;} }
