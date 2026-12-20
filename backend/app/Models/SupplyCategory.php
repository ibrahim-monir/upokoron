<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SupplyCategory extends Model { protected $fillable=['name','is_active']; protected function casts():array{return['is_active'=>'boolean'];} public function products():HasMany{return $this->hasMany(SupplyProduct::class);} }
