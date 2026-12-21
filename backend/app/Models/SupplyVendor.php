<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SupplyVendor extends Model { protected $fillable=['shop_name','owner_name','mobile','whatsapp','pin_hash','district','thana','address','is_active','status','profile_image','pin_reset_requested_at','user_id','remember_token_hash','last_login_at']; protected $hidden=['pin_hash','remember_token_hash']; protected function casts():array{return['is_active'=>'boolean','last_login_at'=>'datetime','pin_reset_requested_at'=>'datetime'];} public function user():\Illuminate\Database\Eloquent\Relations\BelongsTo{return $this->belongsTo(User::class);} public function orders():HasMany{return $this->hasMany(SupplyOrder::class);} public function exchanges():HasMany{return $this->hasMany(SupplyExchange::class);} }
