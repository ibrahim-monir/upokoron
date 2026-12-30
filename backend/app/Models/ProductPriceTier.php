<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ProductPriceTier extends Model
{
    protected $fillable = ['product_variation_id', 'customer_type', 'min_qty', 'max_qty', 'unit_price', 'is_active'];
    protected function casts(): array { return ['unit_price' => 'decimal:2', 'is_active' => 'boolean']; }
    public function variation(): BelongsTo { return $this->belongsTo(ProductVariation::class, 'product_variation_id'); }
}
